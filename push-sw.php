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

// The service worker of the push notifications (static/js/push-sw.js), served from the root so
// that its scope is the whole site, and never cached: a .js file in the root would be cached
// for ever by nginx (expires max) and by Cloudflare, and a stale service worker is hard to replace.
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, max-age=0');
readfile(__DIR__.'/static/js/push-sw.js');
