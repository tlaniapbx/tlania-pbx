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
 * Pruebas de regresión de las correcciones diferidas del backlog (pbx-el10.md "Deferred fixes"):
 *  - N52 monitoring: las celdas de la tabla controladas por quien llama (uniqueid, origen, destino)
 *    se escapan como HTML antes de llegar a la tabla de DataTables (XSS almacenado).
 *  - N51 extensions_batch: las filas IAX2 nunca usan flags = 1 (el core de tlaniaPBX omite
 *    las filas con `flags <> 1` al generar iax_additional.conf, por lo que la primera palabra
 *    clave se perdía), tanto al insertar como al actualizar.
 *  - descarga de extensions_batch: las celdas con comillas o comas se entrecomillan según RFC 4180,
 *    de modo que el archivo se sube de nuevo sin cambios.
 *  - N59 extensions_batch: "Delete All" también elimina de voicemail.conf los buzones de las
 *    extensiones eliminadas, conservando todas las demás líneas.
 *
 * Las funciones y clases se extraen con token_get_all() y se evalúan con stubs,
 * por lo que no hace falta una instalación de Tlania/tlaniaPBX, ni base de datos ni Asterisk.
 *
 * Usage: php -d error_reporting=-1 tests/backlog_fixes_test.php
 *        PBX_ROOT=<otro checkout> php tests/backlog_fixes_test.php   (probar otro árbol)
 * Imprime una línea PASS/FAIL por aserción; termina con 1 cuando alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('PBX_ROOT') ? rtrim(getenv('PBX_ROOT'), '/') : dirname(__DIR__);
$monitoring = $repo.'/modules/monitoring/index.php';
$batch_cls  = $repo.'/modules/extensions_batch/libs/paloSantoExtensionsBatch.class.php';

$failures = 0;
function check($name, $ok, $detail = '') {
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

/* Código fuente de la declaración "<keyword> NAME ... { ... }" (función o clase) en $file. */
function extract_decl($file, $keyword, $name) {
    if (!is_file($file)) return NULL;
    $tokens = token_get_all(file_get_contents($file));
    $kwtoken = ($keyword == 'class') ? T_CLASS : T_FUNCTION;
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != $kwtoken) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][0] != T_STRING || $tokens[$j][1] !== $name) continue;
        $src = ''; $depth = 0; $opened = false;
        for ($k = $i; $k < $n; $k++) {
            $t = $tokens[$k];
            $text = is_array($t) ? $t[1] : $t;
            $src .= $text;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) {
                $depth++; $opened = true;
            } elseif ($t === '}') {
                $depth--;
                if ($opened && $depth == 0) return $src;
            }
        }
    }
    return NULL;
}

function load_function($file, $name) {
    if (function_exists($name)) return true;
    $src = extract_decl($file, 'function', $name);
    if (is_null($src)) return false;
    eval($src);
    return function_exists($name);
}

function _tr($s) { return $s; }

$scratch = sys_get_temp_dir().'/pbx_backlog_test_'.getmypid().'_'.bin2hex(random_bytes(4));
mkdir($scratch, 0700);
register_shutdown_function(function () use ($scratch) {
    foreach (glob("$scratch/*") as $f) @unlink($f);
    @rmdir($scratch);
});

// ---------------------------------------------------------------------------
// N52 monitoring: escape de la tabla
// ---------------------------------------------------------------------------

$have = load_function($monitoring, 'escapeMonitoringGridRow');
check('N52: monitoring has escapeMonitoringGridRow()', $have);
if ($have) {
    $row = array('1700000000.1<b>', '18/11/2026', '10:00:00', '<script>alert(1)</script>',
                 '"><img src=x onerror=alert(2)>', '00:00:05', 'Incoming', 'file.wav');
    $out = escapeMonitoringGridRow($row);
    check('N52: source cell escaped', $out[3] === '&lt;script&gt;alert(1)&lt;/script&gt;', $out[3]);
    check('N52: destination cell escaped', $out[4] === '&quot;&gt;&lt;img src=x onerror=alert(2)&gt;', $out[4]);
    check('N52: uniqueid cell escaped', $out[0] === '1700000000.1&lt;b&gt;', $out[0]);
    check('N52: other cells untouched', $out[1] === $row[1] && $out[2] === $row[2]
        && $out[5] === $row[5] && $out[6] === $row[6] && $out[7] === $row[7]);
    $plain = escapeMonitoringGridRow(array('1700000000.12', 'd', 't', '1001', '5551234', 'x', 'y', 'z'));
    check('N52: ordinary numbers and uniqueids unchanged', $plain[0] === '1700000000.12'
        && $plain[3] === '1001' && $plain[4] === '5551234');
}
$msrc = is_file($monitoring) ? file_get_contents($monitoring) : '';
$pEsc = strpos($msrc, '$arrTmp = escapeMonitoringGridRow($arrTmp);');
$pUnknown = strpos($msrc, "if (\$arrTmp[3] == '') \$arrTmp[3] =");
check('N52: grid rows are escaped before the "unknown" markup is added',
    $pEsc !== false && $pUnknown !== false && $pEsc < $pUnknown);

// Comportamiento existente que comparte el código de filas: formatCallRecordingTuple conserva los valores sin procesar
if (load_function($monitoring, 'SecToHHMMSS') && load_function($monitoring, 'formatCallRecordingTuple')) {
    $t = formatCallRecordingTuple(array('recordingfile' => '/var/spool/asterisk/monitor/2026/11/18/in-1001.wav',
        'calldate' => '2026-11-18 10:00:00', 'src' => '5551234', 'cnum' => '', 'dst' => '1001', 'duration' => 5,
        'userfield' => 'audio:in-1001.wav'));
    check('formatCallRecordingTuple still returns src/dst/duration raw',
        $t[2] === '5551234' && $t[3] === '1001' && $t[4] === '00:00:05', var_export($t, true));
}

// ---------------------------------------------------------------------------
// extensions_batch
// ---------------------------------------------------------------------------

define('VOICEMAIL_CONFIG', "$scratch/voicemail.conf");

function obtenerClaveAMIAdmin() { return 'secret'; }

class AGI_AsteriskManager {
    var $deltrees = array();
    var $reloads = 0;
    function connect($host, $user, $pass) { return true; }
    function disconnect() { }
    function database_deltree($family) { $this->deltrees[] = $family; return true; }
    function database_put($family, $key, $value) { return true; }
    function database_del($family, $key) { return true; }
    function Reload() { $this->reloads++; return array('Response' => 'Success', 'Message' => 'Module Reloaded'); }
}

class StubDB {
    var $errMsg = '';
    var $queries = array();
    var $existing = 0;     // COUNT(*) devuelto para las consultas de "la fila existe"
    var $devices = array();
    function genQuery($sql, $params = array()) { $this->queries[] = array($sql, $params); return true; }
    function getFirstRowQuery($sql, $assoc = false, $params = array()) {
        $this->queries[] = array($sql, $params);
        return array('n' => $this->existing);
    }
    function fetchTable($sql, $assoc = false, $params = array()) {
        $this->queries[] = array($sql, $params);
        return $this->devices;
    }
    function beginTransaction() { }
    function commit() { }
    function rollBack() { }
}

$cls = extract_decl($batch_cls, 'class', 'paloSantoExtensionsBatch');
check('extensions_batch class extracted', !is_null($cls));
if (!is_null($cls)) eval($cls);

function call_private($obj, $method, array $args) {
    $m = new ReflectionMethod($obj, $method);
    return $m->invokeArgs($obj, $args);
}

if (class_exists('paloSantoExtensionsBatch', false)) try {
    file_put_contents("$scratch/retrieve_conf", "#!/bin/sh\nexit 0\n");
    chmod("$scratch/retrieve_conf", 0700);
    $amp = array('AMPBIN' => array('valor' => $scratch));

    // N51: IAX2 insert
    $db = new StubDB();
    $b = new paloSantoExtensionsBatch($db, array(), $amp);
    check('iax row accepted', $b->addExtension(array('name' => 'B', 'extension' => '1003',
        'secret' => 'ab12cd34', 'tech' => 'iax')) === true, (string)$b->errMsg);
    $batch = (new ReflectionProperty($b, '_batch'))->getValue($b);
    $e = $batch['1003'];
    $want = array_keys(call_private($b, '_buildTechProperties', array($e)));
    call_private($b, '_updateTechDevices', array($e));
    $flags = array(); $keys = array();
    foreach ($db->queries as $q) {
        if (stripos($q[0], 'INSERT INTO iax') === 0) {
            // INSERT INTO iax (data, id, keyword, flags)
            $keys[] = $q[1][2];
            $flags[] = $q[1][3];
        }
    }
    check('N51: new IAX2 rows never use flags = 1 (skipped by tlaniaPBX)', !empty($flags) && min($flags) >= 2,
        'flags: '.implode(',', $flags));
    check('N51: IAX2 flags are distinct', count(array_unique($flags)) === count($flags));
    check('IAX2 batch still writes every keyword of the batch set', $keys === $want);

    // N51: la actualización IAX2 de filas existentes también las saca de flags = 1
    $db->queries = array();
    $db->existing = 1;
    call_private($b, '_updateTechDevices', array($e));
    $upd = array();
    foreach ($db->queries as $q) {
        if (stripos($q[0], 'UPDATE iax') === 0) $upd[] = $q;
    }
    $okUpd = count($upd) === count($want);
    foreach ($upd as $q) {
        if (!preg_match('/\bflags\s*=\s*\?/', $q[0])) { $okUpd = false; break; }
    }
    $uflags = array();
    foreach ($upd as $q) {
        // UPDATE iax SET data = ?, flags = ? WHERE id = ? AND keyword = ?
        $uflags[] = $q[1][1];
    }
    check('N51: updated IAX2 rows set flags >= 2', $okUpd && !empty($uflags) && min($uflags) >= 2,
        var_export(array_slice($upd, 0, 2), true));

    // N59: Delete All elimina los buzones de las extensiones eliminadas
    $vm = "[general]\nformat=wav49|wav\nattach=yes\n\n[zonemessages]\neastern=America/New_York|'vm-received' Q 'digits/at' IMp\n\n[default]\n"
        ."1001 => 1234,Front Desk,fd@example.com,,attach=no|saycid=no|envelope=no|delete=no\n"
        ."1002 => 4321,Back Office,,,attach=no|saycid=no|envelope=no|delete=no\n"
        ."3000 => 0000,Dahdi Phone,,,attach=no|saycid=no|envelope=no|delete=no\n";
    file_put_contents(VOICEMAIL_CONFIG, $vm);
    $db = new StubDB();
    $db->devices = array(array('1001'), array('1002'));
    $b = new paloSantoExtensionsBatch($db, array(), $amp);
    $ok = $b->deleteExtensions();
    check('Delete All succeeds', $ok === true, (string)$b->errMsg);
    $after = file_get_contents(VOICEMAIL_CONFIG);
    check('N59: deleted extensions\' mailboxes removed from voicemail.conf',
        strpos($after, '1001 =>') === false && strpos($after, '1002 =>') === false, $after);
    check('N59: other mailboxes and sections kept', strpos($after, "3000 => 0000,Dahdi Phone") !== false
        && strpos($after, "[general]\nformat=wav49|wav\n") !== false && strpos($after, "eastern=America/New_York") !== false
        && strpos($after, "[default]\n") !== false, $after);
    $sqls = array_map(function ($q) { return $q[0]; }, $db->queries);
    check('Delete All still deletes the sip/pjsip/iax/users/devices rows',
        count(preg_grep('/^DELETE /', $sqls)) === 5);

    // Comportamiento existente que comparte el filtro de líneas de voicemail: la importación por lote reemplaza
    // los buzones de las extensiones importadas y conserva el resto
    file_put_contents(VOICEMAIL_CONFIG, $vm);
    $db = new StubDB();
    $b = new paloSantoExtensionsBatch($db, array(), $amp);
    $b->addExtension(array('name' => 'New Desk', 'extension' => '1001', 'secret' => 'ab12cd34', 'tech' => 'pjsip',
        'voicemail' => 'enable', 'vm_secret' => '9999'));
    check('import voicemail update succeeds', call_private($b, '_updateVoicemailConf', array()) === true);
    $after = file_get_contents(VOICEMAIL_CONFIG);
    check('import replaces the imported mailbox and keeps the others',
        substr_count($after, '1001 =>') === 1 && strpos($after, '1001 => 9999,New Desk') !== false
        && strpos($after, '1002 => 4321') !== false && strpos($after, '3000 => 0000') !== false, $after);

    /* Reimportar un dispositivo PJSIP existente: un ajuste que el CSV no incluye
     * conserva el valor almacenado (antes recaía en el valor por defecto, perdiendo
     * lo configurado en la GUI); un valor del CSV sigue prevaleciendo; las palabras clave
     * obsoletas de chan_sip se siguen descartando. */
    $db = new StubDB();
    $db->devices = array(
        array('keyword' => 'direct_media', 'data' => 'yes'),
        array('keyword' => 'max_contacts', 'data' => '3'),
        array('keyword' => 'nat', 'data' => 'force_rport,comedia'),
        array('keyword' => 'host', 'data' => 'dynamic'),
    );
    $b = new paloSantoExtensionsBatch($db, array(), $amp);
    $b->addExtension(array('name' => 'Desk', 'extension' => '1001', 'secret' => 'ab12cd34', 'tech' => 'pjsip', 'nat' => 'no'));
    $batch = (new ReflectionProperty($b, '_batch'))->getValue($b);
    call_private($b, '_updateTechDevices', array($batch['1001']));
    $rows = array();
    foreach ($db->queries as $q) if (stripos($q[0], 'INSERT INTO sip') === 0) $rows[$q[1][1]] = $q[1][2];
    check('re-import keeps stored values the CSV does not set',
        ($rows['direct_media'] ?? NULL) === 'yes' && ($rows['max_contacts'] ?? NULL) === '3', json_encode($rows));
    check('re-import: a value in the CSV wins over the stored one', ($rows['nat'] ?? NULL) === 'no', json_encode($rows));
    check('re-import: stale chan_sip keywords are not written back', !isset($rows['host']));
} catch (Throwable $ex) {
    check('extensions_batch checks ran to completion', false, get_class($ex).': '.$ex->getMessage());
}

/* descarga de extensions_batch: entrecomillado RFC 4180, leído de vuelta por fgetcsv como lo hace loadExtensionsCSV() */
try {
    eval(extract_decl($repo.'/modules/extensions_batch/index.php', 'function', 'extensionsBatchCsvLine'));
    $cells = array('1001', 'Desk "A", 2nd', 's3cr"et,', '=1+1', '');
    $line = extensionsBatchCsvLine($cells);
    $h = fopen('php://memory', 'w+');
    fwrite($h, $line);
    rewind($h);
    $back = fgetcsv($h, 4096, ',', '"', '');
    fclose($h);
    check('extensions_batch CSV row round-trips quotes and commas', $back === $cells, $line);
    check('extensions_batch CSV row ends with one newline', substr($line, -1) === "\n" && substr_count($line, "\n") === 1, $line);
} catch (Throwable $ex) {
    check('extensions_batch CSV checks ran to completion', false, get_class($ex).': '.$ex->getMessage());
}

/* extensions_batch: el UPDATE de iax compara el id como texto (un bind numérico
 * falla en el modo estricto de MariaDB cuando la tabla contiene filas de troncales IAX) */
$bsrc = file_get_contents($batch_cls);
check('extensions_batch iax UPDATE compares the id as text',
    strpos($bsrc, 'UPDATE iax SET data = ?, flags = ? WHERE id = CAST(? AS CHAR) AND keyword = ?') !== false);

/* qr_batch: el select de IP está cerrado (un segundo <select> abría un select anidado;
 * encontrado por el rastreo del navegador en el servidor real) */
$qtpl = file_get_contents($repo.'/modules/qr_batch/themes/default/qrbatch.tpl');
check('qr_batch template: every <select> is closed', substr_count($qtpl, '<select') === substr_count($qtpl, '</select>'));

check('no PHP warnings/notices/deprecations', empty($php_messages), implode("\n  ", array_unique($php_messages)));

if ($failures > 0) {
    echo "$failures FAILED\n";
    exit(1);
}
echo "ALL PASSED\n";
exit(0);
