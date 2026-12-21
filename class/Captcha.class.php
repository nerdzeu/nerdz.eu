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

require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';

/**
 * Simple captcha implementation. It handles the generation and the display as
 * image.
 */
final class Captcha
{
    private function generate()
    {
        $_SESSION['captcha'] = self::randomString(Config\CAPTCHA_LEVEL);
    }

    public function show()
    {
        header('Content-Type: image/png');
        $this->generate();
        $red = random_int(200, 255);
        $green = random_int(200, 250);
        $blue = random_int(200, 200);

        $image = imagecreate(90, 30);
        $background_color = imagecolorallocate($image, 0, 0, 0);
        $textcolor = imagecolorallocate($image, $red, $green, $blue);
        imagestring($image, 5, 18, 8, $_SESSION['captcha'], $textcolor);
        for ($i = 0;$i < 20;++$i) {
            $x1 = random_int(1, 80);
            $y1 = random_int(1, 25);
            $x2 = $x1 + 4;
            $y2 = $y1 + 4;
            $color = imagecolorallocate($image, $green, $blue, $red);
            imageline($image, $x1, $y1, $x2, $y2, $color);
        }
        imagepng($image);
    }

    /**
     * Whether $var is the text of the captcha shown. A captcha is good for one answer, right or
     * wrong: solved once, it doesn't let a script send the form again and again (the emails
     * of the registration and of the password reset). The forms show a new one after an error.
     */
    public function check($var)
    {
        $captcha = $_SESSION['captcha'] ?? null;
        unset($_SESSION['captcha']);

        return is_string($captcha) && $captcha !== '' && is_string($var) && hash_equals($captcha, $var);
    }

    public static function randomString($len)
    {
        $casual = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz1234567890';
        $i = 0;
        $ret = '';
        while ($i++ < $len) {
            $ret .= $casual[random_int(0, strlen($casual) - 1)];
        }

        return trim($ret);
    }
}
