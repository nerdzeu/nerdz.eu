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

namespace NERDZ\Core;

/**
 * The pages of a list: which one $_GET['page'] is, and the links to the others. A page that is not
 * there is the nearest one.
 */
final readonly class Pager
{
    public int $page;
    public int $pages;

    public function __construct(private int $total, private int $perPage = 20)
    {
        $this->pages = max(1, (int) ceil($total / $perPage));
        $page = $_GET['page'] ?? 1;
        $this->page = is_string($page) && preg_match('/^\d+$/D', $page) ? min(max(1, (int) $page), $this->pages) : 1;
    }

    /** The end of the query of the rows of the page. */
    public function sql(): string
    {
        return ' LIMIT '.$this->perPage.' OFFSET '.($this->page - 1) * $this->perPage;
    }

    /**
     * The variables of the templates.
     *
     * @param array<string, string> $params the other parameters of the page, kept by the links ('' is left out)
     *
     * @return array{total_n: int, page_n: int, pages_n: int, prev_url_n: string, next_url_n: string}
     */
    public function vals(array $params = []): array
    {
        return [
            'total_n' => $this->total,
            'page_n' => $this->page,
            'pages_n' => $this->pages,
            'prev_url_n' => $this->page > 1 ? self::url($params, $this->page - 1) : '',
            'next_url_n' => $this->page < $this->pages ? self::url($params, $this->page + 1) : '',
        ];
    }

    /**
     * The address of a page of the list, escaped for an attribute.
     *
     * @param array<string, string> $params
     */
    public static function url(array $params, int $page = 1): string
    {
        $params = array_filter($params, static fn (string $value): bool => $value !== '');
        if ($page > 1) {
            $params['page'] = (string) $page;
        }

        return '?'.htmlspecialchars(http_build_query($params), ENT_QUOTES, 'UTF-8');
    }
}
