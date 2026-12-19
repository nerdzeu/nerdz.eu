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

require_once __DIR__.'/Autoload.class.php';

class Feed extends Messages
{
    private $baseurl;

    public function __construct()
    {
        parent::__construct();
        $this->baseurl = System::getScheme().'://'.Config\SITE_HOST.'/';
    }

    public function error($desc)
    {
        return '<?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
            <channel>
            <atom:link href="'.$this->baseurl.'error.php" rel="self" type="application/rss+xml" />
            <title>RSS Error</title>
            <description>'.$desc.'</description>
            <link></link>
            </channel>
            </rss>';
    }

    /**
     * The first $words words of a post (its HTML, as Messages formats it), as plain text escaped
     * for XML. Cutting the HTML itself split tags (the "..." became an attribute name, and the
     * minifier threw on it), and a "]]>" in a post would have closed a CDATA section.
     */
    public static function excerpt(string $html, int $words = 40): string
    {
        $text = strip_tags(preg_replace('#<br\s*/?>#i', ' ', $html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        // only the characters XML 1.0 allows
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
        $parts = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $text = implode(' ', array_slice($parts, 0, $words)).(count($parts) > $words ? '...' : '');

        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function getProfileItem($post)
    {
        $from = $post['from_n'];
        $to = $post['to_n'];

        $url = $this->baseurl.$post['to4link_n'].$post['pid_n'];

        return "<item>
            <title>{$from} =&gt; {$to} - {$post['pid_n']}</title>
            <description>".self::excerpt($post['message_n'])."</description>
            <link>{$url}</link>
            <pubDate>".date('r', intval($post['timestamp_n']))."</pubDate>
            <guid>{$url}</guid>
            </item>";
    }

    private function getProjectItem($post)
    {
        $from = $post['from_n'];
        $to = $post['to_n'];

        $url = $this->baseurl.$post['to4link_n'].$post['pid_n'];

        return "<item>
            <title>{$from} =&gt; {$to} - {$post['pid_n']}</title>
            <description>".self::excerpt($post['message_n'])."</description>
            <link>{$url}</link>
            <pubDate>".date('r', intval($post['timestamp_n']))."</pubDate>
            <guid>{$url}</guid>
            </item>";
    }

    public function getHomeProfileFeed()
    {
        if (!$this->user->isLogged()) {
            return $this->error('Please login');
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
            <channel>
            <atom:link href="'.$this->baseurl.'feed.php" rel="self" type="application/rss+xml" />
            <title>Homepage [Users] - '.Config\SITE_NAME.' RSS</title>
            <description>Homepage [Users] - '.Config\SITE_NAME.' RSS</description>
            <link>'.$this->baseurl.'home.php</link>';

        if (($m = parent::getHome(['limit' => 15]))) {
            foreach ($m as $post) {
                $xml .= $this->getProfileItem($post);
            }
        } else {
            return $this->error('Empty homepage');
        }

        return $xml.'</channel></rss>';
    }

    public function getHomeProjectFeed()
    {
        if (!$this->user->isLogged()) {
            return $this->error('Please login');
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
            <channel>
            <atom:link href="'.$this->baseurl.'feed.php" rel="self" type="application/rss+xml" />
            <title>Homepage [Projects] - '.Config\SITE_NAME.' RSS</title>
            <description>Homepage [Projects] - '.Config\SITE_NAME.' RSS</description>
            <link>'.$this->baseurl.'home.php?project=1</link>';

        if (($m = parent::getHome(['project' => true, 'limit' => 15]))) {
            foreach ($m as $post) {
                $xml .= $this->getProjectItem($post);
            }
        } else {
            return $this->error('Empty homepage');
        }

        return $xml.'</channel></rss>';
    }

    public function getProfileFeed($id)
    {
        if (!($us = User::getUsername($id))) {
            return $this->error('Invalid user ID');
        }

        $urluser = Utils::userLink($us);

        if (!$this->user->isLogged() && (!($p = Db::query(
            [
                'SELECT "private" FROM "users" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        )) || $p->private)) {
            return $this->error('Private profile OR undefined error');
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
            <channel>
            <atom:link href="'.$this->baseurl.'feed.php?id='.$id.'" rel="self" type="application/rss+xml" />
            <title>'.$us.'</title>
            <description>'.$us.' '.Config\SITE_NAME.' RSS</description>
            <link>'.$this->baseurl.$urluser.'</link>';

        if (($m = parent::getPosts(['id' => $id, 'limit' => 15]))) {
            foreach ($m as $post) {
                $xml .= $this->getProfileItem($post);
            }
        } else {
            return $this->error('Empty profile');
        }

        return $xml.'</channel></rss>';
    }

    public function getProjectFeed($id)
    {
        if (!($us = Project::getName($id))) {
            return $this->error('Invalid project ID');
        }

        $urlprj = Utils::projectLink($us);

        if (!($p = Db::query(
            [
                'SELECT "private" FROM "groups" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return $this->error('Undefined error');
        }

        if ($p->private && (!$this->user->isLogged() || (!in_array($_SESSION['id'], $this->project->getMembers($id)) && $_SESSION['id'] != $this->project->getOwner($id)))) {
            return $this->error('Closed project');
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" ?>
            <rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
            <channel>
            <atom:link href="'.$this->baseurl.'feed.php?id='.$id.'&amp;project=1" rel="self" type="application/rss+xml" />
            <title>'.$us.'</title>
            <description>'.$us.' '.Config\SITE_NAME.' RSS</description>
            <link>'.$this->baseurl.$urlprj.'</link>';

        if (($m = parent::getPosts(['id' => $id, 'project' => true, 'limit' => 15]))) {
            foreach ($m as $post) {
                $xml .= $this->getProjectItem($post);
            }
        } else {
            return $this->error('Empty project');
        }

        return $xml.'</channel></rss>';
    }
}
