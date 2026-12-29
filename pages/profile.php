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

use NERDZ\Core\Browser;
use NERDZ\Core\Config;
use NERDZ\Core\System;
use NERDZ\Core\Db;
use NERDZ\Core\Messages;
use NERDZ\Core\Rank;
use NERDZ\Core\Trend;
use NERDZ\Core\Utils;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 * @var object $info
 * @var int $id
 * @var int|false $pid
 */

$vals = [];
$vals['logged_b'] = $user->isLogged();
$vals['id_n'] = $info->counter;

$vals['canwriteissue_b'] = false;
$vals['canwritenews_b'] = $user->isLogged() && $info->counter == $_SESSION['id'];

$vals['canshowmenu_b'] = $vals['logged_b'] && ($_SESSION['id'] != $info->counter);

$vals['canifollow_b'] = false;
$vals['caniblacklist_b'] = false;

if ($vals['logged_b']) {
    $vals['canifollow_b'] = !$user->isFollowing($info->counter);
    $vals['caniblacklist_b'] = !$user->hasInBlacklist($info->counter);
}

$vals['privateprofile_b'] = !$info->private;
$vals['singlepost_b'] = $pid !== false;
$vals['friends_b'] = isset($action) && $action == 'friends';
$vals['followers_b'] = isset($action) && $action == 'followers';
$vals['following_b'] = isset($action) && $action == 'following';
$vals['interactions_b'] = isset($action) && $action == 'interactions';
// the user's images and videos (/user.media): media_b is the uploads', in every page
$vals['mediatab_b'] = isset($action) && $action == 'media';

$enter = $vals['interactions_b'] && !$vals['logged_b']
    ? false
    : (!$vals['privateprofile_b'] && $vals['logged_b']) || $vals['privateprofile_b'];

if ($enter) {
    $vals['avatar256_n'] = $user->getAvatar($info->counter, 256);
    // the user on their own profile: they can change the picture there (.avatar-box, N.media)
    $vals['canchangeavatar_b'] = $vals['logged_b'] && $info->counter == $_SESSION['id'] && NERDZ\Core\Media::enabled();
    $vals['avatardefault_b'] = $user->hasDefaultAvatar($info->counter);

    $vals['onerrorimgurl_n'] = System::getResourceDomain().'/static/images/onErrorImg.php';
    $vals['website_n'] = $vals['website4link_n'] = empty($info->website) ? 'http://'.Config\SITE_HOST : $info->website;

    if (!preg_match('#(^http:\/\/|^https:\/\/|^ftp:\/\/)#i', $vals['website4link_n'])) {
        $vals['website4link_n'] = 'http://'.$vals['website4link_n'];
    }

    $ida = [':id' => $info->counter];

    if (!($o = Db::query(
        [
            'SELECT EXTRACT(EPOCH FROM "registration_time") AS registration_time from "users" WHERE "counter" = :id',
                $ida,
            ],
        Db::FETCH_OBJ
    ))) {
        die($user->lang('ERROR'));
    }

    $userTpl = $user->getTemplate($info->counter);
    $templates = System::getAvailableTemplates();
    $vals['template_n'] = '';

    foreach ($templates as $pair) {
        if ($pair['number'] == $userTpl) {
            $vals['template_n'] = $pair['name'];
            break;
        }
    }

    $vals['registrationtime_n'] = $user->getDate($o->registration_time);
    $vals['username_n'] = $info->username;
    $vals['username4link_n'] = Utils::userLink($info->username);
    $vals['lang_n'] = $user->getLanguage($info->counter);
    $vals += $user->getPresence($info->counter);

    $vals['name_n'] = ucfirst($info->name);
    $vals['surname_n'] = ucfirst($info->surname);

    [$year, $month, $day] = explode('-', $info->birth_date);
    $vals['birthdate_n'] = $day.'/'.$month.'/'.$year;

    $apcu_name = 'usercomments'.$info->counter.Config\SITE_HOST;
    if (!($stuff = Utils::apcu_get($apcu_name))) {
        $stuff = Utils::apcu_set($apcu_name, function () use ($user, $ida) {
            if (!(
                $o = Db::query(
                    [
                    'SELECT COUNT("hcid") AS cc FROM "comments" WHERE "from" = :id',
                        $ida,
                    ],
                    Db::FETCH_OBJ
                )
            )) {
                die($user->lang('ERROR'));
            }

            $n = $o->cc;

            if (!(
                $o = Db::query(
                    [
                    'SELECT COUNT("hcid") AS cc FROM "groups_comments" WHERE "from" = :id',
                        $ida,
                    ],
                    Db::FETCH_OBJ
                )
            )) {
                die($user->lang('ERROR'));
            }

            return ['n' => $n + $o->cc];
        }, 300);
    }

    $vals['totalcomments_n'] = $stuff['n'];
    $vals['rank_n'] = Rank::name($user, Rank::level($stuff['n']));
    $vals['rankprogress_n'] = Rank::progress($user, $stuff['n']);

    if (!(
        $o = Db::query(
            [
            'SELECT EXTRACT(EPOCH FROM "last") AS last from "users" WHERE "counter" = :id',
                $ida,
            ],
            Db::FETCH_OBJ
        )
    )) {
        die($user->lang('ERROR'));
    }

    $vals['following_n'] = $user->getFollowingCount($info->counter);
    $vals['followers_n'] = $user->getFollowersCount($info->counter);
    $vals['friends_n'] = $user->getFriendsCount($info->counter);
    // the files of the user's media tab (/user.media) the reader sees
    $vals['mediacount_n'] = NERDZ\Core\Media::publicCount(
        (int) $info->counter,
        $vals['logged_b'] ? (int) $_SESSION['id'] : 0,
        $user->getBlacklist()
    );

    $vals['lastvisit_n'] = $user->getDate($o->last);

    if (!$vals['singlepost_b'] && !$vals['friends_b'] && !$vals['followers_b'] && !$vals['following_b'] && !$vals['interactions_b'] && !$vals['mediatab_b']) {
        if (!$user->hasClosedProfile($info->counter)) {
            $vals['canwrite_b'] = true;
        } else {
            $vals['canwrite_b'] = $vals['logged_b'] && ($info->counter == $_SESSION['id'] || in_array($_SESSION['id'], $user->getWhitelist($info->counter)));
        }
    } else {
        $vals['canwrite_b'] = false; // don't show textarea when in a singlepost
    }

    // escaped in the database; parts of it are in the names and in the versions
    $vals['useragent_a'] = array_map(
        static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8'),
        new Browser(html_entity_decode($info->http_user_agent, ENT_QUOTES, 'UTF-8'))->getArray()
    );

    $vals['karmaposts_n'] = $user->getKarma('post', $info->counter);
    $vals['karmacomments_n'] = $user->getKarma('comment', $info->counter);

    $vals['biography_n'] = new Messages()->render($info->biography, true);
    $vals['quotes_a'] = explode("\n", trim($info->quotes));
    if (count($vals['quotes_a']) == 1 && empty($vals['quotes_a'][0])) {
        $vals['quotes_a'] = [];
    } else {
        foreach ($vals['quotes_a'] as $qid => $val) {
            $vals['quotes_a'][$qid] = trim($val);
            if (empty($vals['quotes_a'][$qid])) {
                unset($vals['quotes_a'][$qid]);
            }
        }
    }

    $vals['interests_a'] = $user->getInterests($info->counter);
    $vals['hashtags_a'] = Trend::ofUser((int) $info->counter, !$vals['logged_b']);

    // the invisible projects only for who is in them
    $listed = \NERDZ\Core\Project::listed($user->isLogged() ? (int) $_SESSION['id'] : 0);

    if (!(
        $r = Db::query(
            [
            'SELECT "name"
            FROM "groups" g INNER JOIN "groups_owners" go
            ON go."to" = g.counter
            WHERE go."from" = :id AND '.$listed,
            $ida,
        ],
            Db::FETCH_STMT
        )
    )) {
        die($user->lang('ERROR'));
    }

    $vals['ownerof_a'] = [];
    $i = 0;
    while (($o = $r->fetch(PDO::FETCH_OBJ))) {
        $vals['ownerof_a'][$i]['name_n'] = $o->name;
        $vals['ownerof_a'][$i]['username_n'] = $o->name;
        $vals['ownerof_a'][$i]['name4link_n'] = Utils::projectLink($o->name);
        ++$i;
    }
    usort($vals['ownerof_a'], \NERDZ\Core\Utils::sortByUsername(...));

    if (!(
        $r = Db::query(
            [
            'SELECT "name" FROM "groups" g INNER JOIN "groups_members" ON g."counter" = "groups_members"."to" WHERE "from" = :id AND '.$listed,
            $ida,
        ],
            Db::FETCH_STMT
        )
    )) {
        die($user->lang('ERROR'));
    }

    $vals['memberof_a'] = [];
    $i = 0;
    while (($o = $r->fetch(PDO::FETCH_OBJ))) {
        $vals['memberof_a'][$i]['name_n'] = $o->name;
        $vals['memberof_a'][$i]['username_n'] = $o->name;
        $vals['memberof_a'][$i]['name4link_n'] = Utils::projectLink($o->name);
        ++$i;
    }

    usort($vals['memberof_a'], \NERDZ\Core\Utils::sortByUsername(...));

    if (!(
        $r = Db::query(
            [
            'SELECT "name" FROM "groups" g INNER JOIN "groups_followers" ON g."counter" = "groups_followers"."to" WHERE "from" = :id AND '.$listed,
            $ida,
        ],
            Db::FETCH_STMT
        )
    )) {
        die($user->lang('ERROR'));
    }

    $vals['userof_a'] = [];
    $i = 0;
    while (($o = $r->fetch(PDO::FETCH_OBJ))) {
        $vals['userof_a'][$i]['name_n'] = $o->name;
        $vals['userof_a'][$i]['username_n'] = $o->name;
        $vals['userof_a'][$i]['name4link_n'] = Utils::projectLink($o->name);
        ++$i;
    }

    usort($vals['userof_a'], \NERDZ\Core\Utils::sortByUsername(...));

    $vals['github_n'] = $info->github;
    $vals['telegram_n'] = $vals['logged_b'] ? $info->telegram : '';
    $vals['jabber_n'] = $vals['logged_b'] ? $info->jabber : '';
    $vals['skype_n'] = $vals['logged_b'] ? $info->skype : '';
    $vals['steam_n'] = $vals['logged_b'] ? $info->steam : '';
    $vals['facebook_n'] = $vals['logged_b'] ? $info->facebook : '';
    $vals['twitter_n'] = $vals['logged_b'] ? $info->twitter : '';
    $vals['id_n'] = $id;

    // single post like nessuno.1
    $found = false;
    if ($vals['singlepost_b']) {
        if ($user->hasInBlacklist($id)) {
            //fake post not found [ same trick in the header ]

            $user->getTPL()->draw('profile/postnotfound');
        } elseif (!(
            $post = Db::query(
                [
                'SELECT "hpid","from" FROM "posts" WHERE "pid" = :pid AND "to" = :id',
                array_merge(
                    [':pid' => $pid],
                    $ida
                ),
            ],
                Db::FETCH_OBJ
            )
        ) || $user->hasInBlacklist($post->from)) { // fake post not found
            $user->getTPL()->draw('profile/postnotfound');
        } else {
            // required for singlepost
            $hpid = $post->hpid;
            $vals['post_n'] = require_once $_SERVER['DOCUMENT_ROOT'].'/pages/profile/singlepost.html.php';
            $found = true;
        }
    } elseif ($vals['friends_b']) {
        $vals['post_n'] = require_once $_SERVER['DOCUMENT_ROOT'].'/pages/profile/friends.html.php';
    } elseif ($vals['following_b']) {
        $vals['post_n'] = require_once $_SERVER['DOCUMENT_ROOT'].'/pages/profile/following.html.php';
    } elseif ($vals['followers_b']) {
        $vals['post_n'] = require_once $_SERVER['DOCUMENT_ROOT'].'/pages/profile/followers.html.php';
    } elseif ($vals['interactions_b']) {
        $vals['post_n'] = require_once $_SERVER['DOCUMENT_ROOT'].'/pages/profile/interactions.html.php';
    } elseif ($vals['mediatab_b']) {
        $vals['post_n'] = require_once $_SERVER['DOCUMENT_ROOT'].'/pages/profile/media.html.php';
    }

    if (($vals['singlepost_b'] && $found) || !$vals['singlepost_b']) {
        $user->getTPL()->assign($vals);
        $user->getTPL()->draw('profile/layout');
    }
} else {
    $included = true;
    require_once $_SERVER['DOCUMENT_ROOT'].'/pages/register.php';
    $vals['presentation_n'] = ''; // delete the presentation
    $user->getTPL()->assign($vals);
    $user->getTPL()->draw('profile/closed');
}
