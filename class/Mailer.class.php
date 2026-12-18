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
 * Sends plain-text emails through Amazon SES (API v2).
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

    public function __construct()
    {
        if (Config\SES_FROM_ADDRESS === '') {
            return;
        }

        $options = [
            'version' => '2019-09-27',
            'region' => Config\SES_REGION,
        ];
        if (Config\AWS_ACCESS_KEY_ID !== '' && Config\AWS_SECRET_ACCESS_KEY !== '') {
            $options['credentials'] = [
                'key' => Config\AWS_ACCESS_KEY_ID,
                'secret' => Config\AWS_SECRET_ACCESS_KEY,
            ];
        }
        $this->client = new SesV2Client($options);
    }

    /**
     * Sends a plain-text UTF-8 email to one address.
     *
     * @return bool true when SES accepted the email (or it was logged, in console mode);
     *              false when sending failed: the reason is in the error log
     */
    public function send(string $to, string $subject, string $body): bool
    {
        if ($this->client === null) {
            error_log("email (console mode) to={$to} subject=\"{$subject}\"\n{$body}");

            return true;
        }

        try {
            $this->client->sendEmail([
                'FromEmailAddress' => Config\SES_FROM_ADDRESS,
                'Destination' => ['ToAddresses' => [$to]],
                'Content' => [
                    'Simple' => [
                        'Subject' => ['Data' => $subject, 'Charset' => 'UTF-8'],
                        'Body' => [
                            'Text' => ['Data' => $body, 'Charset' => 'UTF-8'],
                        ],
                    ],
                ],
            ]);

            return true;
        } catch (AwsException $e) {
            // refused by SES: unverified sender, suppressed recipient, quota, ...
            error_log("SES: sending the email to {$to}: ".($e->getAwsErrorMessage() ?? $e->getMessage()));

            return false;
        } catch (\Exception $e) {
            // never reached SES: no credentials, network
            error_log("SES: sending the email to {$to}: ".$e::class.': '.$e->getMessage());

            return false;
        }
    }
}
