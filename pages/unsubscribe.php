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
use NERDZ\Core\Mailing;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

// The unsubscribe link of a mailing (Mailing::unsubscribeUrl). Opening it only asks to confirm:
// unsubscribing is a POST (unsubscribe.json.php), so that the mail scanners that open the
// links of an email unsubscribe nobody.
$delivery = Mailing::findDelivery($_GET['id'] ?? null, $_GET['tok'] ?? null);

if ($delivery === null) {
    $vals = [
        'unsubscribedescr_n' => $user->lang('UNSUBSCRIBE_LINK_INVALID'),
        'unsubscribeid_n' => 0,
        'unsubscribetoken_n' => '',
    ];
} elseif (Mailing::optedOut((int) $delivery->user)) {
    $vals = [
        'unsubscribedescr_n' => $user->lang('UNSUBSCRIBE_DONE'),
        'unsubscribeid_n' => 0,
        'unsubscribetoken_n' => '',
    ];
} else {
    // the username is stored escaped for HTML; lang() escapes the rest
    $vals = [
        'unsubscribedescr_n' => strtr($user->lang('UNSUBSCRIBE_DESCR'), ['{username}' => $delivery->username]),
        'unsubscribeid_n' => (int) $delivery->id,
        'unsubscribetoken_n' => htmlspecialchars($_GET['tok'], ENT_QUOTES, 'UTF-8'),
    ];
}

$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/unsubscribe');
