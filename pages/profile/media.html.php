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
if (!isset($id)) {
    die('$id required');
}

use NERDZ\Core\Media;
use NERDZ\Core\Utils;

/**
 * Provided by pages/profile.php.
 *
 * @var \NERDZ\Core\User $user
 * @var object $info
 */

// The images and videos of the user (/user.media). Everyone sees the ones in the posts and
// comments they can read (Media::publicList); the user sees all of theirs, to manage them:
// the page's #media-manager, that N.media fills from the media host (static/js/jclass.js).
$mine = $user->isLogged() && (int) $_SESSION['id'] === (int) $info->counter;
$older = isset($_GET['older']) && is_string($_GET['older']) ? $_GET['older'] : '';

[$rows, $more] = $mine
    ? [[], false]
    : Media::publicList(
        (int) $info->counter,
        $user->isLogged() ? (int) $_SESSION['id'] : 0,
        $user->getBlacklist(),
        $older
    );

$base = Media::url();
$list = [];
foreach ($rows as $row) {
    $video = $row->kind === 'video';
    $seconds = (int) round((float) $row->duration);
    $list[] = [
        'id_n' => $row->id,
        'video_b' => $video,
        'url_n' => $base.'/'.$row->id.($video ? '.webm' : '.webp'),
        'thumb_n' => $base.'/'.$row->id.'.thumb.webp',
        'width_n' => (int) $row->width,
        'height_n' => (int) $row->height,
        'duration_n' => intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT),
        'date_n' => $user->getDate($row->created),
        'post_n' => Media::postLink($row),
    ];
}

$myvals = [
    'mine_b' => $mine,
    'enabled_b' => Media::enabled(),
    'list_a' => $list,
    'username_n' => $info->username,
    'medialimits_n' => sprintf($user->lang('MEDIA_LIMITS'), Media::MAX_IMAGE_MB, Media::MAX_VIDEO_MB, Media::MAX_VIDEO_SECONDS),
    'more_url_n' => $more && $list !== []
        ? '/'.Utils::userLink($info->username).'media?older='.$list[count($list) - 1]['id_n']
        : '',
];

$user->getTPL()->assign($myvals);

return $user->getTPL()->draw('profile/media', true);
