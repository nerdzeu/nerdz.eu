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

use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

/**
 * The lines of a Container, up to its closing tag on a line of its own. Containers nest
 * (the quote of a comment that quotes another): a closing tag closes the innermost open
 * container of its kind, and none while a code block inside is open.
 */
final class ContainerParser extends AbstractBlockContinueParser
{
    public function __construct(private readonly Container $block)
    {
    }

    public function getBlock(): Container
    {
        return $this->block;
    }

    public function isContainer(): bool
    {
        return true;
    }

    public function canContain(AbstractBlock $childBlock): bool
    {
        return true;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): BlockContinue
    {
        if ($cursor->isIndented() || !preg_match('#^[ \t]*\[/'.$this->block->tag.'\][ \t]*$#i', $cursor->getRemainder())) {
            return BlockContinue::at($cursor);
        }
        for ($block = $activeBlockParser->getBlock(); $block !== null && $block !== $this->block; $block = $block->parent()) {
            if ($block instanceof FencedCode || ($block instanceof Container && $block->tag === $this->block->tag)) {
                return BlockContinue::at($cursor);
            }
        }

        return BlockContinue::finished();
    }
}
