<?php

/*
Copyright (C) 2010-2026 Paolo Galeone <nessuno@nerdz.eu>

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

require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';
use NERDZ\Core\Notification;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// The newest unread notifications (kind=notification) or private messages (kind=pm), newest
// first, with the text of a browser notification: title, body (the preview of the message, as
// the push notifications of the app show it), the page to open and what to mark read.
// Nothing is marked read. Titles and bodies are plain text: the page must not insert them as HTML.
$user = new User();

if (!$user->isLogged()) {
    die(Utils::JSONResponse('error', $user->lang('REGISTER')));
}

$limit = isset($_POST['limit']) && is_numeric($_POST['limit']) ? clamp(intval($_POST['limit']), 1, 10) : 3;
$notification = new Notification();
// lang() and preview() escape for HTML: these strings are plain text
$text = fn ($s) => html_entity_decode(strip_tags((string) $s), ENT_QUOTES, 'UTF-8');
$lang = fn ($key) => $text($user->lang($key));

$ret = [];
if (isset($_POST['kind']) && $_POST['kind'] === 'pm') {
    foreach ($notification->latestPms($limit) as $pm) {
        $ret[] = [
            'title' => $text($pm['username']),
            'body' => $text($pm['preview']),
            'url' => '/'.Utils::pmLink($pm['username']),
            'tag' => (string) $pm['from'],
            'time' => $pm['time'],
        ];
    }
} else {
    foreach (array_slice($notification->show('all', false), 0, $limit) as $n) {
        $from = $text($n['from_n']);
        $to = $text($n['to_n']);
        $post = isset($n['pid_n']) ? $to.' ['.$n['pid_n'].']' : $to;
        $preview = $text($n['preview_n'] ?? '');
        $url = '/'.$n['to4link_n'];

        switch ($n['type_n']) {
            case Notification::USER_COMMENT:
            case Notification::PROJECT_COMMENT:
                $title = $lang('NEW_COMMENTS_ON').' '.$post;
                $who = isset($n['previewfrom_n']) && $n['previewfrom_n'] !== '' ? $text($n['previewfrom_n']) : $from;
                $body = $preview !== '' ? $who.': '.$preview : $who;
                $url .= '#last';
                break;
            case Notification::USER_POST:
                $title = $from.' '.$lang('POSTED_ON_YOUR_BOARD');
                $body = $preview !== '' ? $preview : $post;
                break;
            case Notification::PROJECT_POST:
                $title = $lang('NEWS_ON_PROJECT').' - '.$post;
                $body = $preview !== '' ? $from.': '.$preview : $from;
                break;
            case Notification::USER_MENTION:
            case Notification::PROJECT_MENTION:
                $title = $from.' '.$lang('MENTIONED_YOU_ON').' '.$post;
                $body = $preview !== '' ? $preview : $title;
                break;
            case Notification::USER_FOLLOW:
                $title = 'NERDZ';
                $body = $from.' '.$lang('FOLLOWING_YOU');
                $url = '/'.$n['from4link_n'];
                break;
            case Notification::PROJECT_FOLLOW:
                $title = $to;
                $body = $from.' '.$lang('IS_NOW_FOLLOWING').' '.$to;
                $url = '/'.$n['from4link_n'];
                break;
            case Notification::PROJECT_MEMBER:
                $title = $to;
                $body = $lang('YOU_ARE_NOW_MEMBER_OF').' '.$to;
                break;
            case Notification::PROJECT_OWNER:
                $title = $to;
                $body = $lang('YOU_ARE_THE_NEW_OWNER_OF').' '.$to;
                break;
            case Notification::USER_REACTION:
            case Notification::PROJECT_REACTION:
            case Notification::PM_REACTION:
            case Notification::USER_VOTES:
            case Notification::PROJECT_VOTES:
                $title = trim($from.' '.$text($n['text_n']));
                $body = $preview !== '' ? $preview : $title;
                $url = '/'.$n['link_n'];
                break;
            default:
                continue 2;
        }

        $item = [
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'time' => $n['timestamp_n'],
            // what notifyRead.json.php?action=one needs to mark it read
            'read' => [
                'type' => $n['type_n'],
                'hpid' => $n['hpid_n'] ?? 0,
                'from' => $n['fromid_n'],
                'to' => $n['toid_n'] ?? 0,
            ],
        ];
        // one notification for each post (or follower, project): a newer one replaces it
        $item['tag'] = isset($n['hpid_n'])
            ? (str_contains($n['type_n'], 'project') ? 'project:' : 'profile:').$n['hpid_n']
                .(in_array($n['type_n'], Notification::MESSAGE_TYPES, true) ? ':'.$n['type_n'].':'.($n['hcid_n'] ?? '') : '')
            : $n['type_n'].':'.$n['fromid_n'].':'.($n['toid_n'] ?? 0);
        $ret[] = $item;
    }
}

die(Utils::JSONResponse('ok', $ret));
