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

use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\UrlEncoder;
use NERDZ\Core\Config;
use NERDZ\Core\Markdown;
use NERDZ\Core\System;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

/**
 * The HTML of the nodes that are nerdz's own, and of links, images and code: the same
 * markup the BBCode had, so the themes' CSS and JavaScript keep working.
 */
final class Renderer implements NodeRendererInterface
{
    /**
     * Where getcode.php finds the code blocks of the message being rendered, set by
     * Markdown::render: ['type' => 'u'|'g'|'pc'|'gc', 'pid' => …, 'id' => …], or null.
     *
     * @var array{type: string, pid: int|string, id: int|string}|null
     */
    public static ?array $code = null;
    public static int $ncode = 0;

    private static ?User $user = null;

    public function __construct(private readonly bool $truncate)
    {
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        return match (true) {
            $node instanceof Html => $node->html,
            // <big> is obsolete HTML: the same, valid
            $node instanceof Wrap && $node->tag === 'big' => '<span style="font-size: larger">'.$childRenderer->renderNodes($node->children()).'</span>',
            $node instanceof Wrap => '<'.$node->tag.'>'.$childRenderer->renderNodes($node->children()).'</'.$node->tag.'>',
            // a quote looks like one, in every template: the class of the old [quote]
            $node instanceof BlockQuote => "<blockquote class=\"quote\">\n".$childRenderer->renderNodes($node->children())."\n</blockquote>",
            $node instanceof Container => $this->container($node, $childRenderer),
            $node instanceof Embed => Embeds::html($node->url, $this->truncate, self::lang('VIDEO'), self::lang('LOADING')) ?? '',
            $node instanceof Link => $this->link($node, $childRenderer),
            $node instanceof Image => $this->image($node),
            $node instanceof FencedCode, $node instanceof IndentedCode => $this->codeBlock($node),
            $node instanceof Code => '<span class="nerdz-code-wrapper"><code class="prettyprint" style="border:0px; word-wrap: break-word">'.self::code($node->getLiteral()).'</code></span>',
            default => throw new \InvalidArgumentException('Unexpected node '.$node::class),
        };
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private static function lang(string $key): string
    {
        return (self::$user ??= new User())->lang($key);
    }

    /** Code as the BBCode showed it: spaces and tabs kept, a line break for each newline. */
    private static function code(string $code): string
    {
        return str_replace("\n", '<br />', str_replace([' ', "\t"], ['&nbsp;', '&nbsp;&nbsp;&nbsp;&nbsp;'], self::e($code)));
    }

    private function container(Container $node, ChildNodeRendererInterface $childRenderer): string
    {
        $body = $childRenderer->renderNodes($node->children());
        if ($node->tag === 'commentquote') {
            return '<div class="qu_main"><div class="qu_user">'.Markdown::inline((string) $node->argument).'</div>'.$body.'</div>';
        }

        return '<div class="spoiler" onclick="var c = $(this).children(\'div\'); c.toggle(\'fast\'); c.on(\'click\',function(e) {e.stopPropagation();});">'.
            '<span style="font-weight: bold; cursor:pointer">'.($node->argument === null ? 'SPOILER' : Markdown::inline($node->argument)).':</span>'.
            '<div style="display:none"><hr /></div>'.
            '<div style="display:none; margin-left:3%;overflow:hidden">'.$body.'</div>'.
            '</div>';
    }

    /**
     * Links to http(s), mailto and the site's own paths. A link to another site goes
     * through out.php, as the BBCode's did. Any other scheme (javascript:, data:…) is no
     * link: its text only.
     */
    private function link(Link $node, ChildNodeRendererInterface $childRenderer): string
    {
        $written = trim($node->getUrl());
        $text = $childRenderer->renderNodes($node->children());
        // a link without text shows where it goes, and nothing written ever disappears:
        // [](www.nerdz.eu) is www.nerdz.eu, linked
        if (trim($text) === '') {
            $text = self::e($written);
        }
        if (self::isMailOrPath($written)) {
            return '<a href="'.self::e($written).'">'.$text.'</a>';
        }
        if (($url = self::siteUrl($written)) === null) {
            return $text;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (!Utils::isHostIn($host, System::getSafeCookieDomainName())) {
            $url = '/out.php?url='.urlencode($url).'&hmac='.Utils::getHMAC($url, Config\CAMO_KEY);
        }
        $title = $node->getTitle();

        return '<a href="'.self::e($url).'"'.($title !== null && $title !== '' ? ' title="'.self::e($title).'"' : '').' target="_blank" rel="nofollow noopener">'.$text.'</a>';
    }

    private static function isMailOrPath(string $url): bool
    {
        return preg_match('#^(?:mailto:[^\s<>"]+$|/(?![/\\\\]))#i', $url) === 1;
    }

    /** The address of a link to a site as browsers ask for it, or null if it is not one (http or https). */
    private static function siteUrl(string $written): ?string
    {
        // www.… is a site, as GFM links it in the text
        $url = preg_match('#^www\.[^\s/]+\.[^\s]+$#i', $written) ? 'https://'.$written : $written;
        // with letters outside ASCII (…/wiki/Perché, città.it), encoded as browsers do
        $url = Utils::asciiHost(UrlEncoder::unescapeAndEncode($url));

        return Utils::isValidURL($url) && is_string(parse_url($url, PHP_URL_HOST)) ? $url : null;
    }

    /** Whether $node is inside a link that link() writes as one: not [](javascript:…), its text only. */
    private static function inLink(Node $node): bool
    {
        for ($parent = $node->parent(); $parent !== null; $parent = $parent->parent()) {
            if ($parent instanceof Link) {
                $url = trim($parent->getUrl());

                return self::isMailOrPath($url) || self::siteUrl($url) !== null;
            }
        }

        return false;
    }

    private function image(Image $node): string
    {
        $alt = '';
        foreach ($node->iterator() as $child) {
            if ($child instanceof StringContainerInterface) {
                $alt .= $child->getLiteral();
            }
        }
        $src = self::e(Utils::getValidImageURL(Utils::asciiHost($node->getUrl())));
        // in a link the image is not a link too: browsers close the first one, and leave it empty
        if (!$this->truncate || self::inLink($node)) {
            return '<img src="'.$src.'" alt="'.self::e($alt).'" style="max-width: 79%; max-height: 89%" onerror="N.imgErr(this)" />';
        }

        return '<a href="'.$src.'" target="_blank" class="img_frame" onclick="$(this).toggleClass(\'img_frame-extended\'); return false;">'.
            '<span>'.self::e(self::lang('IMAGES')).'</span>'.
            '<img src="'.$src.'" alt="'.self::e($alt).'" onload="N.imgLoad(this)" onerror="N.imgErr(this)" />'.
            '</a>';
    }

    private function codeBlock(FencedCode|IndentedCode $node): string
    {
        $lang = $node instanceof FencedCode ? trim($node->getInfo()) : '';
        $codeurl = '';
        ++self::$ncode;
        if (self::$code !== null) {
            $type = self::$code['type'];
            $codeurl = '/getcode.php?'.($type === 'u' ? '' : $type).'id='.self::$code['id'].'&amp;'.
                (in_array($type, ['pc', 'gc'], true) ? '' : 'pid='.self::$code['pid'].'&amp;').'ncode='.self::$ncode;
        }

        return '<div class="nerdz-code-wrapper"><div class="nerdz-code-title">'.self::e($lang === '' ? 'code' : $lang).':'.
            ($codeurl === '' ? '' : '<a href="'.$codeurl.'" onclick="window.open(this.href); return false" class="nerdz-code-text-version">'.self::e(self::lang('TEXT_VERSION')).'</a>').
            '</div><code class="prettyprint lang-'.self::e(preg_replace('#\s.*$#s', '', $lang)).'" style="border:0px; overflow-x:auto; word-wrap: normal; display:block">'.
            self::code(rtrim($node->getLiteral(), "\n")).'</code></div>';
    }
}
