<?php
/*
 * Pruebas deterministas del wrapper SSO de issabelPBX y de los módulos por lote de PBX:
 *  - setup/var/www/html/admin/issabel_issabelpbx_auth.php: banderas de la cookie de sesión,
 *    sanitizador del audit-log, unserialize sin objetos, entradas de la petición de bootstrap, DSN.
 *  - modules/extensions_batch: las filas 'sip' heredadas pasan a ser dispositivos PJSIP con el
 *    conjunto de palabras clave que escribe la GUI de issabelPBX, cadenas de marcado PJSIP/, escape de fgetcsv,
 *    recarga mediante retrieve_conf + AMI (sin PRE/POST_RELOAD, sin bounce_op.sh), DSN.
 *  - modules/qr_batch/libs/IssabelQRConfig.class.php: DSN.
 *
 * Las funciones y clases se extraen con token_get_all() y se evalúan con stubs,
 * por lo que no hace falta una instalación de Issabel/issabelPBX, ni base de datos ni Asterisk.
 *
 * Usage: php -d error_reporting=-1 tests/sso_batch_test.php
 *        PBX_ROOT=<otro checkout> php tests/sso_batch_test.php   (probar otro árbol)
 * Imprime una línea PASS/FAIL por aserción; termina con 1 cuando alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    // Como issabelpbx_error_handler(): los mensajes silenciados con @ se omiten
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('PBX_ROOT') ? rtrim(getenv('PBX_ROOT'), '/') : dirname(__DIR__);
$sso_file   = $repo.'/setup/var/www/html/admin/issabel_issabelpbx_auth.php';
$batch_idx  = $repo.'/modules/extensions_batch/index.php';
$batch_cls  = $repo.'/modules/extensions_batch/libs/paloSantoExtensionsBatch.class.php';
$qr_file    = $repo.'/modules/qr_batch/libs/IssabelQRConfig.class.php';
$ul_file    = $repo.'/modules/userlist/plugins/extension/index.php';

$failures = 0;
function check($name, $ok, $detail = '') {
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) {
        $failures++;
    }
}

/* Código fuente de la declaración "<keyword> NAME ... { ... }" (función o clase) en $file,
 * desde la palabra clave hasta su llave de cierre correspondiente, o NULL si no existe. */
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

/* Define la función $name desde $file (un método de clase se define como una función simple). */
function load_function($file, $name, $as = NULL) {
    if (function_exists($as ? $as : $name)) return true;
    $src = extract_decl($file, 'function', $name);
    if (is_null($src)) return false;
    if ($as) $src = preg_replace('/^function\s+'.preg_quote($name, '/').'/', 'function '.$as, $src);
    eval($src);
    return function_exists($as ? $as : $name);
}

// ---------------------------------------------------------------------------
// Ida y vuelta del DSN (D6): usuario/contraseña con @ : / % sobreviven a paloDB::parseDSN()
// ---------------------------------------------------------------------------

$palodb_file = getenv('PALODB_FILE') ? getenv('PALODB_FILE')
    : dirname(dirname(__DIR__)).'/tlania-framework/framework/html/libs/paloSantoDB.class.php';
if (!load_function($palodb_file, 'parseDSN', 'palodb_parse_dsn')) {
    // Réplica de la división usuario/contraseña/host/base de datos de paloDB::parseDSN()
    function palodb_parse_dsn($dsn) {
        $parsed = array();
        list($parsed['phptype'], $dsn) = explode('://', $dsn, 2);
        $at = strrpos($dsn, '@');
        $str = substr($dsn, 0, $at);
        $dsn = substr($dsn, $at + 1);
        $pos = strpos($str, ':');
        $parsed['username'] = rawurldecode(substr($str, 0, $pos));
        $parsed['password'] = rawurldecode(substr($str, $pos + 1));
        $pos = strpos($dsn, '/');
        $parsed['hostspec'] = substr($dsn, 0, $pos);
        $parsed['database'] = rawurldecode(substr($dsn, $pos + 1));
        return $parsed;
    }
    echo "INFO: framework paloSantoDB.class.php not found, using a parseDSN() replica\n";
} else {
    echo "INFO: using paloDB::parseDSN() from $palodb_file\n";
}

$db_user = 'asterisk:u@1';
$db_pass = 'p@ss:w/o%rd%40#1';
$arrAMP = array(
    'AMPDBENGINE' => array('valor' => 'mysql'),
    'AMPDBUSER'   => array('valor' => $db_user),
    'AMPDBPASS'   => array('valor' => $db_pass),
    'AMPDBHOST'   => array('valor' => 'localhost'),
);
function check_dsn($label, $dsn) {
    global $db_user, $db_pass;
    $p = palodb_parse_dsn($dsn);
    check("$label: user round-trips", isset($p['username']) && $p['username'] === $db_user, var_export($p, true));
    check("$label: password round-trips", isset($p['password']) && $p['password'] === $db_pass, var_export($p, true));
    check("$label: host and database", isset($p['hostspec'], $p['database'])
        && $p['hostspec'] === 'localhost' && $p['database'] === 'asterisk', var_export($p, true));
}

check('SSO defines issabel_sso_dsn()', load_function($sso_file, 'issabel_sso_dsn'));
if (function_exists('issabel_sso_dsn')) {
    check_dsn('SSO DSN', issabel_sso_dsn('mysql', $db_user, $db_pass, 'localhost', 'asterisk'));
}
check('extensions_batch defines extensionsBatch_dsn()', load_function($batch_idx, 'extensionsBatch_dsn'));
if (function_exists('extensionsBatch_dsn')) {
    check_dsn('extensions_batch DSN', extensionsBatch_dsn($arrAMP, 'asterisk'));
}
check('qr_batch IssabelQRConfig defines buildDSN()', load_function($qr_file, 'buildDSN', 'qr_build_dsn'));
if (function_exists('qr_build_dsn')) {
    check_dsn('qr_batch DSN', qr_build_dsn($arrAMP, 'asterisk'));
}

// ---------------------------------------------------------------------------
// SSO helpers
// ---------------------------------------------------------------------------

foreach (array('issabel_sso_is_https', 'issabel_sso_session_cookie_params', 'issabel_sso_log_sanitize',
               'issabel_sso_unserialize_modules', 'issabel_sso_bootstrap_request') as $fn) {
    check("SSO defines $fn()", load_function($sso_file, $fn));
}

if (function_exists('issabel_sso_session_cookie_params') && function_exists('issabel_sso_is_https')) {
    $https = issabel_sso_is_https(array('HTTPS' => 'on', 'SERVER_PORT' => '443'));
    check('SSO detects HTTPS', $https === true);
    check('SSO detects plain HTTP', issabel_sso_is_https(array('HTTPS' => 'off', 'SERVER_PORT' => '80')) === false
        && issabel_sso_is_https(array()) === false);
    $p = issabel_sso_session_cookie_params(true);
    check('session cookie secure over HTTPS', !empty($p['secure']));
    check('session cookie not secure over HTTP', empty(issabel_sso_session_cookie_params(false)['secure']));
    check('session cookie httponly', !empty($p['httponly']));
    check('session cookie samesite=Lax', isset($p['samesite']) && $p['samesite'] === 'Lax');
    check('session cookie lifetime is a browser session (not 30 days)', isset($p['lifetime']) && $p['lifetime'] === 0);
    check('session cookie path /', isset($p['path']) && $p['path'] === '/');
}

if (function_exists('issabel_sso_log_sanitize')) {
    $s = issabel_sso_log_sanitize("1001\r\nFAKE: User admin logged in\x1b[31m\x00\te\xe2\x80\xa8x");
    check('audit sanitizer strips CR/LF', strpbrk($s, "\r\n") === false, var_export($s, true));
    check('audit sanitizer strips other control chars and U+2028', !preg_match('/[\x00-\x1F\x7F]|\xe2\x80\xa8/', $s), var_export($s, true));
    check('audit sanitizer keeps the text', strpos($s, 'FAKE: User admin logged in') !== false, var_export($s, true));
    check('audit sanitizer caps length', strlen(issabel_sso_log_sanitize(str_repeat('a', 5000), 256)) <= 259);
    check('audit sanitizer drops arrays', issabel_sso_log_sanitize(array('x' => 'y')) === '');
    check('audit sanitizer handles invalid UTF-8', strpbrk((string)issabel_sso_log_sanitize("a\xff\r\nb"), "\r\n") === false);
}

if (function_exists('issabel_sso_unserialize_modules')) {
    $mods = issabel_sso_unserialize_modules(serialize(array('core' => array('menuitems' => array('extensions' => 'Extensions')))));
    check('unserialize keeps module arrays', isset($mods['core']['menuitems']['extensions']));
    $mods = issabel_sso_unserialize_modules(serialize(array('evil' => new ArrayObject(array(1)))));
    check('unserialize never instantiates objects', !($mods['evil'] instanceof ArrayObject)
        && get_class($mods['evil']) === '__PHP_Incomplete_Class');
    check('unserialize of an object root yields an empty array', issabel_sso_unserialize_modules(serialize(new ArrayObject())) === array());
    check('unserialize of garbage yields an empty array', issabel_sso_unserialize_modules('not serialized') === array()
        && issabel_sso_unserialize_modules(null) === array());
}

if (function_exists('issabel_sso_bootstrap_request')) {
    $b = issabel_sso_bootstrap_request(array());
    check('bootstrap inputs for a page request', $b['restrict_mods'] === false && $b['skip_astman'] === false);
    $b = issabel_sso_bootstrap_request(array('handler' => 'reload'));
    check('bootstrap inputs for handler=reload', $b['restrict_mods'] === true && $b['skip_astman'] === false);
    $b = issabel_sso_bootstrap_request(array('handler' => 'file'));
    check('bootstrap inputs for other handlers skip astman', $b['restrict_mods'] === true && $b['skip_astman'] === true);
    $b = issabel_sso_bootstrap_request(array('restrictmods' => 'core/dashboard'));
    check('bootstrap inputs for restrictmods', $b['restrict_mods'] === array('core' => 0, 'dashboard' => 1));
    $b = issabel_sso_bootstrap_request(array('restrictmods' => array('x')));
    check('bootstrap inputs ignore a non-string restrictmods', $b['restrict_mods'] === false);
}

$sso_src = is_file($sso_file) ? file_get_contents($sso_file) : '';
check('SSO: every unserialize() refuses objects',
    preg_match_all('/\bunserialize\s*\(/', $sso_src) === preg_match_all('/allowed_classes/', $sso_src)
    && strpos($sso_src, "'allowed_classes' => false") !== false);
check('SSO: no 30-day session cookie', strpos($sso_src, '60 * 60 * 24 * 30') === false);
check('SSO: framework paths are not relative to the cwd', strpos($sso_src, '"../libs/') === false
    && strpos($sso_src, "'../") === false && strpos($sso_src, 'dirname(dirname(__FILE__))') !== false);
check('SSO: issabelPBX login bypassed before bootstrap is included',
    ($a = strpos($sso_src, "\$bootstrap_settings['issabelpbx_auth'] = false")) !== false
    && ($b = strpos($sso_src, "include_once(getenv('ISSABELPBX_CONF')")) !== false && $a < $b);
check('SSO: audit lines go through the sanitizer', preg_match_all('/writeLOG\("audit\.log", issabel_sso_log_sanitize\(/', $sso_src) == 2);
check('SSO: password fields are never logged', !preg_match("/'(confirm_)?password'\s*=>/", $sso_src));

// ---------------------------------------------------------------------------
// extensions_batch (D4): PJSIP rows
// ---------------------------------------------------------------------------

if (!function_exists('_tr')) {
    function _tr($s) { return $s; }
}

class StubDB {
    var $errMsg = '';
    var $queries = array();
    function genQuery($sql, $params = array()) { $this->queries[] = array($sql, $params); return true; }
    function getFirstRowQuery($sql, $assoc = false, $params = array()) { $this->queries[] = array($sql, $params); return array('n' => 0); }
    function fetchTable($sql, $assoc = false, $params = array()) { $this->queries[] = array($sql, $params); return array(); }
}
class StubAstman {
    var $puts = array();
    var $reloads = 0;
    function database_put($family, $key, $value) { $this->puts["$family/$key"] = $value; return true; }
    function database_del($family, $key) { return true; }
    function Reload() { $this->reloads++; return array('Response' => 'Success', 'Message' => 'Module Reloaded'); }
}

$cls = extract_decl($batch_cls, 'class', 'paloSantoExtensionsBatch');
check('extensions_batch class extracted', !is_null($cls));
if (!is_null($cls)) {
    eval($cls);
}

/* Conjunto de palabras clave que la GUI de issabelPBX guarda para un nuevo dispositivo pjsip: campos devinfo_* de la tecnología 'pjsip' de core
 * (issabelPBX core/functions.inc.php) + 'account' + 'callerid' añadidos por
 * core_devices_addsip($account, 'pjsip'). */
$gui_pjsip_keys = array('secret', 'dtmfmode', 'context', 'trustrpid', 'sendrpid', 'qualifyfreq',
    'transport', 'rtcp_mux', 'callgroup', 'pickupgroup', 'disallow', 'allow', 'dial', 'accountcode',
    'mailbox', 'deny', 'permit', 'ice_support', 'use_avpf', 'dtls_cert_file', 'dtls_private_key',
    'dtls_ca_file', 'dtls_setup', 'dtls_verify', 'media_encryption', 'message_context',
    'subscribe_context', 'allow_subscribe', 'stir_shaken', 'nat', 'max_contacts', 'remove_existing',
    'qualify_timeout', 'authenticate_qualify', 'direct_media', 'media_use_received_transport',
    'outbound_proxy', 'account', 'callerid');

function call_private($obj, $method, array $args) {
    $m = new ReflectionMethod($obj, $method);
    return $m->invokeArgs($obj, $args);
}

if (class_exists('paloSantoExtensionsBatch', false)) try {
    $amp = array('AMPBIN' => array('valor' => '/nonexistent'), 'DEVICE_SIP_NAT' => array('valor' => 'yes'));
    $db = new StubDB();
    $b = new paloSantoExtensionsBatch($db, array(), $amp);

    $row = array('line_number' => 2, 'name' => 'Front Desk', 'extension' => '1001', 'secret' => 'ab12cd34',
                 'tech' => 'SIP', 'transport' => 'ws,wss,udp', 'encryption' => 'yes');
    check("legacy 'sip' row accepted", $b->addExtension($row) === true, (string)$b->errMsg);
    check('legacy sip rows are counted as translated', method_exists($b, 'getNumSipTranslated') && $b->getNumSipTranslated() === 1);

    $p = new ReflectionProperty($b, '_batch');
    $batch = $p->getValue($b);
    $e = isset($batch['1001']) ? $batch['1001'] : array();
    check("legacy 'sip' tech stored as pjsip", isset($e['tech']) && $e['tech'] === 'pjsip', var_export($e, true));

    if (isset($e['tech'])) {
        $db->queries = array();
        call_private($b, '_updateTechDevices', array($e));
        $rows = array(); $flags = array(); $deletes = array();
        foreach ($db->queries as $q) {
            if (stripos($q[0], 'INSERT INTO sip') === 0) {
                // INSERT INTO sip (id, keyword, data, flags)
                $rows[$q[1][1]] = $q[1][2];
                $flags[] = $q[1][3];
            } elseif (stripos($q[0], 'DELETE FROM') === 0) {
                $deletes[] = $q[0];
            }
        }
        $got = array_keys($rows); sort($got);
        $want = $gui_pjsip_keys; sort($want);
        check('pjsip sip-table keywords are exactly the issabelPBX GUI set', $got === $want,
            'extra: '.implode(',', array_diff($got, $want)).' missing: '.implode(',', array_diff($want, $got)));
        check('pjsip dial keyword is PJSIP/<ext>', isset($rows['dial']) && $rows['dial'] === 'PJSIP/1001');
        check('pjsip mailbox like the GUI (<ext>)', isset($rows['mailbox']) && $rows['mailbox'] === '1001');
        check('pjsip max_contacts defaults to 1', isset($rows['max_contacts']) && $rows['max_contacts'] === '1');
        check('legacy chan_sip transport list mapped to a PJSIP transport', isset($rows['transport']) && $rows['transport'] === 'transport-ws');
        check('legacy chan_sip encryption=yes mapped to sdes', isset($rows['media_encryption']) && $rows['media_encryption'] === 'sdes');
        check('nat default from amportal.conf DEVICE_SIP_NAT', isset($rows['nat']) && $rows['nat'] === 'yes');
        check('callerid uses the display name', isset($rows['callerid']) && $rows['callerid'] === 'Front Desk <1001>');
        check('pjsip rows never use flags = 1 (skipped by issabelPBX)', !empty($flags) && min($flags) >= 2);
        check('previous sip and iax rows of the id are replaced', in_array('DELETE FROM sip WHERE id = ?', $deletes)
            && in_array('DELETE FROM iax WHERE id = ?', $deletes));

        $db->queries = array();
        call_private($b, '_updateDevices', array($e));
        $dev = end($db->queries);
        check("devices row written with tech 'pjsip'", isset($dev[1][0]) && $dev[1][0] === 'pjsip', var_export($dev, true));
        check('devices row dial PJSIP/<ext>', isset($dev[1][1]) && $dev[1][1] === 'PJSIP/1001', var_export($dev, true));

        $ast = new StubAstman();
        call_private($b, '_updateAsteriskDB', array($e, $ast));
        check('astdb DEVICE/<ext>/dial is PJSIP/<ext>', isset($ast->puts['DEVICE/1001/dial']) && $ast->puts['DEVICE/1001/dial'] === 'PJSIP/1001');
    }

    $b2 = new paloSantoExtensionsBatch($db, array(), $amp);
    check('pjsip row accepted', $b2->addExtension(array('name' => 'A', 'extension' => '1002', 'secret' => 'ab12cd34', 'tech' => 'pjsip', 'transport' => 'udp')));
    check('native pjsip rows are not counted as translated', method_exists($b2, 'getNumSipTranslated') && $b2->getNumSipTranslated() === 0);
    check('iax row accepted', $b2->addExtension(array('name' => 'B', 'extension' => '1003', 'secret' => 'ab12cd34', 'tech' => 'iax')));
    $batch2 = (new ReflectionProperty($b2, '_batch'))->getValue($b2);
    check('iax tech normalized to iax2 with IAX2/ dial', $batch2['1003']['tech'] === 'iax2'
        && call_private($b2, '_dialString', array($batch2['1003'])) === 'IAX2/1003');
    $b2rows = call_private($b2, '_buildTechProperties', array($batch2['1002']));
    check('pjsip transport value normalized', $b2rows['transport'] === 'transport-udp');
    check('unknown tech rejected with a clear message',
        $b2->addExtension(array('name' => 'C', 'extension' => '1004', 'secret' => 'ab12cd34', 'tech' => 'zap')) === false
        && strpos($b2->errMsg, 'pjsip') !== false, (string)$b2->errMsg);

    // CSV con una barra invertida al final de un secreto entre comillas: análisis RFC 4180 (escape '')
    $scratch = sys_get_temp_dir().'/pbx_sso_batch_test_'.getmypid();
    @mkdir($scratch, 0700);
    $csv = "$scratch/ext.csv";
    file_put_contents($csv, "\"Display Name\",\"User Extension\",\"Secret\",\"Tech\"\n\"Q\",\"1010\",\"ab12cd\\\",\"sip\"\n");
    $b3 = new paloSantoExtensionsBatch($db, array(), $amp);
    check('CSV with a trailing backslash in a secret loads', $b3->loadExtensionsCSV($csv) === true, (string)$b3->errMsg);
    $batch3 = (new ReflectionProperty($b3, '_batch'))->getValue($b3);
    check('CSV secret keeps its backslash', isset($batch3['1010']['secret']) && $batch3['1010']['secret'] === 'ab12cd\\',
        var_export($batch3, true));

    // Recarga: retrieve_conf desde AMPBIN, luego AMI Reload, luego need_reload=false
    file_put_contents("$scratch/retrieve_conf", "#!/bin/sh\nexit 0\n");
    chmod("$scratch/retrieve_conf", 0700);
    $db4 = new StubDB();
    $b4 = new paloSantoExtensionsBatch($db4, array(), array('AMPBIN' => array('valor' => $scratch)));
    $ast = new StubAstman();
    $ok = call_private($b4, '_recargarAsterisk', array($ast));
    $last = end($db4->queries);
    check('reload succeeds through retrieve_conf + AMI Reload', $ok === true && $ast->reloads === 1, (string)$b4->errMsg);
    check('reload clears need_reload', isset($last[0]) && strpos($last[0], "value = 'false'") !== false);

    file_put_contents("$scratch/retrieve_conf", "#!/bin/sh\nexit 3\n");
    $db4->queries = array();
    $ast = new StubAstman();
    $ok = call_private($b4, '_recargarAsterisk', array($ast));
    $last = end($db4->queries);
    check('failed retrieve_conf reports an error and does not reload', $ok === false && $ast->reloads === 0 && $b4->errMsg != '');
    check('failed retrieve_conf sets need_reload', isset($last[0]) && strpos($last[0], "value = 'true'") !== false);

    @unlink("$scratch/retrieve_conf");
    @unlink($csv);
    @rmdir($scratch);
} catch (Throwable $ex) {
    check('extensions_batch checks ran to completion', false, get_class($ex).': '.$ex->getMessage());
    if (isset($scratch)) {
        @unlink("$scratch/retrieve_conf");
        @unlink("$scratch/ext.csv");
        @rmdir($scratch);
    }
}

$cls_src = is_file($batch_cls) ? file_get_contents($batch_cls) : '';
check("extensions_batch: no 'SIP/' dial strings", strpos($cls_src, "'SIP/'") === false);
check('extensions_batch: PRE_RELOAD/POST_RELOAD/bounce_op.sh not executed',
    !preg_match('/_amportal\[["\'](PRE|POST)_RELOAD["\']\]/', $cls_src)
    && strpos($cls_src, "'/bounce_op.sh'") === false);
check('extensions_batch: every fgetcsv() passes $escape',
    preg_match_all('/fgetcsv\(/', $cls_src) > 0
    && preg_match_all('/fgetcsv\(/', $cls_src) === preg_match_all("/fgetcsv\([^;]*,\s*'\"',\s*''\)/", $cls_src));

$ul_src = is_file($ul_file) ? file_get_contents($ul_file) : '';
check('userlist: $_POST[extension] read only when set', strpos($ul_src, "(trim(\$_POST['extension']) == '')") === false
    && strpos($ul_src, "isset(\$_POST['extension'])") !== false);

if (!empty($php_messages)) {
    check('no PHP warnings/notices/deprecations', false, implode("\n  ", array_unique($php_messages)));
} else {
    check('no PHP warnings/notices/deprecations', true);
}

if ($failures > 0) {
    echo "$failures FAILED\n";
    exit(1);
}
echo "ALL PASSED\n";
// Acceso directo a issabelPBX deshabilitado (Security -> Advanced settings) y sin
// sesión de Issabel: config.php solía volver a leer display de la petición, por lo que el
// login independiente de issabelPBX seguía funcionando (verificado en un servidor real). El
// archivo SSO ahora redirige al login de Issabel y se detiene.
$sso = file_get_contents($sso_file);
check('SSO: without session and without direct access, redirect to the Issabel login and exit',
    preg_match("/allow_direct_access !== '1'\)\s*\{[^}]*header\('Location: \/index\.php'\);\s*exit;/s", $sso) === 1);
check('SSO: the ineffective $display=noaccess assignment is gone', strpos($sso, "\$display='noaccess'") === FALSE);

exit(0);
