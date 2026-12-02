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
 * Pruebas de regresión de los defectos encontrados por la ejecución funcional de la GUI en
 * AlmaLinux 10 / PHP 8.5 / MariaDB 11.8 (docker/tests/gui_functional_a.sh):
 *  - extensions_batch: una fila de CSV con "Direct DID" fallaba con SQLSTATE 1364
 *    "Field 'mohclass' doesn't have a default value" (modo SQL estricto);
 *  - conference: el filtro por nombre construía "... AND AND confDesc LIKE ?" (error
 *    SQL, lista vacía y una advertencia "array offset on null");
 *  - monitoring: la URL de "Listen" se codificaba entera con urlencode(), de modo que PHP no veía
 *    menu/action y playaudio() recibía la página completa en lugar de la URL;
 *  - qr_batch: la falta de template/asteriskip lanzaba advertencias y el DSN de la base
 *    de datos no aplicaba rawurlencode() a usuario y contraseña (paloDB los decodifica).
 *
 * Ejecutar: php tests/gui_functional_test.php
 * Imprime PASS/FAIL por cada comprobación y termina con 1 cuando alguna falla. PBX_ROOT
 * sustituye la raíz del repositorio. No se escriben archivos temporales.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('PBX_ROOT') ? rtrim(getenv('PBX_ROOT'), '/') : dirname(__DIR__);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

/* Código fuente de "class NAME { ... }" en $file (el propio archivo requiere bibliotecas
 * AMI que solo existen en una PBX). */
function extract_class($file, $name)
{
    $tokens = token_get_all(file_get_contents($file));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_CLASS) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][1] !== $name) continue;
        $src = ''; $depth = 0; $opened = false;
        for ($k = $i; $k < $n; $k++) {
            $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
            $src .= $text;
            if ($text === '{' || (is_array($tokens[$k]) && in_array($tokens[$k][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) { $depth++; $opened = true; }
            elseif ($text === '}') { $depth--; if ($opened && $depth == 0) return $src; }
        }
    }
    return NULL;
}

/* Registra sentencias; responde las consultas COUNT(*) con $count */
class RecDB
{
    public $errMsg = '';
    public $count = 0;
    public $sql = array();
    function getFirstRowQuery($sql, $assoc = FALSE, $params = array())
    {
        $this->sql[] = array($sql, $params);
        // MariaDB rechaza "AND AND"; emular el error de sintaxis
        if (preg_match('/\bAND\s+AND\b/i', $sql)) { $this->errMsg = 'SQL syntax error'; return FALSE; }
        return $assoc ? array('n' => $this->count) : array($this->count);
    }
    function genQuery($sql, $params = array()) { $this->sql[] = array($sql, $params); return TRUE; }
}

/* 1. extensions_batch: la inserción de Direct DID da un valor a cada columna NOT NULL */
$cls = extract_class("$repo/modules/extensions_batch/libs/paloSantoExtensionsBatch.class.php", 'paloSantoExtensionsBatch');
if (!function_exists('_tr')) { function _tr($s) { return $s; } }
check('extensions_batch: class source found', !is_null($cls));
if (!is_null($cls)) {
    eval($cls);
    $db = new RecDB();
    $b = new paloSantoExtensionsBatch($db, array(), array());
    $m = new ReflectionMethod($b, '_updateDirectDID');
    $m->setAccessible(true);
    $ok = $m->invoke($b, array('extension' => '7902', 'directdid' => '5557902'));
    $ins = NULL;
    foreach ($db->sql as $s) if (stripos($s[0], 'INSERT INTO incoming') === 0) $ins = $s;
    check('extensions_batch: new Direct DID is inserted', $ok && !is_null($ins));
    if (!is_null($ins) && preg_match('/\((.*?)\)\s*VALUES\s*\((.*)\)/s', $ins[0], $r)) {
        $cols = array_map('trim', explode(',', str_replace("'.\n", '', $r[1])));
        $vals = array_map('trim', explode(',', $r[2]));
        check('extensions_batch: incoming insert sets mohclass (NOT NULL, no default)',
            in_array('mohclass', $cols), implode(',', $cols));
        check('extensions_batch: incoming insert has as many values as columns',
            count($cols) == count($vals), count($cols).' columns, '.count($vals).' values');
        check('extensions_batch: placeholders match parameters',
            substr_count($r[2], '?') == count($ins[1]));
    }
}

/* 2. conference: filtro por nombre */
require_once "$repo/modules/conference/libs/paloSantoConference.php";
$db = new RecDB();
$db->count = 3;
$pc = new paloSantoConference($db);
$php_messages = array();
$r = $pc->ObtainNumConferences('2026-11-18 10:00:00', '2026-11-18 10:00:00', 'confDesc', 'GUITEST', 'Current_Conferences');
$last = end($db->sql);
check('conference: name filter query succeeds', is_array($r) && $r[0] == 3, var_export($r, true));
check('conference: name filter SQL has no doubled AND',
    is_array($last) && !preg_match('/\bAND\s+AND\b/i', $last[0]) && strpos($last[0], 'confDesc LIKE ?') !== FALSE,
    is_array($last) ? $last[0] : '');
check('conference: name filter parameter', is_array($last) && end($last[1]) === '%GUITEST%');
$src = file_get_contents("$repo/modules/conference/index.php");
check('conference: a failed count does not index NULL',
    strpos($src, '$total  = $total_datos[0];') === FALSE);

/* 3. monitoring: la URL de "Listen" conserva una cadena de consulta simple */
$src = file_get_contents("$repo/modules/monitoring/index.php");
check('monitoring: recURL is not urlencode()d as a whole',
    strpos($src, 'urlencode(http_build_query(') === FALSE && preg_match('/\$recURL=.*http_build_query\(\$urlparams/', $src) === 1);

/* 4. qr_batch: valores por defecto de la petición y codificación del DSN */
$src = file_get_contents("$repo/modules/qr_batch/index.php");
check('qr_batch: template/asteriskip read with a default',
    strpos($src, "= \$request['template'];") === FALSE && strpos($src, "= \$request['asteriskip'];") === FALSE);
check('qr_batch: DSN user and password are rawurlencode()d',
    preg_match("/rawurlencode\(\\\$arrAMP\['AMPDBUSER'\]\['valor'\]\)/", $src) === 1 &&
    preg_match("/rawurlencode\(\\\$arrAMP\['AMPDBPASS'\]\['valor'\]\)/", $src) === 1);

check('no PHP messages', count($php_messages) == 0, implode("\n  ", $php_messages));
/* Debian 13 entrega festival: el aviso de no instalado pide el paquete festival (sin referencias a EL/EPEL) */
$fest = file_get_contents(dirname(__DIR__).'/modules/festival/index.php');
check('festival: the not-installed notice asks for the festival package',
	substr_count($fest, '_tr("Install the festival package to use text to speech.")') === 2
	&& strpos($fest, 'EPEL') === FALSE && strpos($fest, 'AlmaLinux') === FALSE);

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
