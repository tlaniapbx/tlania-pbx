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
 * Festival en Debian 13: el paquete festival de Debian entrega /usr/bin/festival
 * pero ningún festival_server, ninguna unidad ni ningún script de inicio, y /usr/share/festival/festival.scm y
 * /etc/festival.scm le pertenecen. Tlania ejecuta el servidor por sí misma:
 *  - festival.service (tlania-pbx) ejecuta "festival --server /etc/tlania/festival/tlania.scm";
 *  - el helper privilegiado "festival" revisa /usr/bin/festival, agrega la definición de tts_textasterisk
 *    solo al /etc/tlania/festival/tlania.scm de Tlania y maneja festival.service;
 *    su línea de comandos, las palabras de stdout y los códigos de salida son los que tenía;
 *  - el módulo Festival dice "instalado" para el mismo binario y "en ejecución" cuando la unidad está
 *    activa.
 * El helper se ejecuta como una copia cuyas rutas absolutas se reemplazan por rutas temporales (patrón
 * Sandbox); systemctl es un stub que registra su argv. Sin root, sin red.
 * Uso: php tests/festival_helper_test.php   (salida 1 ante cualquier fallo; se imprime la ruta temporal)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}
function run(array $argv)
{
    $p = proc_open($argv, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'),
        2 => array('pipe', 'w')), $pipes);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return array(proc_close($p), $out, $err);
}

$repo = dirname(__DIR__);
$HELPER = "$repo/setup/usr/share/tlania/privileged/festival";
$UNIT = "$repo/setup/etc/systemd/system/festival.service";
$INIT = "$repo/setup/etc/tlania/festival/tlania.scm";
$S = trim((string)shell_exec('mktemp -d'));
if ($S === '' || !is_dir($S)) { echo "FAIL: mktemp -d\n"; exit(1); }
echo "scratch: $S\n";

$src = file_get_contents($HELPER);
$bin = "$S/bin/festival";
$init = "$S/etc/tlania/festival/tlania.scm";
$log = "$S/systemctl.log";
$aconf = "$S/etc/asterisk/festival.conf";
$alog = "$S/asterisk.log";
mkdir("$S/bin", 0755, TRUE);
mkdir(dirname($aconf), 0770, TRUE);
file_put_contents("$S/asterisk", "#!/bin/sh\necho \"\$*\" >> '$alog'\nexit 0\n");
chmod("$S/asterisk", 0755);
// runuser stub: records "-u USER --" and runs the rest (the test is not root, so the user is not switched)
$rlog = "$S/runuser.log";
file_put_contents("$S/runuser", "#!/bin/sh\necho \"\$1 \$2\" >> '$rlog'\nshift 3\nexec \"\$@\"\n");
chmod("$S/runuser", 0755);
mkdir(dirname($init), 0755, TRUE);
file_put_contents("$S/systemctl", "#!/bin/sh\necho \"\$*\" >> '$log'\nexit \$(cat '$S/systemctl.rc' 2>/dev/null || echo 0)\n");
chmod("$S/systemctl", 0755);
$copy = strtr($src, array(
    "'/usr/bin/festival'" => "'$bin'",
    "'/etc/tlania/festival/tlania.scm'" => "'$init'",
    "'/usr/bin/systemctl'" => "'$S/systemctl'",
    "'/etc/asterisk/festival.conf'" => "'$aconf'",
    "'/usr/sbin/asterisk'" => "'$S/asterisk'",
    "'/usr/sbin/runuser'" => "'$S/runuser'",
));
file_put_contents("$S/festival", $copy);
$helper = function ($arg = NULL) use ($S) {
    return run(array_merge(array(PHP_BINARY, "$S/festival"), is_null($arg) ? array() : (array)$arg));
};
$calls = function () use ($log) { $c = @file_get_contents($log); @unlink($log); return (string)$c; };

/* --- los archivos que entrega Tlania ------------------------------------------------------ */
check('helper: no festival_server, no file of the festival package',
    strpos($src, 'festival_server') === FALSE && strpos($src, '/usr/share/festival') === FALSE
    && strpos($src, "'/etc/festival.scm'") === FALSE);
check('helper: checks /usr/bin/festival and edits /etc/tlania/festival/tlania.scm',
    strpos($src, "const FESTIVAL_BIN = '/usr/bin/festival';") !== FALSE
    && strpos($src, "const FESTIVAL_INIT = '/etc/tlania/festival/tlania.scm';") !== FALSE);
check('substituted copy of the helper (paths replaced)', $copy !== $src
    && strpos($copy, "'$bin'") !== FALSE && strpos($copy, "'$init'") !== FALSE && strpos($copy, "'$S/systemctl'") !== FALSE);
$unit = (string)@file_get_contents($UNIT);
check('unit: runs festival --server with the Tlania init file',
    preg_match('#^ExecStart=/usr/bin/festival --server /etc/tlania/festival/tlania\.scm$#m', $unit) === 1);
check('unit: starts only when /usr/bin/festival exists, no festival_server',
    preg_match('#^ConditionPathExists=/usr/bin/festival$#m', $unit) === 1 && strpos($unit, 'festival_server') === FALSE);
check('unit: runs as asterisk, loopback clients only',
    preg_match('/^User=asterisk$/m', $unit) === 1 && preg_match('/^Group=asterisk$/m', $unit) === 1
    && preg_match('/^IPAddressAllow=localhost$/m', $unit) === 1 && preg_match('/^IPAddressDeny=any$/m', $unit) === 1);
$shipped = (string)@file_get_contents($INIT);
$def = preg_match('/<<<TEMP\n(.*?)\nTEMP;/s', $src, $m) ? $m[1] : NULL;
check('init file: shipped with the exact tts_textasterisk definition (a stock install is not modified)',
    !is_null($def) && strpos($shipped, $def) !== FALSE, (string)$def);
check('init file: server access list limited to loopback names, port 1314',
    strpos($shipped, "(set! server_access_list '(\"localhost\" \"localhost\\\\.localdomain\"))") !== FALSE
    && strpos($shipped, '(set! server_port 1314)') !== FALSE);

/* --- arguments --------------------------------------------------------------------- */
foreach (array(NULL, '--status', array('--enable', 'x'), '--enable;id') as $a) {
    list($rc, $out, $err) = $helper($a);
    check('refused arguments '.json_encode($a).': exit 1, usage, nothing run',
        $rc == 1 && $out === '' && $err === "Usage: festival --enable | --disable\n" && $calls() === '');
}

/* --- festival no instalado --------------------------------------------------------------- */
file_put_contents($init, $shipped);
list($rc, $out, $err) = $helper('--enable');
check('not installed: --enable exits 1 with "festival is not installed", nothing run',
    $rc == 1 && $out === '' && strpos($err, 'ERR: festival is not installed') === 0 && $calls() === '', $err);
check('not installed: the message names /usr/bin/festival and the festival package',
    strpos($err, "($bin not found)") !== FALSE && strpos($err, 'Install the festival package') !== FALSE, $err);
list($rc, $out, $err) = $helper('--disable');
check('not installed: --disable exits 0 with the same words',
    $rc == 0 && $out === "festival is not installed, nothing to disable\n" && $err === '' && $calls() === '');

/* --- installed ----------------------------------------------------------------------- */
file_put_contents($bin, "#!/bin/sh\nexit 0\n");
chmod($bin, 0755);
list($rc, $out, $err) = $helper('--enable');
check('stock init file: --enable exits 0, no "Modified", file unchanged, unit enabled and started',
    $rc == 0 && $out === '' && $err === '' && file_get_contents($init) === $shipped
    && $calls() === "enable --now festival.service\n");
list($rc, $out, $err) = $helper('--disable');
check('--disable exits 0, unit disabled and stopped', $rc == 0 && $out === '' && $calls() === "disable --now festival.service\n");

file_put_contents($init, "(set! server_port 1314)");   // definition removed, no final newline
list($rc, $out, $err) = $helper('--enable');
$c = file_get_contents($init);
check('init file without the definition: "Modified <file>", definition appended once on its own line',
    $rc == 0 && $out === "Modified $init\n" && $c === "(set! server_port 1314)\n$def\n"
    && $calls() === "enable --now festival.service\n", json_encode(array($out, $c)));
list($rc, $out) = $helper('--enable');
check('second --enable: nothing appended, no "Modified"', $rc == 0 && $out === '' && file_get_contents($init) === $c);
$calls();

file_put_contents("$S/systemctl.rc", "1\n");
list($rc, $out, $err) = $helper('--enable');
check('systemctl failing: --enable exits 1 with the ERR line', $rc == 1
    && $err === "ERR: systemctl enable --now festival.service failed (exit 1)\n");
list($rc, $out, $err) = $helper('--disable');
check('systemctl failing: --disable exits 1 with the ERR line', $rc == 1
    && $err === "ERR: systemctl disable --now festival.service failed (exit 1)\n");
@unlink("$S/systemctl.rc");
$calls();

unlink($init);
symlink("$S/other.scm", $init);
file_put_contents("$S/other.scm", "x\n");
list($rc, $out, $err) = $helper('--enable');
check('init file as a symlink: refused (FATAL, exit 1), target untouched, nothing run',
    $rc == 1 && $err === "FATAL: $init not found\n" && file_get_contents("$S/other.scm") === "x\n" && $calls() === '', $err);
unlink($init);
list($rc, $out, $err) = $helper('--enable');
check('init file missing: FATAL, exit 1, nothing run', $rc == 1 && $err === "FATAL: $init not found\n" && $calls() === '');

/* --- app_festival de Asterisk necesita festival.conf (si no existe el módulo queda "Not Running") ---- */
check('helper: writes /etc/asterisk/festival.conf and loads app_festival through /usr/sbin/asterisk',
    strpos($src, "const ASTERISK_FESTIVAL_CONF = '/etc/asterisk/festival.conf';") !== FALSE
    && strpos($src, "const ASTERISK_BIN = '/usr/sbin/asterisk';") !== FALSE);
file_put_contents($init, "; stock\n");
@unlink($aconf); @unlink($alog); @unlink($rlog); $calls();
list($rc, $out, $err) = $helper('--enable');
$ac = @file_get_contents($aconf);
check('--enable: creates festival.conf with a [general] section', $rc == 0 && is_string($ac)
    && preg_match('/^\[general\]$/m', $ac) === 1, json_encode(array($rc, $out, $err, $ac)));
check('--enable: festival.conf is not world-readable', is_file($aconf) && (fileperms($aconf) & 0007) === 0,
    sprintf('%o', @fileperms($aconf)));
check('--enable: the file is written as the asterisk user (runuser -u asterisk), never by root',
    (string)@file_get_contents($rlog) === "-u asterisk\n" && strpos($src, "fopen(\$sConf") === FALSE
    && strpos($src, 'file_put_contents($sConf') === FALSE, (string)@file_get_contents($rlog));
check('--enable: asks Asterisk to load app_festival', (string)@file_get_contents($alog) === "-rx module load app_festival.so\n",
    (string)@file_get_contents($alog));
file_put_contents($aconf, "[general]\nhost=example\n");
@unlink($alog);
list($rc) = $helper('--enable');
check('--enable: an existing festival.conf is kept as is', $rc == 0
    && file_get_contents($aconf) === "[general]\nhost=example\n");
unlink($aconf);
symlink("$S/other.conf", $aconf);
file_put_contents("$S/other.conf", "y\n");
list($rc, $out, $err) = $helper('--enable');
check('--enable: festival.conf as a symlink is not followed (target untouched)',
    file_get_contents("$S/other.conf") === "y\n" && is_link($aconf), json_encode(array($rc, $out, $err)));
unlink($aconf);
symlink("$S/dangling-target", $aconf);
list($rc) = $helper('--enable');
check('--enable: a dangling symlink is not followed (its target is not created)', !file_exists("$S/dangling-target")
    && is_link($aconf));
unlink($aconf);
@unlink($alog); $calls();
list($rc) = $helper('--disable');
check('--disable: festival.conf untouched (not created), Asterisk not asked', $rc == 0 && !file_exists($aconf)
    && !file_exists($alog));
$calls();

/* --- el módulo coincide con el helper ----------------------------------------------------- */
if (!function_exists('_tr')) { function _tr($s) { return $s; } }
require_once "$repo/modules/festival/libs/paloSantoFestival.class.php";
$rp = (new ReflectionClass('paloSantoFestival'))->getProperty('_festivalBinaries');
check('module: looks for the binary the helper and the unit use (/usr/bin/festival only)',
    $rp->getValue(new paloSantoFestival()) === array('/usr/bin/festival'));
file_put_contents("$S/sc-active", "#!/bin/sh\necho \"\$*\" >> '$log'\nexit 0\n");
file_put_contents("$S/sc-inactive", "#!/bin/sh\necho \"\$*\" >> '$log'\nexit 3\n");
chmod("$S/sc-active", 0755);
chmod("$S/sc-inactive", 0755);
$f = new paloSantoFestival(array($bin), "$S/sc-active");
check('module: running when festival.service is active', $f->isFestivalActivated() === TRUE
    && $calls() === "is-active --quiet festival.service\n");
$f = new paloSantoFestival(array($bin), "$S/sc-inactive");
check('module: not running when festival.service is inactive', $f->isFestivalActivated() === FALSE);
$f = new paloSantoFestival(array("$S/none"), "$S/sc-active");
$calls();
check('module: not installed -> not running, systemctl not asked', $f->isFestivalActivated() === FALSE && $calls() === '');

echo $failures ? "FAILED: $failures (scratch kept: $S)\n" : "ALL PASS\n";
if (!$failures) exec('rm -rf '.escapeshellarg($S));
exit($failures ? 1 : 0);
