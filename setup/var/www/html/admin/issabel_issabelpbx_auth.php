<?php
// This file should be part of issabel-pbx module verison 5, only file needed to wrap issabelPBX
// It will override standalone issabelPBX authentication/authorization using issabel one instead
//
// It is loaded by issabelPBX admin/config.php before anything else (config.php:6-7), so it
// runs before config.php has parsed the request and before bootstrap.php. When an Issabel
// web session exists, it bootstraps issabelPBX itself (with issabelPBX's own login bypassed,
// the Issabel session being the authenticator) and builds $_SESSION['AMP_user'] from the
// Issabel ACL.

require_once(dirname(__FILE__) . '/libraries/ampuser.class.php'); // must come first if we are loading the object from existing session

/**
 * TRUE when the current request arrived over HTTPS.
 */
function issabel_sso_is_https(array $server)
{
    if (isset($server['HTTPS']) && $server['HTTPS'] !== '' && strtolower((string)$server['HTTPS']) !== 'off') {
        return true;
    }
    return isset($server['SERVER_PORT']) && (string)$server['SERVER_PORT'] === '443';
}

/**
 * Cookie parameters for the shared "issabelSession" session. Lifetime 0 (browser session)
 * matches the Issabel framework login, which keeps the php.ini defaults.
 */
function issabel_sso_session_cookie_params($https)
{
    return array(
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => (bool)$https,
        'httponly' => true,
        'samesite' => 'Lax',
    );
}

/**
 * Make an untrusted value safe for a single audit.log line: non-scalars are dropped,
 * control characters (CR, LF, TAB, ESC, ...) and Unicode line separators become a space,
 * and the result is capped to $maxlen bytes.
 */
function issabel_sso_log_sanitize($value, $maxlen = 256)
{
    if (is_bool($value)) {
        $value = $value ? '1' : '0';
    }
    if (!is_scalar($value)) {
        return '';
    }
    $value = (string)$value;
    $clean = preg_replace('/[\p{Cc}\x{2028}\x{2029}]+/u', ' ', $value);
    if ($clean === null) {
        // Not valid UTF-8: fall back to a byte-wise strip
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
    }
    if (strlen($clean) > $maxlen) {
        $clean = (function_exists('mb_strcut') ? mb_strcut($clean, 0, $maxlen, 'UTF-8') : substr($clean, 0, $maxlen)).'...';
    }
    return $clean;
}

/**
 * Decode the issabelPBX module_xml 'mod_serialized' blob. No objects are ever instantiated;
 * anything that is not a serialized array yields an empty array.
 */
function issabel_sso_unserialize_modules($data)
{
    if (!is_string($data) || $data === '') {
        return array();
    }
    $modules = @unserialize($data, array('allowed_classes' => false));
    return is_array($modules) ? $modules : array();
}

/**
 * paloDB DSN for the issabelPBX database. paloDB::parseDSN() rawurldecode()s user and
 * password, so both are rawurlencode()d here (passwords may contain @ : / %).
 */
function issabel_sso_dsn($engine, $user, $pass, $host, $dbname)
{
    return $engine.'://'.rawurlencode((string)$user).':'.rawurlencode((string)$pass).'@'.$host.'/'.$dbname;
}

/**
 * The bootstrap inputs that issabelPBX config.php derives from the request before it
 * includes bootstrap.php ($restrict_mods and $bootstrap_settings['skip_astman']). This file
 * includes bootstrap.php earlier than config.php does, so it must hand bootstrap the same
 * values config.php would.
 */
function issabel_sso_bootstrap_request(array $request)
{
    $restrictmods = (isset($request['restrictmods']) && is_string($request['restrictmods'])) ? $request['restrictmods'] : '';
    // same truthiness as issabelPBX config.php ("0" means no restriction)
    $restrict_mods = $restrictmods ? array_flip(explode('/', $restrictmods)) : false;
    $skip_astman = isset($request['skip_astman']) ? $request['skip_astman'] : false;
    if (isset($request['handler'])) {
        if ($restrict_mods === false) {
            $restrict_mods = true;
        }
        if (!in_array($request['handler'], array('api', 'reload'), true) && $skip_astman === false) {
            $skip_astman = true;
        }
    }
    return array('restrict_mods' => $restrict_mods, 'skip_astman' => $skip_astman);
}

$issabel_web_root = dirname(dirname(__FILE__)).'/';
$issabel_sso_https = issabel_sso_is_https($_SERVER);
$allow_direct_access = '';

if (!isset($_SESSION)) {
    //start a session if we need one
    session_set_cookie_params(issabel_sso_session_cookie_params($issabel_sso_https));
    session_name("issabelSession");
    session_start();
}
$user = (isset($_SESSION['issabel_user']) && is_string($_SESSION['issabel_user'])) ? $_SESSION['issabel_user'] : '';

$issabel_framework_present = is_file($issabel_web_root.'libs/misc.lib.php');

if ($issabel_framework_present) {

    require_once $issabel_web_root.'libs/misc.lib.php';
    require_once $issabel_web_root.'configs/default.conf.php';
    require_once $issabel_web_root.'libs/paloSantoDB.class.php';
    require_once $issabel_web_root.'libs/paloSantoACL.class.php';

    if($user!='') {
        $mylang = array('en'=>'en_US','es'=>'es_ES','br'=>'pt_BR');
        $lang = get_language($issabel_web_root);
        $finallang = isset($mylang[$lang])?$mylang[$lang]:$lang."_".strtoupper($lang);
        setcookie("lang", $finallang, array('secure' => $issabel_sso_https, 'samesite' => 'Lax'));
        // issabelPBX set_language() reads the cookie in this same request
        $_COOKIE['lang'] = $finallang;
    }

    $pDBsq = new paloDB($arrConf['issabel_dsn']['acl']);
    if (!empty($pDBsq->errMsg)) {
        return "ERROR DE DB: $pDBsq->errMsg <br>";
    }
    $pACL = new paloACL($pDBsq);
    if (!empty($pACL->errMsg)) {
        return "ERROR DE ACL: $pACL->errMsg <br>";
    }

    $pDBSettings = new paloDB($arrConf['issabel_dsn']["settings"]);

    $allow_direct_access =  get_key_settings($pDBSettings,"activatedIssabelPBX");

}

// If its called from inside an iframe or it is an ajax request from config.php
// an issabel-framework is installed, authenticate using issabel users instead of issabelpbx
//
if($issabel_framework_present && $user!='') {

    //    ( $_SERVER['HTTP_SEC_FETCH_DEST'] <> 'document' || ( preg_match("/admin\/config.php/",$_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_SEC_FETCH_SITE'] == 'same-origin') ))
    $allow_direct_access = '1';

    // Hand bootstrap.php what config.php would (it has not parsed the request yet) and skip
    // issabelPBX's own login (gui_auth.php): the Issabel session authenticates this request.
    $issabel_sso_boot = issabel_sso_bootstrap_request($_REQUEST);
    $restrict_mods = $issabel_sso_boot['restrict_mods'];
    $bootstrap_settings['skip_astman'] = $issabel_sso_boot['skip_astman'];
    $bootstrap_settings['issabelpbx_auth'] = false;

    if (!@include_once(getenv('ISSABELPBX_CONF') ? getenv('ISSABELPBX_CONF') : '/etc/issabelpbx.conf')) {
        include_once('/etc/asterisk/issabelpbx.conf');
    }

    $pDB = new paloDB(issabel_sso_dsn(
        isset($amp_conf['AMPDBENGINE']) ? $amp_conf['AMPDBENGINE'] : 'mysql',
        isset($amp_conf['AMPDBUSER']) ? $amp_conf['AMPDBUSER'] : '',
        isset($amp_conf['AMPDBPASS']) ? $amp_conf['AMPDBPASS'] : '',
        isset($amp_conf['AMPDBHOST']) ? $amp_conf['AMPDBHOST'] : 'localhost',
        !empty($amp_conf['AMPDBNAME']) ? $amp_conf['AMPDBNAME'] : 'asterisk'));

    $allprivs    = array();
    $id_resource = $pACL->getIdResource('pbxadmin');
    $id_group    = $pACL->getIdGroup('administrator');
    if($id_group === false) { $id_group=1; }
    $privs       = $pACL->getModulePrivileges('pbxadmin');

    if (is_array($privs)) {
        foreach($privs as $idx=>$priv) {
            $allprivs[]=$priv['privilege'];
        }
    }

    $username = "admin"; // no matter the user, login as admin, we will set permissions down bellow
    $amp_conf['AUTHTYPE']='none'; // so it does not show the logout button in menu
    $amp_conf['SHOWLANGUAGE']=false; // so it does not show lanuage selection in menu
    unset($no_auth);

    if (!defined('ISSABELPBX_IS_AUTH')) {
        define('ISSABELPBX_IS_AUTH', 'TRUE');
    }

    $_SESSION['AMP_user'] = new ampuser($username);
    $_SESSION['AMP_user']->clearSections();

    $query = "SELECT `data` FROM `module_xml` WHERE `id` = 'mod_serialized'";
    $module_serialized = $pDB->getFirstRowQuery($query, false, array());
    $unserialized = issabel_sso_unserialize_modules(is_array($module_serialized) && isset($module_serialized[0]) ? $module_serialized[0] : null);

    // special issabelPBX section, not in modules.xml, needed for reload bar and also device type selection on extensions section
    $adddevice = array('menuitems'=>array('999'=>'Add Devices'),'embedcategory'=>'dummy');
    $unserialized['999']=$adddevice;
    $reloadbar = array('menuitems'=>array('99'=>'Apply Changes'),'embedcategory'=>'dummy');
    $unserialized['99']=$reloadbar;

    // We do not want to show ampusers section when loaded from issabel framework
    unset($unserialized['ampusers']);
    unset($unserialized['core']['menuitems']['ampusers']);
    $unserialized['core']['menuitems']['modules1']='Module Admin';

    $noadmin=0;

    foreach($unserialized as $modulekey=>$moduledata) {
        if(is_array($moduledata) && isset($moduledata['embedcategory']) && isset($moduledata['menuitems']) && is_array($moduledata['menuitems'])) {
            foreach($moduledata['menuitems'] as $urlkey=>$name) {

                // if module does not exists as privilege, insert it and grant administrator access
                if (!in_array($urlkey,$allprivs)) {
                    $pACL->createModulePrivilege($id_resource, $urlkey, $name);
                    $id_privilege  = $pACL->getIdModulePrivilege($id_resource,$urlkey);
                    $bExito        = $pACL->grantModulePrivilege2Group($id_privilege, $id_group);
                }

                if (!$pACL->hasModulePrivilege($user, 'pbxadmin', $urlkey)) {
                    $noadmin=1;
                    continue;
                }

                $_SESSION['AMP_user']->allowSection($urlkey);
            }
        }
    }

    set_language();

    // Audit: one sanitized line per action. Only the fields below are logged, never
    // passwords or secrets.
    $issabel_sso_logfields = array(
        'extension'       => 'extension=',
        'routename'       => 'route=',
        'trunk_name'      => 'trunk=',
        'account'         => '',
        'displayname'     => 'Display Name=',
        'name'            => 'Name=',
        'extdisplay'      => '',
        'announcement_id' => 'Announcement ID=',
        'cid_id'          => 'Set CID ID=',
        'qlog_id'         => 'Queue Log ID=',
        'description'     => 'Desc=',
        'fc_description'  => 'Desc=',
        'destdial'        => 'Dial=',
        'callbacknum'     => 'Dial=',
        'tech'            => 'TECH=',
        'customcontext'   => 'COS=',
    );

    $logMSG = "issabelPBX ";
    foreach (array('display', 'action') as $k) {
        if (isset($_POST[$k])) {
            $logMSG .= issabel_sso_log_sanitize($_POST[$k])." ";
        }
    }
    foreach ($issabel_sso_logfields as $k => $label) {
        if ($k == 'extdisplay' && isset($_POST['extension'])) {
            continue;
        }
        if (isset($_POST[$k])) {
            $logMSG .= $label.issabel_sso_log_sanitize($_POST[$k])." ";
        }
    }

    $log_user = issabel_sso_log_sanitize($user, 64);
    $ipaddr = issabel_sso_log_sanitize(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '', 64);

    if(isset($_POST['action'])) {
        writeLOG("audit.log", issabel_sso_log_sanitize("PBX $log_user: User $log_user performed an action [".trim($logMSG)."] from $ipaddr.", 2048));
    }

    if(isset($_POST['handler']) && $_POST['handler']==='reload') {
        writeLOG("audit.log", issabel_sso_log_sanitize("PBX $log_user: User $log_user applied changes from $ipaddr.", 2048));
    }
} else {
    // No Issabel session: with direct access disabled (Security -> Advanced
    // settings) only the Issabel login leads to issabelPBX. Setting $display
    // was not enough: config.php re-reads it from the request, so the
    // standalone issabelPBX login kept working.
    if ($issabel_framework_present && (string)$allow_direct_access !== '1') {
        header('Location: /index.php');
        exit;
    }
}
