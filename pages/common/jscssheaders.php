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
require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';
use NERDZ\Core\Assets;
use NERDZ\Core\Browser;
use NERDZ\Core\Config;
use NERDZ\Core\Db;
use NERDZ\Core\Utils;
use NERDZ\Core\System;
use NERDZ\Core\User;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 * @var array<string, mixed> $headers
 */

// Displays the stuff contained in the <head> tag.
// Disable DNS prefetching to avoid tracking issues
?>
<meta http-equiv="x-dns-prefetch-control" content="off">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
$logged = $user->isLogged();
$tno = $user->getTemplate();
/* BEGIN MOBILE_META_TAGS */
if (User::isOnMobileHost()) {
    ?>
	<meta name="theme-color" content="#1D1B1B">
<?php
} /* END MOBILE_META_TAGS */
$static_domain = System::getResourceDomain();
/* BEGIN WINDOWS_META_TAGS */
if (new Browser($_SERVER['HTTP_USER_AGENT'] ?? '')->getArray()['platform'] == 'Windows') {
    ?>
    <meta name="application-name" content="NERDZ" /> 
    <meta name="msapplication-TileColor" content="#171A21" />
    <meta name="msapplication-TileImage" content="/static/images/winicon.png" />
<?php
} /* END WINDOWS_META_TAGS */
/* BEGIN FAVICON: the icon of the app (nerdzeu/nerdz-app) */
?>
    <link rel="icon" type="image/png" sizes="192x192" href="<?php echo $static_domain; ?>/static/images/icon-192.png" />
    <link rel="apple-touch-icon" href="<?php echo $static_domain; ?>/static/images/apple-touch-icon.png" />
<?php
if (User::isOnMobileHost()) {
    ?>
    <link rel="manifest" href="<?php echo $static_domain; ?>/static/webapp/manifest.json" />
    <?php
} else {
    ?>
    <link rel="icon" type="image/x-icon" href="<?php echo $static_domain; ?>/static/images/favicon.ico" />
<?php
} /* END FAVICON */
?>
<link rel="image_src" href="<?php echo $static_domain;?>/static/images/N.png">
<link rel="stylesheet" type="text/css" href="<?php echo Assets::url($static_domain, $_SERVER['DOCUMENT_ROOT'], '/static/css/pgwmodal.min.css');?>" />
<?php
/* BEGIN STYLESHEETS */
foreach ($headers['css'] as $var) {
    if (filter_var($var, FILTER_VALIDATE_URL, FILTER_FLAG_PATH_REQUIRED)) {
        echo '<link rel="stylesheet" type="text/css" href="',$var,'" />';
    } else {
        echo '<link rel="stylesheet" type="text/css" href="',$static_domain,'/tpl/',$tno,'/',$var,'" />';
    }
}
/* END STYLESHEETS */
/* BEGIN JQUERY */
?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.0/jquery.min.js"></script>
<script src="<?php echo Assets::url($static_domain, $_SERVER['DOCUMENT_ROOT'], '/static/js/pgwmodal.min.js');?>"></script>
<?php
/* END JQUERY */
foreach ($headers['js'] as $var) {
    if (is_array($var)) {
        continue;
    }
    if (filter_var($var, FILTER_VALIDATE_URL, FILTER_FLAG_PATH_REQUIRED)) {
        echo '<script src="',$var,'"></script>';
    } else {
        echo '<script src="',$static_domain,'/tpl/',$tno,'/',$var,'"></script>';
    }
}
?>
<?php /* api.php serves jclass.js, minified: both version it */ ?>
<script src="<?php echo Assets::url($static_domain, $_SERVER['DOCUMENT_ROOT'], '/static/js/api.php', '/static/js/jclass.js');?>"></script>
<script type="text/x-mathjax-config">
MathJax.Hub.Config({
extensions: ["tex2jax.js", "Safe.js"],
    jax: ["input/TeX", "output/HTML-CSS"],
    tex2jax: {
    inlineMath: [ ['[m]','[/m]'] ],
        displayMath: [ ['[math]','[/math]'] ],
        processEscapes: false
        },
        "HTML-CSS": { availableFonts: ["TeX"], linebreaks: { automatic: true, width: "container" } }
    });
    </script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/mathjax/2.7.5/MathJax.js?config=TeX-AMS_HTML" async></script>
<?php
$trackingCacheKey = 'tracking_js'.NERDZ\Core\Config\SITE_HOST;
if (!($tracking = Utils::apcu_get($trackingCacheKey))) {
    $tracking = Utils::apcu_set($trackingCacheKey, function () {
        $trjs = $_SERVER['DOCUMENT_ROOT'].'/data/tracking.js';
        return is_readable($trjs) ? file_get_contents($trjs) : '';
    }, 3600);
}
echo $tracking;
/* BEGIN NERDZ_STATIC_DATA */
?>
<script>
N.static = <?=json_encode($headers['js']['staticData'] ?? [], JSON_HEX_TAG)?>;
/* the uploads of images and videos: the forms the templates build in JS show their button */
N.mediaEnabled = <?=json_encode($user->isLogged() && NERDZ\Core\Media::enabled())?>;
/* what the user is online with: 'mobile' (a phone or a tablet) or 'desktop' */
N.device = <?=json_encode($user->getDevice())?>;
/* the session's CSRF token, sent with every AJAX request to this site */
(function (tok) {
    $.ajaxPrefilter(function (options, original, xhr) {
        if (!options.crossDomain) {
            xhr.setRequestHeader('X-CSRF-Token', tok);
        }
    });
})(<?=json_encode(NERDZ\Core\Security::getCsrfToken(), JSON_HEX_TAG)?>);
<?php
/* END NERDZ_STATIC_DATA */
/* BEGIN BLACKLIST_STUFF */
if ($logged) {
    $jsonIdiots = [];
    if (($blist = $user->getBlacklist())) {
        $blistcss = '<style>';
        foreach ($blist as $b_id) {
            $blistcss .= ".bluser{$b_id},";
            $jsonIdiots[] = User::getUsername($b_id);
        }
    } ?>
    N.idiots=<?=json_encode($jsonIdiots)?>,
    N.tplVars=<?=$user->getTemplateVariables()?>;
<?php
}
?>
</script>
<?php
if ($logged && isset($blistcss)) {
    echo substr($blistcss, 0, -1), '{border:1px solid #FF0000}</style>';
}
/* END BLACKLIST_STUFF */
if ($logged && (($o = Db::query(['SELECT "userscript" FROM "profiles" WHERE "counter" = ?', [$_SESSION['id']]], Db::FETCH_OBJ))) && !empty($o->userscript)) {
    echo '<script src="',html_entity_decode($o->userscript, ENT_QUOTES, 'UTF-8'),'"></script>';
}
