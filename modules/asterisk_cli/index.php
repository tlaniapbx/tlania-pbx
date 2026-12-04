<?php
require_once "libs/paloSantoForm.class.php";
require_once "libs/paloSantoACL.class.php";

function _moduleContent(&$smarty, $module_name)
{
    //include module files
    require_once "modules/$module_name/configs/default.conf.php";
    require_once "modules/$module_name/libs/paloSantoAsteriskCli.class.php";

	load_language_module($module_name);

    //global variables
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de la carpeta de plantillas personalizadas
    $base_dir = dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir = (isset($arrConf['templates_dir'])) ? $arrConf['templates_dir'] : 'themes';
    $local_templates_dir = "$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    $user = isset($_SESSION['tlania_user']) ? $_SESSION['tlania_user'] : '';
    $pDBACL = new paloDB($arrConf['tlania_dsn']['acl']); // paloACL lo recibe por referencia
    $pACL = new paloACL($pDBACL);
    if ($user == '' || !$pACL->isUserAdministratorGroup($user)) {
        $smarty->assign("mb_title", _tr("ERROR"));
        $smarty->assign("mb_message", _tr("Only administrators can use the Asterisk CLI"));
        return '';
    }

    $txtCommand = (isset($_POST['txtCommand']) && is_string($_POST['txtCommand'])) ? trim($_POST['txtCommand']) : '';
    $cleanedCommand = paloSantoAsteriskCli::normalize($txtCommand);

    $oForm = new paloForm($smarty, array());
    $smarty->assign(array(
        'asterisk'  =>  _tr('Asterisk CLI'),
        'command'   =>  _tr('Command'),
        'txtCommand'=>  htmlspecialchars($cleanedCommand),
        'execute'   =>  _tr('Execute'),
        'icon'      =>  "modules/$module_name/images/pbx_tools_asterisk_cli.png",
    ));

    $result = "";
    if (!empty($txtCommand)) {
    	$output = $retval = NULL;
        $ipaddr = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        // Solo se ejecutan comandos de solo lectura de la lista permitida
        if (!paloSantoAsteriskCli::isAllowed($txtCommand)) {
            // Se eliminan los caracteres de control para que no se pueda falsificar la línea de auditoría
            $logCommand = preg_replace('/[^\x20-\x7E]/', '?', $cleanedCommand);
            writeLOG("audit.log", sprintf('ASTCLI %s Command denied: %s from %s.',$user,escapeshellarg($logCommand),$ipaddr));
            $result = htmlspecialchars(_tr('Command denied: only read-only commands starting with one of these prefixes are allowed').': '.
                implode(', ', paloSantoAsteriskCli::allowedPrefixes()));
        } else {
            // -n (sin colores) no aplica en modo remoto: Asterisk 24 lo avisa en stderr (php-fpm.log)
            exec("/usr/sbin/asterisk -rx ".escapeshellarg($cleanedCommand), $output, $retval);
            writeLOG("audit.log", sprintf('ASTCLI %s: %s from %s.',$user,escapeshellarg($cleanedCommand),$ipaddr));
            $result = implode("\n", array_map('htmlspecialchars', $output));
        }
    }
    if ($result == "") $result = "&nbsp;";
    $smarty->assign("RESPUESTA_SHELL", $result);

    return $oForm->fetchForm("$local_templates_dir/new.tpl", _tr('Asterisk-Cli'), $_POST);
}
?>
