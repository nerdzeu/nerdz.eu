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

namespace NERDZ\Tools\Markdown;

use NERDZ\Core\Messages;
use NERDZ\Core\Utils;
use NERDZ\Core\Config;
use NERDZ\Core\System;

/**
 * The BBCode renderer of the site before Markdown, as it was: the converter reads what it
 * gives (BbcodeToMarkdown), to write the Markdown that renders the same.
 */
class Legacy extends Messages
{
    // regular expressions used to parse the [video] bbcode
    public const YOUTUBE_REGEXP = '#^https?://(?:(?:www|m)\.)?(?:youtube\.com/watch(?:\?v=|\?.+?&v=)|youtu\.be/)([a-z0-9_-]+)#i';
    public const VIMEO_REGEXP = '#^https?://(?:www\.)?vimeo\.com.+?(\d+).*$#i';
    public const DMOTION_REGEXP = '#^https?://(?:www\.)?(?:dai\.ly/|dailymotion\.com/(?:.+?video=|(?:video|hub)/))([a-z0-9]+)#i';
    public const FACEBOOK_REGEXP = '#^https?://(?:www\.)?facebook\.com/(?:(?:photo|video)\.php(?:\?v=|\?.+?&v=)|[a-z0-9._-]+/videos/)(\d+)/?#i';
    public const IMGUR_REGEXP = '#^https?://(?:www\.)?(?:i\.)?imgur\.com/([a-z0-9_-]+)\.(?:gifv|webm)$#i';
    public const HASHTAG_MAXLEN = 44;

    public function getCodes($str)
    {
        $codeTypes = [
            // tag => attributes
            'code' => [
                'start' => '[code=', // start code
                'end' => '[/code]', // end code
                'start_len' => 6,    // start code lenghth
                'end_len' => 7,     // end code lenght
            ],
            'c' => [
                'start' => '[c=', // start code
                'end' => '[/c]', // end code
                'start_len' => 3, // start code lenghth
                'end_len' => 4, ], // end code lenght
            ];

        $zzz = strtolower($str);
        $codecounter = 0;
        $ncod = 1;
        $ret = [];
        foreach ($codeTypes as $tag => $codeType) {
            $epos = $key = $i = 0;
            $codes = $start = $end = [];
            $start[$key] = strpos($zzz, $codeType['start'], 0);
            $end[$key] = strpos($zzz, $codeType['end'], 0);

            while ((false !== $start[$key]) && (false !== $end[$key])) {
                ++$key;
                $start[$key] = strpos($zzz, $codeType['start'], $end[$key - 1] + $codeType['start_len']);
                $end[$key] = strpos($zzz, $codeType['end'], $end[$key - 1] + $codeType['end_len']);
            }

            while ($key > 0) {
                $codes[] = substr(
                    $str,
                    $start[$i] + $codeType['start_len'],
                    $end[$i] - $start[$i] - $codeType['start_len']
                );
                ++$i;
                --$key;
            }
            $epos = $i;

            for ($i = 0;$i < $epos;++$i) {
                $lang = $code = null;
                for ($x = 0;$x < static::HASHTAG_MAXLEN;++$x) {
                    if (isset($codes[$i][$x]) && $codes[$i][$x] == ']') {
                        $lang = substr($codes[$i], 0, $x);
                        $code = substr($codes[$i], $x + 1);
                        break;
                    }
                }
                if ($lang !== null && isset($code[1])) {
                    $ret[$codecounter]['lang'] = $lang;
                    $ret[$codecounter]['code'] = $code;
                    $ret[$codecounter]['tag'] = $tag;
                    ++$codecounter;
                }
            }
            //$key = $i = 0;
        }

        return $ret;
    }

    private static function hashtag(&$str)
    {
        return preg_replace_callback('/(?!\[(?:url(?:=)|c(?:ode)?=|video|yt|youtube|music|img|twitter)[^\]]*\])([\W]|^)(#(?!\d+[\W])[\w]{1,'.static::HASHTAG_MAXLEN.'})(?![^\[]*\[\/(?:url|code|c|video|yt|youtube|music|img|twitter)\])/iu', fn ($m) => $m[1].'<a href="/search.php?q='.urlencode($m[2]).'">'.$m[2].'</a>', $str);
    }

    // Placeholders for the code and math blocks while the other tags are parsed.
    // They are control characters the message can't contain (bbcode() removes them first),
    // and they hold no '<', '>' or '"': a placeholder must never look like markup.
    public const CODE_MARK = "\x1A";
    public const MATH_MARK = "\x1B";

    /**
     * Makes a user-supplied value safe inside a double-quoted attribute that bbcode() writes:
     * no quote or angle bracket can close it, and no '[' or ']' is left for the tags parsed
     * later to expand inside it. Placeholders are dropped: code or math have no place there.
     */
    private static function attr($value)
    {
        $value = preg_replace('#['.static::CODE_MARK.static::MATH_MARK.']\d*['.static::CODE_MARK.static::MATH_MARK.']?#', '', $value);

        return strtr(
            htmlspecialchars(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'),
            ['[' => '&#91;', ']' => '&#93;']
        );
    }

    /**
     * The items of a [list]: the text between the [*] markers, without the line breaks
     * (<br />, from the newlines) and spaces around it; empty items are dropped.
     */
    private static function listItems($body)
    {
        $items = [];
        foreach (explode('[*]', $body) as $item) {
            $item = preg_replace('#^(?:\s|<br />)+|(?:\s|<br />)+$#', '', $item);
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * [quote]text[/quote] and [quote=name]text[/quote], nested in any way. Each [/quote]
     * closes the innermost open quote: the last [quote] or [quote=name] before it, so the
     * quotes are rendered from the inside out. A scan of the string, not a regular
     * expression: PCRE's limits failed on long quotes. Unpaired tags stay as they are.
     */
    private static function quotes($str, $domain)
    {
        $from = 0; // where the next opener can be: before it, only unpaired [/quote]s
        while (($close = stripos($str, '[/quote]', $from)) !== false) {
            $before = substr($str, $from, $close - $from);
            $plain = strripos($before, '[quote]');
            $named = strripos($before, '[quote=');
            if ($plain === false && $named === false) {
                $from = $close + 8; // nothing opens it
                continue;
            }
            $open = $from + max($plain === false ? -1 : $plain, $named === false ? -1 : $named);
            $name = null;
            $start = $open + 7; // after "[quote]" or "[quote="
            if ($named !== false && $open === $from + $named) {
                $end = strpos($str, ']', $start);
                if ($end === false || $end >= $close || $end === $start) {
                    $from = $close + 8; // [quote= without a name
                    continue;
                }
                $name = substr($str, $start, $end - $start);
                $start = $end + 1;
            }
            $text = substr($str, $start, $close - $start);
            if ($text === '') {
                $from = $close + 8;
                continue;
            }
            $html = '<div class="quote">'.($name === null ? '' : '
                    <div style="font-weight: bold">'.$name.':</div>').'
                    <span style="float: left; margin-top: 5px">
                    <img src="'.$domain.'/static/images/oquotes.gif" alt="quote" width="20" height="11" />
                    </span>
                    <div style="font-style:italic">
                    <blockquote style="margin-left: 3%">'.trim($text).'</blockquote>
                    </div>
                    <span style="float: right">
                    <img src="'.$domain.'/static/images/cquotes.gif" alt="cquote" width="20" height="11" />
                    </span>
                    </div>';
            $str = substr($str, 0, $open).$html.substr($str, $close + 8);
        }

        return $str;
    }

    public function bbcode($str, $truncate = null, $type = null, $pid = null, $id = null)
    {
        $str = str_replace([static::CODE_MARK, static::MATH_MARK], '', $str);

        // code blocks are not parsed: swap them for placeholders until the end
        $codes = $this->getCodes($str);
        $index = 0;
        foreach ($codes as $code) {
            $str = str_ireplace("[{$code['tag']}={$code['lang']}]{$code['code']}[/{$code['tag']}]", static::CODE_MARK.$index.static::CODE_MARK, $str);
            ++$index;
        }

        // neither are formulas: MathJax renders them in the browser. Taking them out now,
        // before any tag becomes HTML, means strip_tags only ever sees the user's own text.
        $maths = [];
        $str = preg_replace_callback('#(\[math\]|\[m\])(.+?)(\[/math\]|\[/m\])#is', function ($m) use (&$maths) {
            $maths[] = $m[1].strip_tags($m[2]).$m[3];

            return static::MATH_MARK.(count($maths) - 1).static::MATH_MARK;
        }, $str);

        $domain = System::getResourceDomain();
        $str = self::hashtag($str);
        $str = str_replace("\n", '<br />', $str);

        $validURL = function ($m) {
            $m[1] = trim($m[1]);
            if (!Utils::isValidURL($m[1])) {
                $m[1] = 'http://'.$m[1];
                if (!Utils::isValidURL($m[1])) {
                    return '<b>'.$this->user->lang('INVALID_URL').'</b>';
                }
            }
            $url = $m[1];
            $url_info = parse_url($url);
            if (!$url_info) {
                return '<b>'.$this->user->lang('INVALID_URL').'</b>';
            }
            $local = Utils::isHostIn($url_info['host'] ?? '', System::getSafeCookieDomainName());
            $url = static::stripTags($url);
            if (!$local) {
                $url = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
                $url = '/out.php?url='.urlencode($url).'&hmac='.Utils::getHMAC($url, Config\CAMO_KEY);
            }
            $url = self::attr($url);

            return isset($m[2])
                ? '<a href="'.$url.'" onclick="window.open(this.href); return false">'.$m[2].'</a>'
                : '<a href="'.$url.'" onclick="window.open(this.href); return false">'.$m[1].'</a>';
        };

        $str = preg_replace_callback('#\[url=&quot;(.+?)&quot;\](.+?)\[/url\]#i', fn ($m) => $validURL($m), $str);
        $str = preg_replace_callback('#\[url=(.+?)\](.+?)\[/url\]#i', fn ($m) => $validURL($m), $str);
        $str = preg_replace_callback('#\[url\](.+?)\[/url\]#i', fn ($m) => $validURL($m), $str);

        $str = preg_replace('#\[i\](.+?)\[/i\]#i', '<span style="font-style:italic">$1</span>', $str);
        $str = preg_replace('#\[cur\](.+?)\[/cur\]#i', '<span style="font-style:italic">$1</span>', $str);
        $str = preg_replace('#\[gist\]([0-9a-z]+)\[/gist\]#i', '<div class="gistLoad" data-id="$1" id="gist-$1">'.$this->user->lang('LOADING').'...</div>', $str);
        $str = preg_replace('#\[b\](.+?)\[/b\]#i', '<span style="font-weight:bold">$1</span>', $str);
        $str = preg_replace('#\[del\](.+?)\[/del\]#i', '<del>$1</del>', $str);
        $str = preg_replace('#\[u\](.+?)\[/u\]#i', '<u>$1</u>', $str);
        $str = preg_replace('#\[hr\]#i', '<hr style="clear:both" />', $str);
        $str = preg_replace('#\[small\](.+?)\[/small\]#i', '<span style="font-size:7pt">$1</span>', $str);
        $str = preg_replace('#\[big\](.+?)\[/big\]#i', '<span style="font-size:14pt">$1</span>', $str);
        $str = preg_replace('#\[wat\]#i', '<span style="font-size:22pt">WAT</span>', $str);

        $str = preg_replace_callback('#\[user\](.+?)\[/user\]#i', function ($m) {
            $m[1] = static::stripTags($m[1]);
            return '<a href="/'.Utils::userLink($m[1])."\">{$m[1]}</a>";
        }, $str);
        $str = preg_replace_callback('#\[project\](.+?)\[/project\]#i', function ($m) {
            $m[1] = static::stripTags($m[1]);
            return '<a href="/'.Utils::projectLink($m[1])."\">{$m[1]}</a>";
        }, $str);
        $str = preg_replace_callback('#\[wiki=([a-z]{2})\](.+?)\[/wiki\]#i', function ($m) {
            $m[2] = static::stripTags($m[2]);
            return '<a href="https://'.$m[1].'.wikipedia.org/wiki/'.urlencode(str_replace(' ', '_', html_entity_decode($m[2], ENT_QUOTES, 'UTF-8')))."\" onclick=\"window.open(this.href); return false\">{$m[2]} @Wikipedia - {$m[1]}</a>";
        }, $str);
        $str = preg_replace_callback('#\[list\](.+?)\[\/list\]#i', function ($m) {
            $arr = self::listItems($m[1]);
            if (empty($arr)) {
                return $m[0];
            }

            $ret = '<ul>';
            foreach ($arr as $v) {
                $ret .= '<li>'.$v.'</li>';
            }
            $ret .= '</ul>';

            return $ret;
        }, $str, 20); //ok

        $str = preg_replace_callback('#\[list[\s]+type=&quot;(1|a|i)&quot;\](.+?)\[\/list\]#i', function ($m) {
            $arr = self::listItems($m[2]);
            if (empty($arr)) {
                return $m[0];
            }

            $ret = '<ol type="'.$m[1].'">';
            foreach ($arr as $v) {
                $ret .= '<li>'.$v.'</li>';
            }
            $ret .= '</ol>';

            return $ret;
        }, $str, 10); //ok

        $str = preg_replace_callback('#\[list[\s]+start=&quot;(\-?\d+)&quot;\](.+?)\[\/list\]#i', function ($m) {
            $arr = self::listItems($m[2]);
            if (empty($arr)) {
                return $m[0];
            }

            $ret = '<ol start="'.$m[1].'">';
            foreach ($arr as $v) {
                $ret .= '<li>'.$v.'</li>';
            }
            $ret .= '</ol>';

            return $ret;
        }, $str, 10);//ok

        $str = preg_replace_callback('#\[list[\s]+start=&quot;(\-?\d+)&quot;[\s]+type=&quot;(1|a|i)&quot;\](.+?)\[\/list\]#i', function ($m) {
            $arr = self::listItems($m[3]);
            if (empty($arr)) {
                return $m[0];
            }

            $ret = '<ol start="'.$m[1].'" type="'.$m[2].'">';
            foreach ($arr as $v) {
                $ret .= '<li>'.$v.'</li>';
            }
            $ret .= '</ol>';

            return $ret;
        }, $str, 10);//ok

        $str = preg_replace_callback('#\[list[\s]+type=&quot;(1|a|i)&quot;[\s]+start=&quot;(\-?\d+)&quot;\](.+?)\[\/list\]#i', function ($m) {
            $arr = self::listItems($m[3]);
            if (empty($arr)) {
                return $m[0];
            }

            $ret = '<ol start="'.$m[2].'" type="'.$m[1].'">';
            foreach ($arr as $v) {
                $ret .= '<li>'.$v.'</li>';
            }
            $ret .= '</ol>';

            return $ret;
        }, $str, 10);

        // Quote in comments, new version
        while (preg_match('#\[commentquote=(.+?)\](.+?)\[/commentquote\]#i', $str)) {
            $str = preg_replace_callback('#\[commentquote=(.+?)\](.+?)\[/commentquote\]#i', fn ($m) => '<div class="qu_main"><div class="qu_user">'.$m[1].'</div>'.$m[2].'</div>', $str, 1);
        }

        $str = self::quotes($str, $domain);

        while (preg_match('#\[spoiler\](.+?)\[/spoiler\]#i', $str)) {
            $str = preg_replace(
                '#\[spoiler\](.+?)\[/spoiler]#i',
                '<div class="spoiler" onclick="var c = $(this).children(\'div\'); c.toggle(\'fast\'); c.on(\'click\',function(e) {e.stopPropagation();});">
                <span style="font-weight: bold; cursor:pointer">SPOILER:</span>
                <div style="display:none"><hr /></div>
                <div style="display:none; margin-left:3%;overflow:hidden">$1</div>
                </div>',
                $str,
                1
            );
        }

        while (preg_match('#\[spoiler=(.+?)\](.+?)\[/spoiler\]#i', $str)) {
            $str = preg_replace(
                '#\[spoiler=(.+?)\](.+?)\[/spoiler]#i',
                '<div class="spoiler" onclick="var c = $(this).children(\'div\'); c.toggle(\'fast\'); c.on(\'click\',function(e) {e.stopPropagation();});">
                <span style="font-weight: bold; cursor:pointer">$1:</span>
                <div style="display:none"><hr /></div>
                <div style="display:none; margin-left:3%;overflow:hidden">$2</div>
                </div>',
                $str,
                1
            );
        }

        $str = preg_replace_callback('#\[music\]\s*(.+?)\s*\[/music\]#i', function ($m) use ($truncate) {
            $uri = static::stripTags(strip_tags(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')));
            if (stripos($uri, 'spotify') !== false) {
                if (preg_match('#^(?:spotify:track:[\d\w]+)|(?:spotify:user:[\w\d]+:playlist:[\w\d]+)$#i', $uri)) {
                    $ID = $uri;
                } elseif (preg_match('#^https?://(?:open|play)\.spotify\.com/track/[\w\d]+$#i', $uri)) {
                    $ID = 'spotify:track:'.basename($uri);
                } elseif (preg_match('#^https?://(?:open|play)\.spotify\.com/user/([\w\d]+)/playlist/[\w\d]+#i', $uri, $matches)) {
                    $ID = "spotify:user:{$matches[1]}:playlist:".basename($uri);
                } else {
                    return $m[0];
                }

                return '<iframe src="https://embed.spotify.com/?uri='.$ID.'" width="300" height="80" frameborder="0" allowtransparency="true"></iframe>';
            } elseif (preg_match('#^https?://soundcloud\.com/\S+/\S+$#i', $uri)) {
                return '<iframe width="100%" height="166" scrolling="no" frameborder="no" src="https://w.soundcloud.com/player/?url='.rawurlencode($uri).'"></iframe>';
            } elseif (preg_match('#^https?://(?:www\.)?deezer\.com/(track|album|playlist)/(\d+)$#', $uri, $match)) {
                $a_type = $match[1].($match[1] == 'track' ? 's' : '');
                $a_height = $truncate ? '80' : '240';

                return "<iframe src='https://www.deezer.com/plugins/player?height={$a_height}&type={$a_type}&id={$match[2]}' width='100%' height='{$a_height}' scrolling='no' frameborder='no'></iframe>";
            } elseif (filter_var($uri, FILTER_VALIDATE_URL, FILTER_FLAG_PATH_REQUIRED)) {
                return '<audio preload="none" controls src="'.self::attr($uri).'"></audio>';
            } else {
                return $m[0];
            }
        }, $str, 10);

        $str = preg_replace_callback('#\[twitter\]\s*(.+?)\s*\[/twitter\]#i', function ($m) use ($truncate) {
            // The reason for the 'data-uuid' attribute is in the jclass.js file, in the loadTweet function.
            // with a fixed height (220px - when truncate is true - js trimmer can handle post size
            if (!(is_numeric($m[1]) || Utils::isValidURL($m[1]))) {
                return $m[0];
            }
            $m[1] = static::stripTags($m[1]);

            return '<img data-id="'.self::attr($m[1]).'" data-uuid="'.mt_rand().'" src="data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==" onload="N.loadTweet(this)"'.($truncate ? ' height="220"' : '').'>';
        }, $str, 10);

        if ($truncate) {
            $videoCallback = function ($m) {
                $v_url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
                $output = [];
                if (preg_match(static::YOUTUBE_REGEXP, $v_url, $match)) {
                    $output = ['youtube', $match[1], 'https://i1.ytimg.com/vi/'.$match[1].'/hqdefault.jpg', 130];
                } elseif (preg_match(static::VIMEO_REGEXP, $v_url, $match)) {
                    $output = ['vimeo', $match[1], 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==', 130, 'N.vimeoThumbnail(this)'];
                } elseif (preg_match(static::DMOTION_REGEXP, $v_url, $match)) {
                    $output = ['dailymotion', $match[1], 'https://www.dailymotion.com/thumbnail/video/'.$match[1], 100];
                } elseif (preg_match(static::FACEBOOK_REGEXP, $v_url, $match)) {
                    $output = ['facebook', $match[1], 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==', 100, 'N.facebookThumbnail(this)'];
                } elseif (preg_match(static::IMGUR_REGEXP, $v_url, $match)) {
                    $output = ['imgur', $match[1], 'https://i.imgur.com/'.$match[1].'b.gifv', 130];
                } else {
                    return $m[0];
                }

                return '<a class="yt_frame" data-vid="'.$output[1].'" data-host="'.$output[0].'">'.
                    '<span>'.$this->user->lang('VIDEO').'</span>'.
                    '<img src="'.$output[2].'" alt="" width="130" height="'.$output[3].'" style="float:left;margin-right:4px"'.(isset($output[4]) ? 'onload="'.$output[4].'"' : '').' />'.
                    '</a>';
            };
            $str = preg_replace_callback('#\[video\]\s*(https?:\/\/[\S]+)\s*\[\/video\]#i', $videoCallback, $str, 10);
            // don't break older posts and preserve the [yt] and [youtube] tags.
            $str = preg_replace_callback('#\[yt\]\s*(https?:\/\/[\S]+)\s*\[\/yt\]#i', $videoCallback, $str, 10);
            $str = preg_replace_callback('#\[youtube\]\s*(https?:\/\/[\S]+)\s*\[\/youtube\]#i', $videoCallback, $str, 10);

            $str = preg_replace_callback('#\[img\](.+?)\[/img\]#i', function ($m) {
                $url = self::attr(Utils::getValidImageURL($m[1]));

                return '<a href="'.$url.'" target="_blank" class="img_frame" onclick="$(this).toggleClass(\'img_frame-extended\'); return false;">
                    <span>
                    '.$this->user->lang('IMAGES').'
                    </span>
                    <img src="'.$url.'" alt="" onload="N.imgLoad(this)" onerror="N.imgErr(this)" />
                    </a>';
            }, $str, 10);
        } else {
            $videoCallback = function ($m) {
                $v_url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
                $iframe_code = '';
                if (preg_match(static::YOUTUBE_REGEXP, $v_url, $match)) {
                    $iframe_code = '<iframe title="YouTube video" style="width:560px; height:340px; border:0px; margin: auto;" src="https://www.youtube.com/embed/'.$match[1].'?wmode=opaque" allowfullscreen></iframe>';
                } elseif (preg_match(static::VIMEO_REGEXP, $v_url, $match)) {
                    $iframe_code = '<iframe src="https://player.vimeo.com/video/'.$match[1].'?badge=0&amp;color=ffffff" width="500" height="281" style="margin: auto" frameborder="0" webkitallowfullscreen mozallowfullscreen allowfullscreen></iframe>';
                } elseif (preg_match(static::DMOTION_REGEXP, $v_url, $match)) {
                    $iframe_code = '<iframe frameborder="0" style="margin: auto" width="480" height="270" src="https://www.dailymotion.com/embed/video/'.$match[1].'" allowfullscreen></iframe>';
                } elseif (preg_match(static::FACEBOOK_REGEXP, $v_url, $match)) {
                    $iframe_code = '<iframe style="margin: auto" src="https://www.facebook.com/video/embed?video_id='.$match[1].'" frameborder="0"></iframe>';
                } elseif (preg_match(static::IMGUR_REGEXP, $v_url, $match)) {
                    $iframe_code = '<video src="https://i.imgur.com/'.$match[1].'.webm" controls></video>';
                } else {
                    return $m[0];
                }

                return '<div style="width:100%; text-align:center"><br />'.$iframe_code.'</div>';
            };

            $str = preg_replace_callback('#\[video\]\s*(https?:\/\/[\S]+)\s*\[\/video\]#i', $videoCallback, $str, 10);
            $str = preg_replace_callback('#\[yt\]\s*(https?:\/\/[\S]+)\s*\[\/yt\]#i', $videoCallback, $str, 10);
            $str = preg_replace_callback('#\[youtube\]\s*(https?:\/\/[\S]+)\s*\[\/youtube\]#i', $videoCallback, $str, 10);

            $str = preg_replace_callback('#\[img\](.+?)\[/img\]#i', fn ($m) => '<img src="'.self::attr(Utils::getValidImageURL($m[1])).'" alt="" style="max-width: 79%; max-height: 89%" onerror="N.imgErr(this)" />', $str);
        }

        foreach ($maths as $i => $math) {
            $str = str_replace(static::MATH_MARK.$i.static::MATH_MARK, $math, $str);
        }
        foreach ($codes as $i => $code) {
            $str = str_replace(static::CODE_MARK.$i.static::CODE_MARK, "[{$code['tag']}={$code['lang']}]{$code['code']}[/{$code['tag']}]", $str);
        }

        return $this->parseCode($codes, $str, $type, $pid, $id);
    }

    private function parseCode(&$codes, $str, $type = null, $pid = null, $id = null)
    {
        $i = 1;
        foreach ($codes as $code) {
            $totalcode = $code['code'];
            $lang = $code['lang'];
            $tag = $code['tag'];
            $codeurl = '';

            if ($pid && $id) {
                if (isset($type)) {
                    $codeurl = '/getcode.php?';
                    if ($type == 'g') { //gid, group, project
                        $codeurl .= 'g';
                    } elseif ($type == 'pc') { //pcid, ppstccomment
                        $codeurl .= 'pc';
                    } elseif ($type == 'gc') {
                        //gcid group comment
                        $codeurl .= 'gc';
                    }
                    //else il nulla, id, profile
                    $codeurl .= "id={$id}&amp;".(in_array($type, ['pc', 'gc']) ? '' : "pid={$pid}&amp;")."ncode={$i}";
                }
            } else {
                $pid = $id = 0;
            }

            if ($tag == 'c') { // short
                $str = str_ireplace(
                    "[c={$lang}]{$totalcode}[/c]",
                    '<span class="nerdz-code-wrapper" title="'.$lang.'"><code class="prettyprint lang-'.$lang.'" style="border:0px; word-wrap: break-word">'.
                    str_replace(
                        "\n",
                        '<br />',
                        str_replace(
                            ' ',
                            '&nbsp;',
                            str_replace("\t", '&nbsp;&nbsp;&nbsp;&nbsp;', $totalcode)
                        )
                    ).'</code></span>',
                    $str
                );
            } else { // long
                $str = str_ireplace(
                    "[code={$lang}]{$totalcode}[/code]",
                    '<div class="nerdz-code-wrapper">
                    <div class="nerdz-code-title">'.$lang.':'.(
                        empty($codeurl)
                    ? ''
                    : '<a href="'.$codeurl.'" onclick="window.open(this.href); return false" class="nerdz-code-text-version">'.
                    $this->user->lang('TEXT_VERSION').'</a>'
                    ).
                '</div><code class="prettyprint lang-'.$lang.'" style="border:0px; overflow-x:auto; word-wrap: normal; display:block">'.
                str_replace(
                    "\n",
                    '<br />',
                    str_replace(
                        ' ',
                        '&nbsp;',
                        str_replace("\t", '&nbsp;&nbsp;&nbsp;&nbsp;', $totalcode)
                    )
                ).'</code></div>',
                    $str
                );
                ++$i;
            }
        }

        return $str;
    }
}
