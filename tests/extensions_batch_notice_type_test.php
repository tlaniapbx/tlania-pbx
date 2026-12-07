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
 * Lote de extensiones (menu=extensions_batch), training-guide recapture: the success notice after a
 * CSV upload (and after "delete all") was drawn red with an error icon, because the module assigned
 * no message type and the theme shows an untyped message box as an error. Success paths must now
 * assign mb_type = "success"; error paths keep no type (red, unchanged).
 * upload_csv() and delete_extensions() run against a stub of build_extensionsBatch().
 * Usage: php tests/extensions_batch_notice_type_test.php   (exit status 1 on any FAIL)
 */
error_reporting(E_ALL & ~E_WARNING);
$root = dirname(__DIR__);
$fails = 0;
function check($ok, $msg) { global $fails; echo ($ok ? 'PASS: ' : 'FAIL: ').$msg."\n"; if (!$ok) $fails++; }

function _tr($s) { return $s; }
class FakeSmarty { public $vars = array(); function assign($k, $v) { $this->vars[$k] = $v; } }
class FakeBatch {
    public $ok = true; public $errMsg = 'boom';
    function loadExtensionsCSV($f) { return $this->ok; }
    function applyExtensions() { return $this->ok; }
    function deleteExtensions() { return $this->ok; }
    function getNumBatch() { return 2; }
    function getNumSipTranslated() { return 0; }
}
$FAKE = new FakeBatch();
function build_extensionsBatch($smarty) { global $FAKE; return $FAKE; }
function is_uploaded_file_stub() { return true; }

$src = file_get_contents("$root/modules/extensions_batch/index.php");
$src = str_replace('function build_extensionsBatch(', 'function build_extensionsBatch_real(', $src);
$src = str_replace('is_uploaded_file(', 'is_uploaded_file_stub(', $src);
eval('?>'.$src);

$_FILES['csvfile'] = array('name' => 'lote.csv', 'tmp_name' => '/nonexistent');

$s = new FakeSmarty(); $FAKE->ok = true; upload_csv($s, 'extensions_batch');
check(($s->vars['mb_type'] ?? null) === 'success', 'CSV upload success assigns mb_type=success');
check(strpos($s->vars['mb_message'] ?? '', 'Total extension updated') !== false, 'CSV upload success keeps its message');

$s = new FakeSmarty(); $FAKE->ok = false; upload_csv($s, 'extensions_batch');
check(!isset($s->vars['mb_type']) && ($s->vars['mb_title'] ?? '') === 'Error', 'CSV upload failure stays an untyped error');

$s = new FakeSmarty(); $FAKE->ok = true; delete_extensions($s, 'extensions_batch');
check(($s->vars['mb_type'] ?? null) === 'success', 'delete all success assigns mb_type=success');

$s = new FakeSmarty(); $FAKE->ok = false; delete_extensions($s, 'extensions_batch');
check(!isset($s->vars['mb_type']) && ($s->vars['mb_title'] ?? '') === 'Error', 'delete all failure stays an untyped error');

$_FILES['csvfile'] = array('name' => 'lote.txt', 'tmp_name' => '/nonexistent');
$s = new FakeSmarty(); upload_csv($s, 'extensions_batch');
check(!isset($s->vars['mb_type']), 'invalid extension stays an untyped error');

exit($fails ? 1 : 0);
