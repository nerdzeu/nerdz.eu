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

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;

/** What nerdz adds to CommonMark. $blocks: false for the inline-only header of a quote. */
final readonly class Extension implements ExtensionInterface
{
    public function __construct(private bool $truncate, private bool $blocks)
    {
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $renderer = new Renderer($this->truncate);
        $environment
            ->addInlineParser(new Bbcode(), 100)
            ->addInlineParser(new Tags(), 45)
            ->addInlineParser(new Hashtags(), 0)
            ->addInlineParser(new Reaction(), 0)
            ->addEventListener(DocumentParsedEvent::class, new Processor(), -100);
        foreach ([Html::class, Wrap::class, Link::class, Image::class, Code::class, BlockQuote::class] as $class) {
            $environment->addRenderer($class, $renderer, 100);
        }
        if ($this->blocks) {
            $environment->addBlockStartParser(new Blocks(), 300);
            foreach ([Container::class, Embed::class, FencedCode::class, IndentedCode::class] as $class) {
                $environment->addRenderer($class, $renderer, 100);
            }
        }
    }
}
