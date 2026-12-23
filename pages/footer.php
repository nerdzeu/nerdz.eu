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
use NERDZ\Core\System;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

$vals = NERDZ\Core\Changelog::templateValues(); // version_n, commit_n: what production runs
$vals['logged_b'] = $user->isLogged();

if (!$vals['logged_b']) {
    System::upsertGuest();
}

$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/footer');

?>
<script>
(function() {
    var gi = document.createElement('script'); gi.type = 'application/javascript'; gi.async = true;
    gi.src = '<?php echo NERDZ\Core\Assets::url(System::getResourceDomain(), $_SERVER['DOCUMENT_ROOT'], '/static/js/gistBlogger.min.js');?>';
    var s = document.getElementsByTagName('script')[0]; s.parentNode.insertBefore(gi,s);
})();
</script>
<?php
if (!isset($_COOKIE['cookie_notice_seen'])) {
    ?>
<div id="cookieChoiceInfo" style="position: fixed; width: 100%; border-top-width: 1px; border-top-style: solid; border-top-color: rgb(204, 204, 204); color: rgb(119, 119, 119); font-size: 12px; margin: 0px; left: 0px; bottom: 0px; padding: 10px 0px; z-index: 1000; text-align: center; background-color: rgb(230, 230, 230);">
    <span><?php echo $user->lang('COOKIE_LAW_NOTICE') ?></span>
    <a href="/terms.php#cookiePolicy" target="_blank" style="color: rgb(119, 119, 119); text-decoration: underline; margin-left: 20px;"><?php echo $user->lang('COOKIE_POLICY') ?></a>
    <a id="cookieChoiceDismiss" href="#" style="color: rgb(255, 255, 255); padding: 3px; margin-left: 20px; background-color: rgb(255, 102, 0);">OK</a>
</div>
    <script>
    $("#cookieChoiceDismiss").on('click',function(e) {
        e.preventDefault();
        $("#cookieChoiceInfo").remove();
        document.cookie = "cookie_notice_seen=1; max-age=31536000; path=/; domain=<?php echo System::getSafeCookieDomainName() ?>";
    });
    </script>
<?php
} ?>
