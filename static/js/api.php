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
// ob_gzhandler should always be on the top, otherwise
// compression errors may happen

require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';
use NERDZ\Core\Minification;

$filename = $_SERVER['DOCUMENT_ROOT'].'/static/js/jclass.js';
$tmpDir = $_SERVER['DOCUMENT_ROOT'].'/tmp';
$tmpFile = $tmpDir.'/japi.js';
$tmpFileTime = $tmpDir.'/japi.js.time';

$updateTime = filemtime($filename);

// regenerate when the cached copy is missing or older than jclass.js
if (!file_exists($tmpFile) || !file_exists($tmpFileTime) ||
    intval(file_get_contents($tmpFileTime)) < $updateTime) {
    $content = Minification::minifyJs($filename);
    // tmp/ is otherwise created by the template engine: this can be the first request
    if (!is_dir($tmpDir)) {
        @mkdir($tmpDir, 0755, true);
    }
    // write and rename: concurrent requests never read a partial file.
    // If the cache cannot be written, the fresh copy is still served.
    $tmp = $tmpFile.'.'.getmypid().'.tmp';
    if (@file_put_contents($tmp, $content) !== false && @rename($tmp, $tmpFile)) {
        file_put_contents($tmpFileTime, $updateTime);
    } else {
        @unlink($tmp);
    }
} else {
    $content = file_get_contents($tmpFile);
}

header('Content-type: application/javascript');
header('Vary: Accept-Encoding');
header('Etag: '.md5_file($filename));

die($content);
