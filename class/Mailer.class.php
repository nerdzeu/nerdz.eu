<?php

/*
Copyright (C) 2010-2020 Paolo Galeone <nessuno@nerdz.eu>

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU Affero General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU Affero General Public License for more details.

You should have received a copy of the GNU Affero General Public License
along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/

namespace NERDZ\Core;

require_once __DIR__.'/vendor/autoload.php';

use Aws\Exception\AwsException;
use Aws\SesV2\SesV2Client;

/**
 * Sends emails through Amazon SES (API v2): plain text, or plain text and HTML.
 *
 * With no sender address (SES_FROM_ADDRESS empty: local development) it runs
 * in console mode: every email goes to the PHP error log instead of being sent,
 * and no AWS credentials are needed.
 *
 * The credentials are AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY of
 * config.json; when they are empty the SDK looks for them in its usual chain
 * (environment, ~/.aws, instance role).
 */
class Mailer
{
    private ?SesV2Client $client = null;

    private readonly string $from;

    /**
     * The mailer of the emails of the site (SES_FROM_ADDRESS, SES_REGION), or, with $mailings,
     * of the announcements of tools/mailing.php: SES_MAILING_FROM_ADDRESS from SES_MAILING_REGION,
     * a region of SES (and a sending domain) of their own, whose bounces can't hurt the emails of
     * the site. Empty, they are the ones of the site.
     */
    public function __construct(bool $mailings = false)
    {
        $from = Config\SES_FROM_ADDRESS;
        $region = Config\SES_REGION;
        if ($mailings) {
            $from = Config\SES_MAILING_FROM_ADDRESS !== '' ? Config\SES_MAILING_FROM_ADDRESS : $from;
            $region = Config\SES_MAILING_REGION !== '' ? Config\SES_MAILING_REGION : $region;
        }
        $this->from = $from;
        if ($from === '') {
            return;
        }

        $options = [
            'version' => '2019-09-27',
            'region' => $region,
        ];
        if (Config\AWS_ACCESS_KEY_ID !== '' && Config\AWS_SECRET_ACCESS_KEY !== '') {
            $options['credentials'] = [
                'key' => Config\AWS_ACCESS_KEY_ID,
                'secret' => Config\AWS_SECRET_ACCESS_KEY,
            ];
        }
        $this->client = new SesV2Client($options);
    }

    /** Whether the emails are only written to the error log (no SES_FROM_ADDRESS). */
    public function consoleMode(): bool
    {
        return $this->client === null;
    }

    /** The sender, and the region of SES that sends. */
    public function sender(): string
    {
        return $this->client === null ? '(console mode)' : $this->from.' from '.$this->client->getRegion();
    }

    /**
     * Sends a plain-text UTF-8 email to one address.
     *
     * @return bool true when SES accepted the email (or it was logged, in console mode);
     *              false when sending failed: the reason is in the error log
     */
    public function send(string $to, string $subject, string $body): bool
    {
        return $this->deliver($to, $subject, $body)['ok'];
    }

    /**
     * Sends a UTF-8 email to one address: $text, and $html as its alternative when given.
     *
     * @param array<string, string> $headers more headers (name => value), such as List-Unsubscribe
     *
     * @return array{ok: bool, id: ?string, code: ?string, error: ?string} "ok": whether SES
     *         accepted it (or it was logged, in console mode); "id": the id SES gave the message;
     *         "code": the error of SES (TooManyRequestsException, SendingPausedException, ...), null
     *         when the request never reached SES (no credentials, network); "error": why it failed
     */
    public function deliver(string $to, string $subject, string $text, ?string $html = null, array $headers = []): array
    {
        if ($this->client === null) {
            $extra = '';
            foreach ($headers as $name => $value) {
                $extra .= "\n{$name}: {$value}";
            }
            error_log("email (console mode) to={$to} subject=\"{$subject}\"{$extra}\n{$text}");

            return ['ok' => true, 'id' => null, 'code' => null, 'error' => null];
        }

        $body = ['Text' => ['Data' => $text, 'Charset' => 'UTF-8']];
        if ($html !== null) {
            $body['Html'] = ['Data' => $html, 'Charset' => 'UTF-8'];
        }
        $simple = [
            'Subject' => ['Data' => $subject, 'Charset' => 'UTF-8'],
            'Body' => $body,
        ];
        if ($headers !== []) {
            $simple['Headers'] = [];
            foreach ($headers as $name => $value) {
                $simple['Headers'][] = ['Name' => $name, 'Value' => $value];
            }
        }

        try {
            $result = $this->client->sendEmail([
                'FromEmailAddress' => $this->from,
                'Destination' => ['ToAddresses' => [$to]],
                'Content' => ['Simple' => $simple],
            ]);

            return ['ok' => true, 'id' => (string) $result->get('MessageId'), 'code' => null, 'error' => null];
        } catch (AwsException $e) {
            // refused by SES: unverified sender, suppressed recipient, quota, ...
            $error = $e->getAwsErrorMessage() ?? $e->getMessage();
            error_log("SES: sending the email to {$to}: {$error}");

            return ['ok' => false, 'id' => null, 'code' => $e->getAwsErrorCode() ?? 'AwsException', 'error' => $error];
        } catch (\Exception $e) {
            // never reached SES: no credentials, network
            $error = $e::class.': '.$e->getMessage();
            error_log("SES: sending the email to {$to}: {$error}");

            return ['ok' => false, 'id' => null, 'code' => null, 'error' => $error];
        }
    }

    /**
     * The account-level suppression list of SES in the region of this mailer
     * (ListSuppressedDestinations: it needs the permission ses:ListSuppressedDestinations): the
     * addresses that bounced for good, or whose owner reported an email as spam. SES takes the
     * emails to them, and does not deliver them.
     *
     * @return list<array{email: string, reason: string, time: string}> "reason": BOUNCE or
     *         COMPLAINT; "time": when SES last put it there, UTC (YYYY-MM-DD HH:MM:SS)
     *
     * @throws \RuntimeException in console mode, or when SES didn't answer
     */
    public function suppressed(): array
    {
        if ($this->client === null) {
            throw new \RuntimeException('console mode: SES_FROM_ADDRESS is empty');
        }
        $list = [];
        try {
            foreach ($this->client->getPaginator('ListSuppressedDestinations', ['PageSize' => 1000]) as $page) {
                foreach ($page['SuppressedDestinationSummaries'] ?? [] as $row) {
                    $list[] = [
                        'email' => (string) $row['EmailAddress'],
                        'reason' => (string) $row['Reason'],
                        'time' => gmdate('Y-m-d H:i:s', $row['LastUpdateTime']->getTimestamp()),
                    ];
                }
            }
        } catch (\Exception $e) {
            $error = $e instanceof AwsException ? ($e->getAwsErrorMessage() ?? $e->getMessage()) : $e::class.': '.$e->getMessage();

            throw new \RuntimeException("SES ListSuppressedDestinations: {$error}", 0, $e);
        }

        return $list;
    }

    /**
     * The SES account (GetAccount: it needs the permission ses:GetAccount): whether it can send
     * to anyone (ProductionAccessEnabled: out of the sandbox), its quota (SendQuota:
     * Max24HourSend, MaxSendRate, SentLast24Hours), whether sending is enabled and the reasons of
     * the account-level suppression list (SuppressionAttributes.SuppressedReasons).
     *
     * @return array<string, mixed> the answer of SES
     *
     * @throws \RuntimeException in console mode, or when SES didn't answer
     */
    public function account(): array
    {
        if ($this->client === null) {
            throw new \RuntimeException('console mode: SES_FROM_ADDRESS is empty');
        }
        try {
            return $this->client->getAccount()->toArray();
        } catch (\Exception $e) {
            $error = $e instanceof AwsException ? ($e->getAwsErrorMessage() ?? $e->getMessage()) : $e::class.': '.$e->getMessage();

            throw new \RuntimeException("SES GetAccount: {$error}", 0, $e);
        }
    }
}
