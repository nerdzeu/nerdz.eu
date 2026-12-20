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

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

/**
 * Once the document is parsed: the allowed HTML tags become a Wrap around what they
 * enclose, if the opening and the closing tag have the same parent (a tag left without
 * its pair is text, so the HTML stays balanced); a hashtag or a mention inside a link is
 * text, not a link inside a link.
 */
final class Processor
{
    public function __invoke(DocumentParsedEvent $event): void
    {
        $parents = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if (!$node instanceof Html) {
                continue;
            }
            if ($node->kind === 'open' || $node->kind === 'close') {
                $parents[spl_object_id($node->parent())] = $node->parent();
            } elseif (in_array($node->kind, ['hashtag', 'user', 'project'], true) && self::inLink($node)) {
                $node->replaceWith(new Text($node->kind === 'hashtag' ? $node->text : $node->html));
            }
        }
        foreach ($parents as $parent) {
            self::pair($parent);
        }
    }

    private static function inLink(Node $node): bool
    {
        for ($parent = $node->parent(); $parent !== null; $parent = $parent->parent()) {
            if ($parent instanceof Link) {
                return true;
            }
        }

        return false;
    }

    private static function pair(Node $parent): void
    {
        /** @var list<Html> $open */
        $open = [];
        foreach ($parent->children() as $child) {
            if (!$child instanceof Html) {
                continue;
            }
            if ($child->kind === 'open') {
                $open[] = $child;
                continue;
            }
            if ($child->kind !== 'close') {
                continue;
            }
            $at = null;
            foreach ($open as $i => $tag) {
                if ($tag->text === $child->text) {
                    $at = $i;
                }
            }
            if ($at === null) {
                $child->replaceWith(new Text($child->html));
                continue;
            }
            // the tags opened after it and not closed: text
            foreach (array_splice($open, $at + 1) as $unclosed) {
                $unclosed->replaceWith(new Text($unclosed->html));
            }
            $opening = array_pop($open);
            $wrap = new Wrap($opening->text);
            for ($node = $opening->next(); $node !== null && $node !== $child; $node = $next) {
                $next = $node->next();
                $wrap->appendChild($node);
            }
            $opening->replaceWith($wrap);
            $child->detach();
        }
        foreach ($open as $unclosed) {
            $unclosed->replaceWith(new Text($unclosed->html));
        }
    }
}
