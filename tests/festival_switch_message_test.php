<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * Festival (menu=festival), training-guide recapture:
 *  - the on/off switch only reacted on its left corner: the theme rule
 *    ".neo-module-content input[type=checkbox]" (16x16 px) beat the module rule that stretches the
 *    transparent checkbox over the whole 70x26 switch. The module rule must be more specific;
 *  - the AJAX result was drawn as an unstyled red title: the answer now carries mb_type
 *    ("success" or "error"), plain titles without <br/>, and the JavaScript builds the theme alert
 *    (tl-alert tl-alert--success / tl-alert--danger) with text nodes.
 * changeStatusFestival() runs against stubs of paloSantoFestival and PaloSantoJSON.
 * Usage: php tests/festival_switch_message_test.php   (exit status 1 on any FAIL)
 */
error_reporting(E_ALL & ~E_WARNING);
$root = dirname(__DIR__);
$fails = 0;
function check($ok, $msg) { global $fails; echo ($ok ? 'PASS: ' : 'FAIL: ').$msg."\n"; if (!$ok) $fails++; }

/* --- stubs ---------------------------------------------------------------- */
function _tr($s) { return $s; }
$PARAMS = array();
function getParameter($k) { global $PARAMS; return isset($PARAMS[$k]) ? $PARAMS[$k] : NULL; }
class paloSantoFestival {
    static $installed = TRUE, $active = FALSE, $activate = 0, $deactivate = TRUE;
    function isFestivalInstalled() { return self::$installed; }
    function isFestivalActivated() { return self::$active; }
    function activateFestival() { return self::$activate; }
    function deactivateFestival() { return self::$deactivate; }
    function getError() { return 'helper failed'; }
}
class PaloSantoJSON {
    static $last;
    function set_message($m) { self::$last = $m; }
    function createJSON() { return 'JSON'; }
}
require "$root/modules/festival/index.php";

function run_change($status) {
    global $PARAMS;
    $PARAMS = array('status' => $status);
    PaloSantoJSON::$last = NULL;
    changeStatusFestival();
    return PaloSantoJSON::$last;
}

/* --- AJAX answer ---------------------------------------------------------- */
paloSantoFestival::$activate = 0;
$m = run_change('activate');
check(($m['mb_type'] ?? '') === 'success' && ($m['mb_title'] ?? '') === 'Message:'
    && ($m['mb_message'] ?? '') === 'Festival has been successfully activated',
    'activate OK: success type, plain title, activated message');
paloSantoFestival::$activate = -1;
$m = run_change('activate');
check(($m['mb_type'] ?? '') === 'error' && ($m['mb_title'] ?? '') === 'ERROR:' && ($m['mb_message'] ?? '') === 'helper failed',
    'activate failing: error type, plain title, helper error');
paloSantoFestival::$active = TRUE; paloSantoFestival::$deactivate = TRUE;
$m = run_change('deactivate');
check(($m['mb_type'] ?? '') === 'success' && ($m['mb_title'] ?? '') === 'Message:'
    && ($m['mb_message'] ?? '') === 'Festival has been successfully deactivated',
    'deactivate OK: success type, plain title, deactivated message');
paloSantoFestival::$deactivate = FALSE;
$m = run_change('deactivate');
check(($m['mb_type'] ?? '') === 'error' && ($m['mb_message'] ?? '') === 'Festival could not be deactivated',
    'deactivate failing: error type');
paloSantoFestival::$active = FALSE;
$m = run_change('deactivate');
check(($m['mb_type'] ?? '') === 'error' && ($m['mb_message'] ?? '') === 'Festival is already deactivated',
    'previous behavior: deactivating an inactive Festival is still an error');
paloSantoFestival::$installed = FALSE;
$m = run_change('activate');
check(($m['mb_type'] ?? '') === 'error' && ($m['mb_title'] ?? '') === 'ERROR:'
    && strpos($m['mb_message'] ?? '', 'Festival is not installed') === 0,
    'previous behavior: not installed is an error asking for the package');
check(($m['button_title'] ?? '') === 'Dismiss', 'previous behavior: the dismiss label is still sent');

/* --- JavaScript: theme alert, text nodes ---------------------------------- */
$js = (string)file_get_contents("$root/modules/festival/themes/default/js/javascript.js");
check(strpos($js, 'tl-alert--success') !== FALSE && strpos($js, 'tl-alert--danger') !== FALSE,
    'javascript.js: draws the theme alert, success or danger');
check(strpos($js, "arrData['mb_type'] === 'error'") !== FALSE, 'javascript.js: the variant comes from mb_type');
check(strpos($js, ".text(arrData['mb_message'])") !== FALSE && strpos($js, ".text(arrData['mb_title'])") !== FALSE,
    'javascript.js: title and message are inserted as text');
$tlaniaBranch = (string)strstr((string)strstr($js, 'getElementById("neo-contentbox-maincolumn")'), 'getElementById("elx-blackmin-content")', TRUE);
check($tlaniaBranch !== '' && strpos($tlaniaBranch, "color:red") === FALSE, 'javascript.js: no inline red title in the Tlania theme branch');

/* --- CSS: the checkbox covers the whole switch ---------------------------- */
$css = (string)file_get_contents("$root/modules/festival/themes/default/css/onoff_switch.css");
check(preg_match('/\.onoff-switch > input\.onoff-switch-input\[type="checkbox"\]\s*\{[^}]*width: 100%;[^}]*height: 100%;/s', $css) === 1,
    'onoff_switch.css: the checkbox rule (0,3,1) beats the theme 16x16 rule (0,2,1) and fills the switch');

echo $fails ? "\n$fails check(s) failed\n" : "\nall checks passed\n";
exit($fails ? 1 : 0);
