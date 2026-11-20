<?php
// Este archivo debería ser parte del módulo issabel-pbx versión 5, el único archivo necesario para envolver issabelPBX
// Sobrescribirá la autenticación/autorización independiente de issabelPBX usando la de issabel en su lugar
//
// Es cargado por admin/config.php de issabelPBX antes que nada (config.php:6-7), por lo que
// se ejecuta antes de que config.php haya analizado la petición y antes de bootstrap.php. Cuando existe una
// sesión web de Issabel, arranca issabelPBX por sí mismo (con el login propio de issabelPBX omitido,
// siendo la sesión de Issabel el autenticador) y construye $_SESSION['AMP_user'] a partir del
// ACL de Issabel.

require_once(dirname(__FILE__) . '/libraries/ampuser.class.php'); // debe ir primero si cargamos el objeto desde una sesión existente

/**
 * TRUE cuando la petición actual llegó por HTTPS.
 */
function issabel_sso_is_https(array $server)
{
    if (isset($server['HTTPS']) && $server['HTTPS'] !== '' && strtolower((string)$server['HTTPS']) !== 'off') {
        return true;
    }
    return isset($server['SERVER_PORT']) && (string)$server['SERVER_PORT'] === '443';
}

/**
 * Parámetros de la cookie de la sesión compartida "issabelSession". Lifetime 0 (sesión del navegador)
 * coincide con el login del framework Issabel, que mantiene los valores por defecto de php.ini.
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
 * Hace que un valor no confiable sea seguro para una sola línea de audit.log: se descartan los no escalares,
 * los caracteres de control (CR, LF, TAB, ESC, ...) y los separadores de línea Unicode pasan a ser un espacio,
 * y el resultado se limita a $maxlen bytes.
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
        // No es UTF-8 válido: recurrir a un recorte byte a byte
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
    }
    if (strlen($clean) > $maxlen) {
        $clean = (function_exists('mb_strcut') ? mb_strcut($clean, 0, $maxlen, 'UTF-8') : substr($clean, 0, $maxlen)).'...';
    }
    return $clean;
}

/**
 * Decodifica el blob 'mod_serialized' de module_xml de issabelPBX. Nunca se instancia ningún objeto;
 * cualquier cosa que no sea un arreglo serializado produce un arreglo vacío.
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
 * DSN de paloDB para la base de datos de issabelPBX. paloDB::parseDSN() decodifica con rawurldecode() usuario y
 * contraseña, por lo que aquí ambos se codifican con rawurlencode() (las contraseñas pueden contener @ : / %).
 */
function issabel_sso_dsn($engine, $user, $pass, $host, $dbname)
{
    return $engine.'://'.rawurlencode((string)$user).':'.rawurlencode((string)$pass).'@'.$host.'/'.$dbname;
}

/**
 * Las entradas de bootstrap que config.php de issabelPBX deriva de la petición antes de
 * incluir bootstrap.php ($restrict_mods y $bootstrap_settings['skip_astman']). Este archivo
 * incluye bootstrap.php antes de lo que lo hace config.php, por lo que debe entregarle a bootstrap los mismos
 * valores que entregaría config.php.
 */
function issabel_sso_bootstrap_request(array $request)
{
    $restrictmods = (isset($request['restrictmods']) && is_string($request['restrictmods'])) ? $request['restrictmods'] : '';
    // misma veracidad que config.php de issabelPBX ("0" significa sin restricción)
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
    //iniciar una sesión si hace falta una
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
        // set_language() de issabelPBX lee la cookie en esta misma petición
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

// Si se llama desde dentro de un iframe o es una petición ajax desde config.php
// y issabel-framework está instalado, autenticar con los usuarios de issabel en lugar de los de issabelpbx
//
if($issabel_framework_present && $user!='') {

    //    ( $_SERVER['HTTP_SEC_FETCH_DEST'] <> 'document' || ( preg_match("/admin\/config.php/",$_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_SEC_FETCH_SITE'] == 'same-origin') ))
    $allow_direct_access = '1';

    // Entregar a bootstrap.php lo que haría config.php (todavía no ha analizado la petición) y omitir
    // el login propio de issabelPBX (gui_auth.php): la sesión de Issabel autentica esta petición.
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

    $username = "admin"; // sin importar el usuario, entrar como admin; los permisos se establecen más abajo
    $amp_conf['AUTHTYPE']='none'; // para que no muestre el botón de cierre de sesión en el menú
    $amp_conf['SHOWLANGUAGE']=false; // para que no muestre la selección de idioma en el menú
    unset($no_auth);

    if (!defined('ISSABELPBX_IS_AUTH')) {
        define('ISSABELPBX_IS_AUTH', 'TRUE');
    }

    $_SESSION['AMP_user'] = new ampuser($username);
    $_SESSION['AMP_user']->clearSections();

    $query = "SELECT `data` FROM `module_xml` WHERE `id` = 'mod_serialized'";
    $module_serialized = $pDB->getFirstRowQuery($query, false, array());
    $unserialized = issabel_sso_unserialize_modules(is_array($module_serialized) && isset($module_serialized[0]) ? $module_serialized[0] : null);

    // sección especial de issabelPBX, no está en modules.xml, necesaria para la barra de recarga y también para la selección del tipo de dispositivo en la sección de extensiones
    $adddevice = array('menuitems'=>array('999'=>'Add Devices'),'embedcategory'=>'dummy');
    $unserialized['999']=$adddevice;
    $reloadbar = array('menuitems'=>array('99'=>'Apply Changes'),'embedcategory'=>'dummy');
    $unserialized['99']=$reloadbar;

    // No queremos mostrar la sección ampusers cuando se carga desde el framework de issabel
    unset($unserialized['ampusers']);
    unset($unserialized['core']['menuitems']['ampusers']);
    $unserialized['core']['menuitems']['modules1']='Module Admin';

    $noadmin=0;

    foreach($unserialized as $modulekey=>$moduledata) {
        if(is_array($moduledata) && isset($moduledata['embedcategory']) && isset($moduledata['menuitems']) && is_array($moduledata['menuitems'])) {
            foreach($moduledata['menuitems'] as $urlkey=>$name) {

                // si el módulo no existe como privilegio, insertarlo y otorgar acceso de administrador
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

    // Auditoría: una línea sanitizada por acción. Solo se registran los campos de abajo, nunca
    // contraseñas ni secretos.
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
    // Sin sesión de Issabel: con el acceso directo deshabilitado (Security -> Advanced
    // settings) solo el login de Issabel conduce a issabelPBX. Establecer $display
    // no bastaba: config.php lo vuelve a leer de la petición, por lo que el
    // login independiente de issabelPBX seguía funcionando.
    if ($issabel_framework_present && (string)$allow_direct_access !== '1') {
        header('Location: /index.php');
        exit;
    }
}
