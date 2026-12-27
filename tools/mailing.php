<?php

/*
 * The announcements emailed to every user (NERDZ\Core\Mailing): a mailing is written once, in
 * Italian and in English (Markdown), tried on an address, then sent, in batches if need be.
 * Run it in the php container, from the site's directory:
 *
 *   docker compose exec -w /srv/http/nerdz.eu php php tools/mailing.php <command> ...
 *
 *   account                          the SES account: sandbox or not, quota, rate, suppression list
 *   create --subject-it <s> --subject-en <s> --body-it <file.md> --body-en <file.md>
 *                                    a new mailing (the files are read from the container: put
 *                                    them in tmp/); prints its id
 *   list                             the mailings, with their counts
 *   preview <id> [--lang it|en] [--html <file>]
 *                                    the email as text (and its HTML in <file>)
 *   test <id> <address> [--lang it|en]
 *                                    sends the email to one address, without recording it: its
 *                                    unsubscribe link doesn't work
 *   send <id> [--limit <n>] [--active-since <YYYY-MM-DD>] [--rate <emails/s>] [--retry-failed]
 *        [--dry-run] [--yes]
 *                                    sends the mailing to the users it has still to go to, the
 *                                    most recently seen first: not banned, not unsubscribed.
 *                                    It asks to confirm (on a terminal: exec -it) unless --yes.
 *                                    It never emails a user twice: a run that stops goes on
 *                                    from where it stopped when started again.
 *   status <id>                      the deliveries of a mailing, by status
 *   bounces                          records the emails that bounced, or were reported as spam:
 *                                    SES takes an email and learns it later, so they count as
 *                                    sent until this reads its suppression list. No mailing goes
 *                                    to them again. send does it too, before sending.
 *
 * SES pauses an account whose bounces pass 10% (it reviews it from 5%): the first mailings go
 * to addresses that were never verified, so send in batches (--limit 500, then more), and look
 * at the bounces (some minutes later: bounces, then status) before the next. send keeps a reserve of the daily quota
 * for the other emails of the site (registrations, password resets), and stops at once when
 * SES pauses the account, refuses the sender or the quota is over.
 *
 * The emails go from SES_MAILING_FROM_ADDRESS through SES_MAILING_REGION (config.json): a region
 * and a domain of their own, with their own reputation, keep the bounces of a mailing away from
 * the emails of the site. Empty, they are SES_FROM_ADDRESS and SES_REGION.
 *
 * Exit 0 on success, 1 on failure, 2 on wrong usage.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['HTTP_HOST'] ??= 'www.nerdz.eu';
$_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
$_SERVER['REQUEST_URI'] ??= 'tools/mailing.php';
ob_start(); // the session's cookies of the autoloader: nothing to send in a shell
require_once dirname(__DIR__).'/class/Autoload.class.php';
ob_end_clean();

use NERDZ\Core\Mailer;
use NERDZ\Core\Mailing;

/** The errors of SES after which nothing else can be sent: the run stops. */
const FATAL = ['SendingPausedException', 'AccountSuspendedException', 'LimitExceededException', 'MailFromDomainNotVerifiedException'];
/** Failures in a row after which the run stops: something is wrong with every email. */
const MAX_FAILURES_IN_A_ROW = 20;

function usage(string $message = ''): never
{
    if ($message !== '') {
        fwrite(STDERR, "mailing: {$message}\n");
    }
    fwrite(STDERR, "usage: php tools/mailing.php account | create | list | preview | test | send | status | bounces (see the top of tools/mailing.php)\n");
    exit(2);
}

function fail(string $message): never
{
    fwrite(STDERR, "mailing: {$message}\n");
    exit(1);
}

/**
 * The arguments: the positional ones, and the options (--name value, or --name for the flags).
 *
 * @param list<string> $args
 * @param list<string> $flags the options without a value
 *
 * @return array{list<string>, array<string, string|true>}
 */
function parseArgs(array $args, array $flags): array
{
    $positional = [];
    $options = [];
    for ($i = 0; $i < count($args); ++$i) {
        $arg = $args[$i];
        if (!str_starts_with($arg, '--')) {
            $positional[] = $arg;

            continue;
        }
        $name = substr($arg, 2);
        if (in_array($name, $flags, true)) {
            $options[$name] = true;

            continue;
        }
        if (!isset($args[$i + 1])) {
            usage("--{$name} needs a value");
        }
        $options[$name] = $args[++$i];
    }

    return [$positional, $options];
}

/** @param array<string, string|true> $options */
function option(array $options, string $name): ?string
{
    $value = $options[$name] ?? null;

    return is_string($value) ? $value : null;
}

function mailingOf(?string $id): object
{
    if ($id === null || !ctype_digit($id)) {
        usage('the id of a mailing is needed');
    }
    $mailing = Mailing::get((int) $id);
    if ($mailing === null) {
        fail("there is no mailing {$id}");
    }

    return $mailing;
}

/** @param array<string, string|true> $options */
function languageOf(array $options): string
{
    $lang = option($options, 'lang') ?? 'en';
    if (!in_array($lang, Mailing::LANGUAGES, true)) {
        usage('--lang is it or en');
    }

    return $lang;
}

/**
 * What SES says of the account, null when it can't be asked (console mode, or no permission
 * ses:GetAccount): the run then trusts --rate and SES's own refusals.
 *
 * @return array{production: bool, enabled: bool, max24: float, sent24: float, rate: float, suppressed: list<string>, enforcement: string}|null
 */
function account(Mailer $mailer): ?array
{
    try {
        $account = $mailer->account();
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'mailing: '.$e->getMessage()."\n");

        return null;
    }

    return [
        'production' => (bool) ($account['ProductionAccessEnabled'] ?? false),
        'enabled' => (bool) ($account['SendingEnabled'] ?? false),
        'max24' => (float) ($account['SendQuota']['Max24HourSend'] ?? 0),
        'sent24' => (float) ($account['SendQuota']['SentLast24Hours'] ?? 0),
        'rate' => (float) ($account['SendQuota']['MaxSendRate'] ?? 0),
        'suppressed' => array_values($account['SuppressionAttributes']['SuppressedReasons'] ?? []),
        'enforcement' => (string) ($account['EnforcementStatus'] ?? ''),
    ];
}

/**
 * Records the bounces SES knows of (its suppression list).
 *
 * @return bool false when they could not be read or saved: the reason is on the standard error
 */
function recordBounces(Mailer $mailer): bool
{
    try {
        $new = Mailing::recordBounces($mailer->suppressed());
    } catch (RuntimeException $e) {
        fwrite(STDERR, 'mailing: '.$e->getMessage()."\n");

        return false;
    }
    if ($new === null) {
        fwrite(STDERR, "mailing: the bounces could not be saved: see data/error.log\n");

        return false;
    }
    echo "bounces: {$new} new\n";

    return true;
}

/** The part of the daily quota send leaves to the other emails of the site. */
function reserve(float $max24): int
{
    return (int) max(50, ceil($max24 / 10));
}

function confirm(string $question): bool
{
    if (!stream_isatty(STDIN)) {
        return false;
    }
    echo "{$question} [y/N] ";
    $answer = fgets(STDIN);

    return is_string($answer) && in_array(strtolower(trim($answer)), ['y', 'yes'], true);
}

$args = array_slice($argv, 1);
$command = array_shift($args) ?? usage();
[$positional, $options] = parseArgs($args, ['dry-run', 'yes', 'retry-failed']);
$mailer = new Mailer(mailings: true);

switch ($command) {
    case 'account':
        if ($mailer->consoleMode()) {
            fail('console mode (SES_FROM_ADDRESS is empty): the emails are only written to the error log');
        }
        $account = account($mailer) ?? fail('the account could not be read: see above');
        echo 'sender:            '.$mailer->sender()."\n";
        echo 'production access: '.($account['production'] ? 'yes' : 'NO: sandbox, it sends only to verified addresses')."\n";
        echo 'sending enabled:   '.($account['enabled'] ? 'yes' : 'NO')."\n";
        echo "enforcement:       {$account['enforcement']}\n";
        echo "daily quota:       {$account['max24']} ({$account['sent24']} sent in the last 24 hours)\n";
        echo "max send rate:     {$account['rate']} emails/s\n";
        echo 'suppression list:  '.($account['suppressed'] === [] ? 'OFF: turn it on for BOUNCE and COMPLAINT' : implode(', ', $account['suppressed']))."\n";
        exit(0);

    case 'create':
        $subjects = $bodies = [];
        foreach (Mailing::LANGUAGES as $lang) {
            $subject = trim(option($options, "subject-{$lang}") ?? '');
            $file = option($options, "body-{$lang}");
            if ($subject === '' || $file === null) {
                usage("--subject-{$lang} and --body-{$lang} are needed");
            }
            $body = @file_get_contents($file);
            if ($body === false || trim($body) === '') {
                fail("{$file}: missing or empty");
            }
            if (!mb_check_encoding($body, 'UTF-8')) {
                fail("{$file}: not UTF-8");
            }
            $subjects[$lang] = $subject;
            $bodies[$lang] = $body;
        }
        $id = Mailing::create($subjects, $bodies) ?? fail('the mailing could not be saved: see data/error.log');
        echo "mailing {$id} created: try it with\n  php tools/mailing.php test {$id} <your address> --lang it\n";
        exit(0);

    case 'list':
        foreach (Mailing::all() as $row) {
            echo "{$row->id}\t{$row->time}\tsent {$row->sent}, failed {$row->failed}, bounced {$row->bounced}, sending {$row->sending}\t{$row->subject_en}\n";
        }
        exit(0);

    case 'preview':
        $mailing = mailingOf($positional[0] ?? null);
        $email = Mailing::compose($mailing, languageOf($options), 'username', Mailing::unsubscribeUrl(0, str_repeat('0', 32)));
        echo "Subject: {$email['subject']}\n\n{$email['text']}";
        if (($file = option($options, 'html')) !== null) {
            if (file_put_contents($file, $email['html']) === false) {
                fail("{$file}: not written");
            }
            echo "(HTML written to {$file})\n";
        }
        exit(0);

    case 'test':
        $mailing = mailingOf($positional[0] ?? null);
        $address = $positional[1] ?? usage('the address to send the test to is needed');
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            usage("{$address} is not an email address");
        }
        $lang = languageOf($options);
        // a link that unsubscribes nobody: delivery 0 doesn't exist
        $token = str_repeat('0', 32);
        $email = Mailing::compose($mailing, $lang, 'username', Mailing::unsubscribeUrl(0, $token));
        $result = $mailer->deliver($address, '[TEST] '.$email['subject'], $email['text'], $email['html'], Mailing::headers(0, $token));
        if (!$result['ok']) {
            fail("not sent: {$result['error']}");
        }
        echo $mailer->consoleMode() ? "console mode: written to the error log\n" : "sent to {$address} ({$lang}), message {$result['id']}\n";
        exit(0);

    case 'status':
        $mailing = mailingOf($positional[0] ?? null);
        $counts = Mailing::counts((int) $mailing->id);
        $left = count(Mailing::recipients((int) $mailing->id));
        echo "mailing {$mailing->id}: {$mailing->subject_en}\n";
        echo "sent {$counts['sent']}, failed {$counts['failed']}, left {$left}\n";
        $bounced = Mailing::bounced((int) $mailing->id);
        if ($bounced > 0) {
            echo "{$bounced} of those sent bounced, or were reported as spam\n";
        }
        if ($counts['sending'] > 0) {
            echo "{$counts['sending']} stopped while being sent: they may have gone, and are not sent again\n";
        }
        exit(0);

    case 'bounces':
        if ($mailer->consoleMode()) {
            fail('console mode (SES_FROM_ADDRESS is empty): nothing bounces');
        }
        if (!recordBounces($mailer)) {
            exit(1);
        }
        foreach (Mailing::all() as $row) {
            echo "mailing {$row->id}: {$row->bounced} bounced of {$row->sent} sent\n";
        }
        exit(0);

    case 'send':
        $mailing = mailingOf($positional[0] ?? null);
        $id = (int) $mailing->id;
        $dry = isset($options['dry-run']);
        $limit = option($options, 'limit');
        if ($limit !== null && (!ctype_digit($limit) || (int) $limit === 0)) {
            usage('--limit is a number of emails');
        }
        $since = option($options, 'active-since');
        if ($since !== null && DateTime::createFromFormat('!Y-m-d', $since) === false) {
            usage('--active-since is a date: YYYY-MM-DD');
        }
        $rate = (float) (option($options, 'rate') ?? 5);
        if ($rate <= 0) {
            usage('--rate is a number of emails a second');
        }
        $limit = $limit === null ? null : (int) $limit;

        if (!$dry) {
            if ($mailer->consoleMode()) {
                echo "console mode (SES_FROM_ADDRESS is empty): the emails go to the error log\n";
            } elseif (($account = account($mailer)) === null) {
                echo "the SES account could not be read: the run trusts --rate ({$rate}/s), and stops when SES refuses\n";
            } else {
                if (!$account['production']) {
                    fail('the SES account is in the sandbox: it sends only to verified addresses. Ask AWS for production access first');
                }
                if (!$account['enabled']) {
                    fail('sending is disabled on the SES account');
                }
                if ($account['suppressed'] === []) {
                    echo "WARNING: the account-level suppression list is off: addresses that bounce are emailed again\n";
                }
                $room = (int) floor($account['max24'] - $account['sent24']) - reserve($account['max24']);
                if ($room <= 0) {
                    fail("the daily quota is used up ({$account['sent24']} of {$account['max24']}, ".reserve($account['max24']).' kept for the site): try tomorrow');
                }
                if ($limit === null || $limit > $room) {
                    echo "the daily quota leaves {$room} emails (".reserve($account['max24'])." kept for the site): this run sends at most {$room}\n";
                    $limit = $room;
                }
                if ($account['rate'] > 0 && $rate > $account['rate']) {
                    $rate = $account['rate'];
                }
            }
            if (!$mailer->consoleMode() && !recordBounces($mailer)) {
                echo "WARNING: the last bounces are not recorded: this run may send to addresses that bounced\n";
            }
        }

        $recipients = Mailing::recipients($id, $limit, isset($options['retry-failed']), $since);
        $all = count(Mailing::recipients($id, null, isset($options['retry-failed']), $since));
        if ($recipients === []) {
            echo "mailing {$id}: nobody left to send to\n";
            exit(0);
        }
        $languages = array_count_values(array_map(static fn (object $r): string => Mailing::language($r->lang), $recipients));
        echo "mailing {$id} \"{$mailing->subject_en}\": ".count($recipients)." of the {$all} users left ("
            .implode(', ', array_map(static fn (string $l, int $n): string => "{$n} {$l}", array_keys($languages), $languages))
            ."), at {$rate}/s: about ".(int) ceil(count($recipients) / $rate / 60)." min\n";

        if ($dry) {
            foreach ($recipients as $r) {
                echo "  {$r->counter}\t".Mailing::language($r->lang)."\t".html_entity_decode($r->username, ENT_QUOTES, 'UTF-8')."\n";
            }
            echo "dry run: nothing sent\n";
            exit(0);
        }
        if (!isset($options['yes']) && !confirm('Send it?')) {
            fail('not sent: confirm on a terminal (docker compose exec -it), or pass --yes');
        }

        // Ctrl+C ends the run after the email being sent, not in the middle of it
        $stop = false;
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGINT, static function () use (&$stop): void {
                $stop = true;
            });
            pcntl_signal(SIGTERM, static function () use (&$stop): void {
                $stop = true;
            });
        }

        $interval = 1 / $rate;
        $sent = $failed = $inARow = 0;
        $fatal = null;
        foreach ($recipients as $i => $r) {
            if ($stop) {
                echo "stopped\n";

                break;
            }
            $started = microtime(true);
            $address = html_entity_decode($r->email, ENT_QUOTES, 'UTF-8');
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                // not an address SES takes: recorded as failed, never tried
                $delivery = Mailing::claim($id, (int) $r->counter, $r->email);
                if ($delivery !== null) {
                    Mailing::failed($delivery['id'], 'not a valid address');
                }
                ++$failed;

                continue;
            }
            $delivery = Mailing::claim($id, (int) $r->counter, $r->email);
            if ($delivery === null) {
                continue; // sent meanwhile by another run
            }
            $email = Mailing::compose($mailing, $r->lang, $r->username, Mailing::unsubscribeUrl($delivery['id'], $delivery['token']));
            $headers = Mailing::headers($delivery['id'], $delivery['token']);

            for ($try = 0; ; ++$try) {
                $result = $mailer->deliver($address, $email['subject'], $email['text'], $email['html'], $headers);
                if ($result['ok'] || $result['code'] !== 'TooManyRequestsException' || $try === 5) {
                    break;
                }
                usleep((int) (2 ** $try * 1_000_000)); // too fast for SES: wait, then again
            }

            if ($result['ok']) {
                Mailing::sent($delivery['id'], $result['id']);
                ++$sent;
                $inARow = 0;
            } else {
                Mailing::failed($delivery['id'], ($result['code'] ?? 'network').': '.$result['error']);
                ++$failed;
                ++$inARow;
                if ($result['code'] === null || in_array($result['code'], FATAL, true)) {
                    $fatal = $result['code'] ?? 'the request never reached SES';
                } elseif ($inARow >= MAX_FAILURES_IN_A_ROW) {
                    $fatal = "{$inARow} failures in a row";
                }
                if ($fatal !== null) {
                    fwrite(STDERR, "mailing: stopped: {$fatal}: {$result['error']}\n");

                    break;
                }
            }

            if (($i + 1) % 100 === 0) {
                echo '  '.($i + 1).' of '.count($recipients).": sent {$sent}, failed {$failed}\n";
            }
            $wait = $interval - (microtime(true) - $started);
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
        }

        $left = count(Mailing::recipients($id));
        echo "mailing {$id}: sent {$sent}, failed {$failed} in this run; {$left} users left\n";
        if ($failed > 0) {
            echo "the failures: SELECT \"user\", email, error FROM mailing_deliveries WHERE mailing = {$id} AND status = 'failed'; --retry-failed tries them again\n";
        }
        exit($fatal === null ? 0 : 1);

    default:
        usage("unknown command {$command}");
}
