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
 * Prueba de regresión de los módulos voicemail, recordings, monitoring, festival,
 * file_editor y asterisk_cli (port a PHP 8).
 *
 * Ejecutar: php tests/modules_test.php
 * Imprime PASS/FAIL por cada comprobación y termina con 1 cuando alguna falla.
 * PBX_REPO sustituye la raíz del repositorio (para ejecutar las comprobaciones contra otro
 * árbol) y PBX_FRAMEWORK el directorio html del framework Tlania (por defecto:
 * ../tlania-framework/framework/html junto al repositorio).
 * Los archivos temporales viven en un directorio tipo mktemp bajo el directorio temporal del sistema
 * y se eliminan al salir.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

$repo = getenv('PBX_REPO') ? rtrim(getenv('PBX_REPO'), '/') : dirname(__DIR__);
$framework = getenv('PBX_FRAMEWORK')
    ? rtrim(getenv('PBX_FRAMEWORK'), '/')
    : dirname(dirname(__DIR__)).'/tlania-framework/framework/html';
$failures = 0;

function check($label, $ok, $detail = '')
{
    global $failures;
    if ($ok) {
        echo "PASS: $label\n";
    } else {
        $failures++;
        echo "FAIL: $label" . ($detail !== '' ? " -- $detail" : '') . "\n";
    }
}

/* Ejecuta un grupo de comprobaciones; un error no capturado hace fallar el grupo, no la ejecución. */
function section($name, callable $fn)
{
    try {
        $fn();
    } catch (Throwable $e) {
        check("$name: checks ran without errors", FALSE,
            get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine());
    }
}

/* Carga un archivo PHP; un archivo ausente o un error de carga es una comprobación fallida. */
function load($label, $file)
{
    if (!is_file($file)) {
        check("$label: $file exists", FALSE);
        return FALSE;
    }
    try {
        require_once $file;
        return TRUE;
    } catch (Throwable $e) {
        check("$label: load $file", FALSE, $e->getMessage());
        return FALSE;
    }
}

// Ayudantes del framework (_tr, paloConfig, paloDB) usados por los módulos
require_once "$framework/libs/misc.lib.php";

$scratch = sys_get_temp_dir().'/pbx-modules-test-'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);
register_shutdown_function(function () use ($scratch) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        ($f->isDir() && !$f->isLink()) ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($scratch);
});

/* Raíz de documentos que espera la clase voicemail: libs del framework + módulos de pbx */
$docroot = "$scratch/html";
mkdir($docroot);
symlink("$framework/libs", "$docroot/libs");
// Configuración simulada: el default.conf.php real del framework toca /var/www/db
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['tlania_dsn']['acl'] = 'sqlite3:///nonexistent/acl.db';\n");
symlink("$repo/modules", "$docroot/modules");
$_SERVER['DOCUMENT_ROOT'] = $docroot;

$specialPass = 'p@ss:w/rd#%?&+ é';

// ---------------------------------------------------------------- voicemail
section('voicemail', function () use ($repo, $scratch, $docroot, $specialPass) {
    $vmLoaded = FALSE;
    try {
        chdir($docroot);
        $vmLoaded = load('voicemail', "$repo/modules/voicemail/lib/core.class.php");
    } catch (Throwable $e) {
        check('voicemail: core.class.php loads', FALSE, $e->getMessage());
    }
    if ($vmLoaded) {
        $ampConf = array(
            'AMPDBENGINE' => array('valor' => 'mysql'),
            'AMPDBUSER'   => array('valor' => 'asterisk user'),
            'AMPDBPASS'   => array('valor' => $specialPass),
            'AMPDBHOST'   => array('valor' => 'localhost'),
        );
        $rc = new ReflectionClass('core_Voicemail');
        check('voicemail: core_Voicemail has a PHP 8 constructor (__construct)',
            $rc->getConstructor() !== NULL && $rc->getConstructor()->getName() == '__construct');
        $vm = new core_Voicemail($ampConf);
        $p = $rc->getProperty('_astDSN');
        $dsn = $p->getValue($vm);
        check('voicemail: constructor runs on instantiation and sets the DSN', is_string($dsn) && $dsn !== '');

        $pDBClass = new ReflectionClass('paloDB');
        $parsed = $pDBClass->newInstanceWithoutConstructor()->parseDSN((string)$dsn);
        check('voicemail: DSN password survives special characters (rawurlencode round trip)',
            isset($parsed['password']) && $parsed['password'] === $specialPass,
            'got '.var_export(isset($parsed['password']) ? $parsed['password'] : NULL, TRUE));
        check('voicemail: DSN user survives special characters',
            isset($parsed['username']) && $parsed['username'] === 'asterisk user');
        check('voicemail: DSN host and database parsed',
            isset($parsed['hostspec'], $parsed['database']) &&
            $parsed['hostspec'] == 'localhost' && $parsed['database'] == 'asterisk',
            var_export($parsed, TRUE));

        $src = file_get_contents("$repo/modules/voicemail/scenarios/SOAP_Voicemail.class.php");
        // SOAP_Voicemail envuelve un core_Voicemail (tests/soap_voicemail_test.php prueba las operaciones)
        check('voicemail: SOAP_Voicemail uses __construct and builds its core_Voicemail',
            strpos($src, 'function __construct(') !== FALSE && strpos($src, 'new core_Voicemail()') !== FALSE
            && strpos($src, 'function SOAP_Voicemail(') === FALSE);
    }
});

// ---------------------------------------------------------------- recordings
section('recordings', function () use ($repo, $scratch, $docroot, $specialPass) {
    if (load('recordings', "$repo/modules/recordings/libs/paloSantoRecordings.class.php")) {
        $ok = method_exists('paloSantoRecordings', 'managerCredentials');
        check('recordings: AMI credentials helper exists', $ok);
        if ($ok) {
            $c = paloSantoRecordings::managerCredentials(array(
                'AMPMGRUSER' => array('valor' => 'admin'),
                'AMPMGRPASS' => array('valor' => 'a;b$(id)`x`'),
                'AMPDBHOST'  => array('valor' => 'db.example'),
            ));
            check('recordings: AMI password taken verbatim from amportal.conf data', $c['password'] === 'a;b$(id)`x`');
            check('recordings: AMI user from AMPMGRUSER', $c['user'] === 'admin');
            check('recordings: AMI host is local, not the DB host', $c['host'] === '127.0.0.1');
            $c = paloSantoRecordings::managerCredentials(array());
            check('recordings: missing amportal.conf keys do not raise warnings', $c['user'] === 'admin' && $c['password'] === '');
        }
        $ok = method_exists('paloSantoRecordings', 'isValidRecordingName');
        check('recordings: recording name validator exists', $ok);
        if ($ok) {
            check('recordings: plain recording name accepted', paloSantoRecordings::isValidRecordingName('welcome msg (1)'));
            foreach (array('../x', 'a/b', '.hidden', '', "a\nb", "trailing\n") as $bad) {
                check('recordings: recording name '.json_encode($bad).' rejected', !paloSantoRecordings::isValidRecordingName($bad));
            }
        }
    }
});

// ---------------------------------------------------------------- monitoring
section('monitoring', function () use ($repo, $scratch, $docroot, $specialPass) {
    if (load('monitoring', "$repo/modules/monitoring/libs/paloSantoMonitoring.class.php")) {
        $mbase = "$scratch/monitor";
        mkdir("$mbase/base", 0700, TRUE);
        file_put_contents("$mbase/secret.wav", 'x');
        file_put_contents("$mbase/base/q-100-200.wav", 'x');
        $fakeDB = new stdClass();
        $fakeDB->errMsg = '';
        $pMon = new paloSantoMonitoring($fakeDB, "$mbase/base");
        $r = $pMon->resolveRecordingPath('q-100-200.wav');
        check('monitoring: recording inside records_dir resolves', $r['fullpath'] === "$mbase/base/q-100-200.wav", var_export($r, TRUE));
        $r = $pMon->resolveRecordingPath('../secret.wav');
        check('monitoring: relative recordingfile with .. cannot escape records_dir', is_null($r['fullpath']), var_export($r, TRUE));
        $r = $pMon->resolveRecordingPath('missing-recording');
        check('monitoring: missing recording without extension resolves to NULL (glob)', is_null($r['fullpath']));
        $r = $pMon->resolveRecordingPath('');
        check('monitoring: empty recordingfile resolves to NULL', is_null($r['fullpath']));
    }
});

// ---------------------------------------------------------------- festival
section('festival', function () use ($repo, $scratch, $docroot, $specialPass) {
    if (load('festival', "$repo/modules/festival/libs/paloSantoFestival.class.php")) {
        $ok = method_exists('paloSantoFestival', 'isFestivalInstalled');
        check('festival: isFestivalInstalled() exists', $ok);
        if ($ok) {
            $f = new paloSantoFestival(array("$scratch/no/festival"));
            check('festival: missing binary detected as not installed', $f->isFestivalInstalled() === FALSE);
            check('festival: missing binary reported as not running', $f->isFestivalActivated() === FALSE);
            check('festival: activate degrades with a clear error, helper not called',
                $f->activateFestival() === -1 && $f->getError() === 'Festival is not installed');
            check('festival: deactivate degrades without calling the helper', $f->deactivateFestival() === FALSE);
            $bin = "$scratch/festival";
            file_put_contents($bin, "#!/bin/sh\nexit 0\n");
            chmod($bin, 0755);
            $f = new paloSantoFestival(array($bin));
            check('festival: present binary detected as installed', $f->isFestivalInstalled() === TRUE);
        }
    }
    // QA-025: el aviso de la página unía «Festival no está instalado» e «Instale el paquete…» sin punto
    $page = file_get_contents("$repo/modules/festival/index.php");
    check('festival: the not-installed notice ends its first sentence with a period (page and AJAX)',
        substr_count($page, '_tr("Festival is not installed").". ".') === 2 && strpos($page, '_tr("Festival is not installed")." ".') === false);
});

// ---------------------------------------------------------------- file_editor
section('file_editor', function () use ($repo, $scratch, $docroot, $specialPass) {
    if (load('file_editor', "$repo/modules/file_editor/libs/paloSantoFileEditor.class.php")) {
        $etc = "$scratch/etc-asterisk";
        mkdir($etc);
        mkdir("$scratch/outside");
        file_put_contents("$etc/sip_custom.conf", "; custom\n");
        file_put_contents("$etc/extensions_additional.conf", "; generated\n");
        file_put_contents("$etc/pjsip.endpoint.conf", ";--\n; Do NOT edit this file as it is auto-generated by TlaniaPBX.\n");
        // Escrito antes de la actualización a Tlania: el marcador antiguo debe seguir reconociéndose.
        file_put_contents("$etc/pjsip.registration.conf", ";--\n; Do NOT edit this file as it is auto-generated by IssabelPBX.\n");
        file_put_contents("$etc/manual_note.conf", "; TlaniaPBX notes, edited by hand\n");
        file_put_contents("$scratch/outside/secret.conf", "secret\n");
        file_put_contents("$etc/readme.txt", "x\n");
        symlink("$scratch/outside/secret.conf", "$etc/evil.conf");
        symlink("$etc/sip_custom.conf", "$etc/alias.conf");
        mkdir("$etc/dir.conf");

        check('file_editor: existing *.conf accepted',
            paloSantoFileEditor::resolvePath("$etc/", 'sip_custom.conf', TRUE) === realpath($etc).'/sip_custom.conf');
        check('file_editor: symlink to a file inside the directory accepted',
            paloSantoFileEditor::resolvePath("$etc/", 'alias.conf', TRUE) !== NULL);
        $bad = array(
            '../outside/secret.conf' => 'path traversal ../',
            "$scratch/outside/secret.conf" => 'absolute path',
            'sub/x.conf'      => 'path separator',
            'evil.conf'       => 'symlink pointing outside',
            '.hidden.conf'    => 'hidden file',
            'readme.txt'      => 'non .conf name',
            'dir.conf'        => 'directory',
            'missing.conf'    => 'missing file',
            "a\0.conf"        => 'NUL byte',
        );
        foreach ($bad as $name => $why) {
            check("file_editor: edit rejects $why", paloSantoFileEditor::resolvePath("$etc/", $name, TRUE) === NULL);
        }
        check('file_editor: new file with a free valid name accepted',
            paloSantoFileEditor::resolvePath("$etc/", 'new_custom.conf', FALSE) === realpath($etc).'/new_custom.conf');
        check('file_editor: new file never overwrites an existing one',
            paloSantoFileEditor::resolvePath("$etc/", 'sip_custom.conf', FALSE) === NULL);
        check('file_editor: new file rejects path traversal',
            paloSantoFileEditor::resolvePath("$etc/", '../x.conf', FALSE) === NULL);
        check('file_editor: *_additional.conf flagged as TlaniaPBX-generated',
            paloSantoFileEditor::isGeneratedByTlaniaPBX("$etc/extensions_additional.conf"));
        check('file_editor: auto-generated banner flagged as TlaniaPBX-generated',
            paloSantoFileEditor::isGeneratedByTlaniaPBX("$etc/pjsip.endpoint.conf"));
        check('file_editor: custom file not flagged',
            !paloSantoFileEditor::isGeneratedByTlaniaPBX("$etc/sip_custom.conf"));
        check('file_editor: old IssabelPBX banner (config written before the upgrade) flagged',
            paloSantoFileEditor::isGeneratedByTlaniaPBX("$etc/pjsip.registration.conf"));
        check('file_editor: product name without an auto-generated banner not flagged',
            !paloSantoFileEditor::isGeneratedByTlaniaPBX("$etc/manual_note.conf"));
    }
});

// ---------------------------------------------------------------- asterisk_cli
section('asterisk_cli', function () use ($repo, $scratch, $docroot, $specialPass) {
    if (load('asterisk_cli', "$repo/modules/asterisk_cli/libs/paloSantoAsteriskCli.class.php")) {
        $allowed = array(
            'core show channels', 'core show version', '  core   show  uptime ',
            'CORE SHOW CHANNELS', 'pjsip show endpoints', 'pjsip show endpoint 1001',
            'dialplan show from-internal', 'queue show', 'confbridge list',
            'module show like pjsip', 'manager show connected',
            'voicemail show users', 'core ping',
        );
        foreach ($allowed as $cmd) {
            check('asterisk_cli: allows '.json_encode($cmd), paloSantoAsteriskCli::isAllowed($cmd));
        }
        $denied = array(
            'originate PJSIP/1001 extension 100@from-internal', 'system id',
            'module unload chan_pjsip.so', 'module load app_system.so', 'module reload',
            'core stop now', 'core restart gracefully', 'channel request hangup all',
            'database put a b c', 'database deltree a', 'dialplan reload',
            'core set verbose 10', 'xmldoc dump /tmp/x', 'core showx', 'core',
            "core show channels\nsystem id", 'pjsip send notify x', '', 'sip show peers',
            'logger rotate', 'core show '.str_repeat('a', 300),
            'pjsip show auth 1001', 'pjsip show auths', 'pjsip list auths', 'database show', 'database showkey password',
        );
        foreach ($denied as $cmd) {
            check('asterisk_cli: denies '.json_encode($cmd), !paloSantoAsteriskCli::isAllowed($cmd));
        }
        check('asterisk_cli: allowlist is documented and non-empty', count(paloSantoAsteriskCli::allowedPrefixes()) > 0);
    }
    // Asterisk 24 escribe en stderr (php-fpm.log) "'n' option is not compatible with remote
    // console mode and has no effect" cuando se llama con -rnx; la página usa -rx
    $index = file_get_contents("$repo/modules/asterisk_cli/index.php");
    check('asterisk_cli: runs the command with asterisk -rx', strpos($index, 'exec("/usr/sbin/asterisk -rx ".escapeshellarg($cleanedCommand)') !== false);
    check('asterisk_cli: does not pass the remote-incompatible -n option', preg_match('/asterisk\s+-[a-z]*n[a-z]*x\b/', $index) === 0);
});

// wakeup.agi: sin log de depuración por defecto (crecía con cada llamada de despertador)
check('wakeup: debug log off by default', preg_match('/^\s*\$parm_debug_on = 0;/m', file_get_contents(dirname(__DIR__).'/setup/asterisk/agi-bin/wakeup.php')) === 1);
echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
