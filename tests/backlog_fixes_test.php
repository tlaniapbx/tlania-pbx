<?php
/*
 * Regression tests for deferred backlog fixes (pbx-el10.md "Deferred fixes"):
 *  - N52 monitoring: caller-controlled grid cells (uniqueid, source, destination)
 *    are HTML-escaped before they reach the DataTables grid (stored XSS).
 *  - N51 extensions_batch: IAX2 rows never use flags = 1 (issabelPBX core skips
 *    `flags <> 1` rows when it generates iax_additional.conf, so the first keyword
 *    was lost), on insert and on update.
 *  - extensions_batch download: cells with quotes or commas are RFC 4180
 *    quoted, so the file uploads back unchanged.
 *  - N59 extensions_batch: "Delete All" also removes the deleted extensions'
 *    mailboxes from voicemail.conf, keeping every other line.
 *
 * Functions and classes are extracted with token_get_all() and evaluated with stubs,
 * so no Issabel/issabelPBX installation, database or Asterisk is needed.
 *
 * Usage: php -d error_reporting=-1 tests/backlog_fixes_test.php
 *        PBX_ROOT=<other checkout> php tests/backlog_fixes_test.php   (test another tree)
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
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

/* Source of the declaration "<keyword> NAME ... { ... }" (function or class) in $file. */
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
// N52 monitoring grid escaping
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

// Existing behavior sharing the row code: formatCallRecordingTuple keeps raw values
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
    var $existing = 0;     // COUNT(*) returned for "row exists" lookups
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
    check('N51: new IAX2 rows never use flags = 1 (skipped by issabelPBX)', !empty($flags) && min($flags) >= 2,
        'flags: '.implode(',', $flags));
    check('N51: IAX2 flags are distinct', count(array_unique($flags)) === count($flags));
    check('IAX2 batch still writes every keyword of the batch set', $keys === $want);

    // N51: IAX2 update of existing rows also moves them off flags = 1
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

    // N59: Delete All removes the deleted extensions' mailboxes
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

    // Existing behavior sharing the voicemail line filter: batch import replaces
    // the imported extensions' mailboxes and keeps the rest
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

    /* Re-importing an existing PJSIP device: a setting the CSV does not carry
     * keeps the stored value (it used to fall back to the default, losing
     * what was set in the GUI); a CSV value still wins; stale chan_sip
     * keywords are still dropped. */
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

/* extensions_batch download: RFC 4180 quoting, read back by fgetcsv as loadExtensionsCSV() does */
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

/* extensions_batch: the iax UPDATE compares the id as text (a numeric bind
 * fails in MariaDB strict mode once the table holds IAX trunk rows) */
$bsrc = file_get_contents($batch_cls);
check('extensions_batch iax UPDATE compares the id as text',
    strpos($bsrc, 'UPDATE iax SET data = ?, flags = ? WHERE id = CAST(? AS CHAR) AND keyword = ?') !== false);

/* qr_batch: the IP select is closed (a second <select> opened a nested select;
 * found by the browser crawl on the real server) */
$qtpl = file_get_contents($repo.'/modules/qr_batch/themes/default/qrbatch.tpl');
check('qr_batch template: every <select> is closed', substr_count($qtpl, '<select') === substr_count($qtpl, '</select>'));

check('no PHP warnings/notices/deprecations', empty($php_messages), implode("\n  ", array_unique($php_messages)));

if ($failures > 0) {
    echo "$failures FAILED\n";
    exit(1);
}
echo "ALL PASSED\n";
exit(0);
