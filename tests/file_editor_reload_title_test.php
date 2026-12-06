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
 * Asterisk file editor (menu=file_editor), training-guide recapture: after «Recargar Asterisk» the
 * notice title said «Message» in English because the title was a literal string, not _tr("Message").
 * Every mb_title of the page goes through _tr(), and the framework catalog translates the keys
 * (lang_es_coverage_test.php checks the catalogs).
 * Usage: php tests/file_editor_reload_title_test.php   (exit status 1 on any FAIL)
 */
$root = dirname(__DIR__);
$fails = 0;
function check($ok, $msg) { global $fails; echo ($ok ? 'PASS: ' : 'FAIL: ').$msg."\n"; if (!$ok) $fails++; }

$php = (string)file_get_contents("$root/modules/file_editor/index.php");
preg_match_all('/assign\(\s*"mb_title"\s*,\s*([^;]*)\);/', $php, $m);
check(count($m[1]) >= 3, 'index.php: the page still sets its notice titles ('.count($m[1]).')');
$literal = array_values(array_filter($m[1], function ($a) { return strpos(trim($a), '_tr(') !== 0; }));
check(empty($literal), 'index.php: every mb_title is translated with _tr()'.($literal ? ' -- literal: '.implode(', ', $literal) : ''));
check(strpos($php, '$smarty->assign("mb_title", _tr("Message"));') !== FALSE
    && strpos($php, '$smarty->assign("mb_message", _tr("Asterisk has been reloaded"));') !== FALSE,
    'index.php: the reload notice has a translated title and the reloaded message');
check(strpos($php, '$smarty->assign("mb_message", _tr("Error when connecting to Asterisk Manager"));') !== FALSE,
    'previous behavior: the AMI failure message is unchanged');

foreach (array("$root/../tlania-framework/framework/html/lang/es.lang", '/var/www/html/lang/es.lang') as $c) {
    if (!is_file($c)) continue;
    $arrLang = NULL; include $c;
    check(($arrLang['Message'] ?? '') === 'Mensaje' && ($arrLang['ERROR'] ?? '') !== '', "framework catalog translates Message and ERROR ($c)");
    break;
}

echo $fails ? "\n$fails check(s) failed\n" : "\nall checks passed\n";
exit($fails ? 1 : 0);
