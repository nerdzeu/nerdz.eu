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

namespace NERDZ\Core\Markdown;

use NERDZ\Core\Media;

/**
 * The sites whose links become embedded players: a link alone on its line, to one of
 * these, and nothing else. Each site is a regular expression that takes the id out of
 * the link, and the embed is built from that id only, never from the link: an id is
 * letters and digits, so the user's text never reaches an iframe's src as it is. The
 * video files of any other host are the exception: their "id" is the whole link, and it
 * goes (escaped) only in the src of a <video>, that runs nothing.
 */
final class Embeds
{
    // the id of every site: [kind => regex], the id is the last group that matched
    private const array SITES = [
        'youtube' => '#^https?://(?:(?:www|m)\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([a-z0-9_-]{6,20})(?:[?&\#].*)?$#i',
        'vimeo' => '#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d+)(?:[/?\#].*)?$#i',
        'dailymotion' => '#^https?://(?:www\.)?(?:dai\.ly/|dailymotion\.com/(?:embed/)?video/)([a-z0-9]+)(?:[_?\#].*)?$#i',
        'facebook' => '#^https?://(?:www\.)?facebook\.com/(?:(?:photo|video)\.php\?(?:.*&)?v=|[a-z0-9._-]+/videos/)(\d+)/?(?:[?&\#].*)?$#i',
        'imgur' => '#^https?://(?:www\.)?(?:i\.)?imgur\.com/([a-z0-9_-]+)\.(?:gifv|webm|mp4)$#i',
        'twitter' => '#^https?://(?:(?:www|mobile)\.)?(?:twitter|x)\.com/(?:[a-z0-9_]+|i(?:/web)?)/status(?:es)?/(\d+)(?:[/?\#].*)?$#i',
        'gist' => '#^https?://gist\.github\.com/(?:[a-z0-9_-]+/)?([0-9a-f]+)/?(?:[?\#].*)?$#i',
        'spotify' => '#^https?://(?:open|play)\.spotify\.com/(?:intl-[a-z-]+/|user/[a-z0-9_.-]+/)?(track|album|playlist|episode|show)/([a-z0-9]+)(?:[?\#].*)?$#i',
        'soundcloud' => '#^https?://(?:www\.)?soundcloud\.com/([a-z0-9_-]+/[a-z0-9_-]+(?:/[a-z0-9_-]+)?)/?(?:[?\#].*)?$#i',
        'deezer' => '#^https?://(?:www\.)?deezer\.com/(?:[a-z]{2}/)?(track|album|playlist)/(\d+)(?:[?\#].*)?$#i',
    ];

    // a video file on any host, https only: no user, quotes, brackets or backslashes in the link
    private const string VIDEO_FILE = '#^https://[a-z0-9.-]+(?::\d+)?/[^\s"\'<>\\\\?\#]+\.(?:mp4|m4v|webm|mov)(?:[?\#][^\s"\'<>\\\\]*)?$#i';

    private const string BLANK = 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==';

    /**
     * The site and the id a link embeds, or null for a link to any other site.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function identify(string $url): ?array
    {
        $url = trim($url);
        // the videos of the media host (Config\MEDIA_URL)
        if (($id = Media::videoId($url)) !== null) {
            return ['nerdz', $id];
        }
        foreach (self::SITES as $kind => $regex) {
            if (preg_match($regex, $url, $m)) {
                // spotify and deezer: the type and the id
                return [$kind, count($m) > 2 ? strtolower($m[1]).'/'.$m[2] : $m[1]];
            }
        }

        return preg_match(self::VIDEO_FILE, $url) ? ['file', $url] : null;
    }

    /** The canonical link of an embed: what the migration writes in place of the old tags. */
    public static function url(string $kind, string $id): string
    {
        return match ($kind) {
            'youtube' => 'https://www.youtube.com/watch?v='.$id,
            'vimeo' => 'https://vimeo.com/'.$id,
            'dailymotion' => 'https://www.dailymotion.com/video/'.$id,
            'facebook' => 'https://www.facebook.com/video.php?v='.$id,
            'imgur' => 'https://i.imgur.com/'.$id.'.gifv',
            'twitter' => 'https://twitter.com/i/status/'.$id,
            'gist' => 'https://gist.github.com/'.$id,
            'spotify' => 'https://open.spotify.com/'.$id,
            'soundcloud' => 'https://soundcloud.com/'.$id,
            'deezer' => 'https://www.deezer.com/'.$id,
            'nerdz' => Media::url().'/'.$id.'.webm',
            'file' => $id,
            default => throw new \InvalidArgumentException('Unknown site '.$kind),
        };
    }

    /**
     * The HTML of the embed of a link, or null if the link is not to a known site.
     * $truncate: the compact form of the lists of comments, a thumbnail for the videos.
     */
    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    public static function html(string $url, bool $truncate, string $videoLabel = 'Video', string $loading = 'Loading'): ?string
    {
        if (($site = self::identify($url)) === null) {
            return null;
        }
        [$kind, $id] = $site;
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        switch ($kind) {
            case 'twitter':
                return '<img data-id="'.$id.'" data-uuid="'.mt_rand().'" src="'.self::BLANK.'" onload="N.loadTweet(this)"'.($truncate ? ' height="220"' : '').'>';
            case 'gist':
                return '<div class="gistLoad" data-id="'.$id.'" id="gist-'.$id.'">'.$e($loading).'...</div>';
            case 'spotify':
                return '<iframe src="https://open.spotify.com/embed/'.$id.'" width="300" height="80" frameborder="0" allowtransparency="true" allow="encrypted-media"></iframe>';
            case 'soundcloud':
                return '<iframe width="100%" height="166" scrolling="no" frameborder="no" src="https://w.soundcloud.com/player/?url='.rawurlencode('https://soundcloud.com/'.$id).'"></iframe>';
            case 'deezer':
                [$type, $num] = explode('/', $id);
                $height = $truncate ? '80' : '240';

                return '<iframe src="https://www.deezer.com/plugins/player?height='.$height.'&amp;type='.$type.($type === 'track' ? 's' : '').'&amp;id='.$num.'" width="100%" height="'.$height.'" scrolling="no" frameborder="no"></iframe>';
        }

        // the videos of the media host: a player of the browser, with the poster of the video; in
        // the compact form its thumbnail, that N.yt turns into the player
        if ($kind === 'nerdz') {
            $base = $e(Media::url());
            if ($truncate) {
                return '<a class="yt_frame" data-vid="'.$id.'" data-host="nerdz" data-base="'.$base.'">'.
                    '<span>'.$e($videoLabel).'</span>'.
                    '<img src="'.$base.'/'.$id.'.thumb.webp" alt="" width="130" height="130" style="float:left;margin-right:4px;object-fit:cover" />'.
                    '</a>';
            }

            return '<div style="width:100%; text-align:center">'.self::nerdzVideo($base, $id).'</div>';
        }

        // a video file of another host: the browser asks that host nothing until it is played, so
        // there is no thumbnail: the compact form (the home, the boards, the comments) is a small
        // player, that becomes as large as the others when it is played. Its box is 16:9 until the
        // video tells its own ratio
        if ($kind === 'file') {
            return '<div style="width:100%; text-align:center"><video src="'.$e($id).'" controls playsinline preload="none"'.
                ($truncate ? ' onplay="this.style.width=\'560px\'"' : '').
                ' style="width:'.($truncate ? '260px' : '560px').'; aspect-ratio:auto 16/9; max-width:100%; max-height:80vh"></video></div>';
        }

        // the videos
        if ($truncate) {
            [$thumb, $height, $onload] = match ($kind) {
                'youtube' => ['https://i1.ytimg.com/vi/'.$id.'/hqdefault.jpg', 130, ''],
                'vimeo' => [self::BLANK, 130, 'N.vimeoThumbnail(this)'],
                'dailymotion' => ['https://www.dailymotion.com/thumbnail/video/'.$id, 100, ''],
                'facebook' => [self::BLANK, 100, 'N.facebookThumbnail(this)'],
                'imgur' => ['https://i.imgur.com/'.$id.'b.gifv', 130, ''],
                default => throw new \LogicException('Not a video: '.$kind),
            };

            return '<a class="yt_frame" data-vid="'.$id.'" data-host="'.$kind.'">'.
                '<span>'.$e($videoLabel).'</span>'.
                '<img src="'.$thumb.'" alt="" width="130" height="'.$height.'" style="float:left;margin-right:4px"'.($onload ? ' onload="'.$onload.'"' : '').' />'.
                '</a>';
        }

        $player = match ($kind) {
            'youtube' => '<iframe title="YouTube video" style="width:560px; height:340px; border:0px; margin: auto;" src="https://www.youtube.com/embed/'.$id.'?wmode=opaque" allowfullscreen></iframe>',
            'vimeo' => '<iframe src="https://player.vimeo.com/video/'.$id.'?badge=0&amp;color=ffffff" width="500" height="281" style="margin: auto" frameborder="0" allowfullscreen></iframe>',
            'dailymotion' => '<iframe frameborder="0" style="margin: auto" width="480" height="270" src="https://www.dailymotion.com/embed/video/'.$id.'" allowfullscreen></iframe>',
            'facebook' => '<iframe style="margin: auto" src="https://www.facebook.com/video/embed?video_id='.$id.'" frameborder="0"></iframe>',
            'imgur' => '<video src="https://i.imgur.com/'.$id.'.webm" controls></video>',
            default => throw new \LogicException('Not a video: '.$kind),
        };

        return '<div style="width:100%; text-align:center">'.$player.'</div>';
    }

    /** The player of a video of the media host; $base is the escaped Media::url(). */
    private static function nerdzVideo(string $base, string $id): string
    {
        return '<video src="'.$base.'/'.$id.'.webm" poster="'.$base.'/'.$id.'.poster.webp" controls playsinline preload="none"'.
            ' style="max-width:100%; max-height:80vh"></video>';
    }
}
