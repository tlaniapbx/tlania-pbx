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
 * Prueba de regresión del servicio SOAP de voicemail (modules/voicemail/scenarios).
 *
 * PHP 8 rechaza con un error fatal, al cargar la clase, una sobrescritura con una firma
 * incompatible; php -l no lo detecta. Esta prueba carga SOAP_Voicemail.class.php en un
 * proceso propio con error_reporting(-1), lo instancia con un servidor SOAP simulado,
 * sustituye la implementación core_Voicemail por un doble y comprueba que cada operación
 * SOAP delega con los mismos argumentos, devuelve la misma forma de respuesta y lanza el
 * SOAP fault con los datos de getError() cuando la operación falla. También genera el WSDL
 * con el WSDLcreator del framework y comprueba que lista las mismas operaciones.
 *
 * Ejecutar: php tests/soap_voicemail_test.php
 * PBX_REPO sustituye la raíz del repositorio y PBX_FRAMEWORK el directorio html del
 * framework Tlania (por defecto: ../tlania-framework/framework/html junto al repositorio).
 * Los archivos temporales viven en un directorio tipo mktemp y se eliminan al salir.
 */

error_reporting(-1);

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

$scratch = sys_get_temp_dir().'/pbx-soap-vm-test-'.bin2hex(random_bytes(6));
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

// Raíz de documentos: libs del framework + módulos de pbx + configuración simulada
$docroot = "$scratch/html";
mkdir($docroot);
symlink("$framework/libs", "$docroot/libs");
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['tlania_dsn']['acl'] = 'sqlite3:///nonexistent/acl.db';\n");
symlink("$repo/modules", "$docroot/modules");

// Proceso hijo: una clase incompatible con PHP 8 es un error fatal que no se puede capturar
$child = <<<'PHP'
<?php
error_reporting(-1);
$docroot = $argv[1]; $fw = realpath($argv[2]); $wsdlFile = $argv[3];
$warnings = array();
// las advertencias del propio framework (sin /etc/amportal.conf en una máquina de
// desarrollo) no se cuentan, solo las del módulo
set_error_handler(function ($n, $s, $f, $l) use (&$warnings, $fw) {
    if (strpos(realpath($f) ?: $f, $fw) === 0) return true;
    $warnings[] = "$s at ".basename($f).":$l";
    return true;
});
$_SERVER['DOCUMENT_ROOT'] = $docroot;
chdir($docroot);
require "$docroot/modules/voicemail/scenarios/SOAP_Voicemail.class.php";

class StubServer
{
    public $faults = array();
    public function fault()
    {
        $this->faults[] = func_get_args();
    }
}

class StubCore
{
    public $calls = array();
    public $ret = NULL;
    public function __call($name, $args)
    {
        $this->calls[] = array($name, $args);
        return $this->ret;
    }
    public function getError()
    {
        $this->calls[] = array('getError', array());
        return array('fc' => 'FC', 'fm' => 'FM', 'cn' => 'CN', 'fd' => 'FD');
    }
}

$out = array();
$server = new StubServer();
$o = new SOAP_Voicemail($server);
$out['extends'] = get_parent_class($o);
$out['methods'] = array();
foreach ((new ReflectionClass($o))->getMethods(ReflectionMethod::IS_PUBLIC) as $m)
    if ($m->getName() != '__construct') $out['methods'][] = $m->getName();
sort($out['methods']);
$out['getFP_equal'] = (SOAP_Voicemail::getFP() === core_Voicemail::getFP());

// la implementación real está en una propiedad core_Voicemail; se sustituye por el doble
$coreProp = NULL;
foreach ((new ReflectionClass($o))->getProperties() as $p) {
    if ($p->getValue($o) instanceof core_Voicemail) $coreProp = $p;
}
$out['has_core'] = !is_null($coreProp);

$req = array(
    'listVoicemail'     => (object)array('startdate' => '2026-01-01', 'enddate' => '2026-01-31'),
    'delVoicemail'      => (object)array('file' => 'msg0001.wav'),
    'setConfiguration'  => (object)array('enable' => TRUE, 'email' => 'a@example.com',
        'password' => '1234', 'confirmPassword' => '1234', 'emailAttachment' => TRUE,
        'playCID' => FALSE, 'playEnvelope' => TRUE, 'deleteVmail' => FALSE), // sin pagerEmail (opcional)
    'downloadVoicemail' => (object)array('file' => 'msg0002.wav'),
    'listenVoicemail'   => (object)array('file' => 'msg0003.wav'),
);
$out['ok'] = array(); $out['fail'] = array();
if ($coreProp) {
    foreach ($req as $op => $r) {
        $stub = new StubCore(); $stub->ret = array('data' => $op);
        $coreProp->setValue($o, $stub); $server->faults = array();
        $ret = $o->$op($r);
        $out['ok'][$op] = array('ret' => $ret, 'calls' => $stub->calls, 'faults' => $server->faults);

        $stub = new StubCore(); $stub->ret = FALSE;
        $coreProp->setValue($o, $stub); $server->faults = array();
        $ret = $o->$op($r);
        $out['fail'][$op] = array('ret' => $ret, 'calls' => $stub->calls, 'faults' => $server->faults);
    }
}

// WSDL generado igual que SOAPhandler::execute()
require_once "$docroot/libs/WSDLcreator.class.php";
$w = new WSDLcreator('Voicemail', 'http://www.example.com/', 'https://127.0.0.1/modules/voicemail/scenarios/soap.php');
$w->generate(call_user_func(array('SOAP_Voicemail', 'getFP')));
$w->export('file', $wsdlFile);
$out['wsdl_error'] = $w->getError();
$out['warnings'] = $warnings;
echo json_encode($out);
PHP;
file_put_contents("$scratch/child.php", $child);

$cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg("$scratch/child.php").' '.escapeshellarg($docroot).' '.
    escapeshellarg($framework).' '.escapeshellarg("$scratch/vm.wsdl").' 2>&1';
$lines = array(); $rc = 0;
exec($cmd, $lines, $rc);
$raw = implode("\n", $lines);
$r = json_decode($raw, TRUE);

check('SOAP_Voicemail: class loads and constructs on PHP 8 (no fatal error)', $rc == 0 && is_array($r), $raw);
if (!is_array($r)) {
    echo "$failures FAILED\n";
    exit(1);
}
check('SOAP_Voicemail: no warnings from the module while loading and calling', $r['warnings'] === array(),
    implode("\n  ", $r['warnings']));
check('SOAP_Voicemail: does not extend core_Voicemail (composition)', $r['extends'] === FALSE, var_export($r['extends'], TRUE));
check('SOAP_Voicemail: holds a core_Voicemail object', $r['has_core']);
check('SOAP_Voicemail: getFP() is core_Voicemail::getFP()', $r['getFP_equal']);

$ops = array('delVoicemail', 'downloadVoicemail', 'listVoicemail', 'listenVoicemail', 'setConfiguration');
$expectedMethods = array_merge($ops, array('getFP'));
sort($expectedMethods);
check('SOAP_Voicemail: public methods are the SOAP operations plus getFP',
    $r['methods'] === $expectedMethods, implode(',', $r['methods']));

$expectedArgs = array(
    'listVoicemail'     => array('2026-01-01', '2026-01-31'),
    'delVoicemail'      => array('msg0001.wav'),
    'setConfiguration'  => array(TRUE, 'a@example.com', NULL, '1234', '1234', TRUE, FALSE, TRUE, FALSE),
    'downloadVoicemail' => array('msg0002.wav'),
    'listenVoicemail'   => array('msg0003.wav'),
);
$wrapped = array('delVoicemail', 'setConfiguration', 'listenVoicemail');
foreach ($expectedArgs as $op => $args) {
    if (!isset($r['ok'][$op], $r['fail'][$op])) {
        check("$op: delegated to core_Voicemail", FALSE, 'not run');
        continue;
    }
    $ok = $r['ok'][$op];
    check("$op: delegates to core_Voicemail::$op with the request fields in order",
        $ok['calls'] === array(array($op, $args)), json_encode($ok['calls']));
    $expRet = in_array($op, $wrapped) ? array('return' => array('data' => $op)) : array('data' => $op);
    check("$op: response shape unchanged", $ok['ret'] === $expRet, json_encode($ok['ret']));
    check("$op: no fault on success", $ok['faults'] === array(), json_encode($ok['faults']));

    $fail = $r['fail'][$op];
    check("$op: on failure raises the SOAP fault from core getError()",
        $fail['faults'] === array(array('FC', 'FM', 'CN', 'FD', 'fault'))
        && end($fail['calls']) === array('getError', array()), json_encode($fail));
    $expFail = in_array($op, $wrapped) ? array('return' => FALSE) : FALSE;
    check("$op: failure return value unchanged", $fail['ret'] === $expFail, json_encode($fail['ret']));
}

// El WSDL sigue listando las mismas operaciones
check('WSDL: generated without errors', empty($r['wsdl_error']) && is_file("$scratch/vm.wsdl"),
    var_export($r['wsdl_error'], TRUE));
$wsdl = is_file("$scratch/vm.wsdl") ? file_get_contents("$scratch/vm.wsdl") : '';
$dom = new DOMDocument();
$found = array();
if ($wsdl !== '' && @$dom->loadXML($wsdl)) {
    foreach ($dom->getElementsByTagNameNS('http://schemas.xmlsoap.org/wsdl/', 'portType') as $pt)
        foreach ($pt->getElementsByTagNameNS('http://schemas.xmlsoap.org/wsdl/', 'operation') as $opNode)
            $found[] = $opNode->getAttribute('name');
}
sort($found);
check('WSDL: portType lists the same five operations', $found === $ops, implode(',', $found));

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
