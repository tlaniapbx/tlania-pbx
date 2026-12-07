<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-19.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 1.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2006 Palosanto Solutions S. A.                         |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an "AS IS"  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
  $Id: index.php, Wed 28 Apr 2021 10:16:09 AM EDT, nicolas@issabel.com
*/
function _moduleContent(&$smarty, $module_name)
{
    require_once "modules/$module_name/configs/default.conf.php";
    require_once "modules/$module_name/libs/paloSantoExtensionsBatch.class.php";
	
    load_language_module($module_name);
    
    //global variables
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de la carpeta de plantillas personalizadas
    $base_dir = dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir = (isset($arrConf['templates_dir'])) ? $arrConf['templates_dir'] : 'themes';
    $local_templates_dir = "$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    switch (getParameter('action')) {
    case 'csvdownload':
        return download_csv($smarty);
    default:
        return display_form($smarty, $module_name, $local_templates_dir);
    }
}

function display_form($smarty, $module_name, $local_templates_dir)
{
    require_once "libs/paloSantoForm.class.php";

	if (getParameter('csvupload') != '') {
		upload_csv($smarty, $module_name);
	}
    if (getParameter('delete_all') != '') {
    	delete_extensions($smarty, $module_name);
    }
    
    $smarty->assign(array(
        'MODULE_NAME'       =>  $module_name,
        'LABEL_FILE'        =>  _tr("File"),
        'LABEL_UPLOAD'      =>  _tr('Save'),
        'LABEL_DOWNLOAD'    =>  _tr("Download Extensions"),
        'LABEL_DELETE'      =>  _tr('Delete All Extensions'),
        'CONFIRM_DELETE'    =>  _tr("Are you really sure you want to delete all the extensions in this server?"),
        'HeaderFile'        =>  _tr("Header File Extensions Batch"),
        'AboutUpdate'       =>  _tr("About Update Extensions Batch"),
    ));
    
    $oForm = new paloForm($smarty, array());
    return $oForm->fetchForm("$local_templates_dir/extension.tpl", _tr('Extensions Batch'), $_POST);
}

function download_csv($smarty)
{
    header('Cache-Control: private');
    header('Pragma: cache');
    header('Content-Type: text/csv; charset=utf-8; header=present');
    header('Content-disposition: attachment; filename=extensions.csv');

    $pLoadExtension = build_extensionsBatch($smarty);
    if (is_null($pLoadExtension)) {
        print _tr('Error when connecting to database');
        return;
    }
    $r = $pLoadExtension->queryExtensions();
    
    if (!is_array($r)) {
        print $pLoadExtension->errMsg;
        return;
    }
    
    $keyOrder = $pLoadExtension->getFieldTitles();
    print extensionsBatchCsvLine($keyOrder);
    
    
    foreach ($r as $tupla) {

        $t = array();
        foreach (array_keys($keyOrder) as $k)
            $t[] = isset($tupla[$k]) 
                ? $tupla[$k] 
                : (isset($tupla['parameters'][$k]) ? $tupla['parameters'][$k] 
                : (isset($tupla['parameters'][key_dictionary($k)]) ? $tupla['parameters'][key_dictionary($k)] : ''));
        print extensionsBatchCsvLine($t);
    }
}

/* Una fila de la descarga, leída de vuelta por loadExtensionsCSV() (fgetcsv, sin
 * carácter de escape): cada celda entre comillas con las comillas internas duplicadas (RFC 4180),
 * de modo que un caller ID o un secreto con comilla o coma sobrevive al viaje de ida y vuelta.
 * Sin prefijo de fórmula: cambiaría el valor al subirlo. */
function extensionsBatchCsvLine($cells)
{
    $out = array();
    foreach ($cells as $v) $out[] = '"'.str_replace('"', '""', (string)$v).'"';
    return implode(',', $out)."\n";
}

function key_dictionary($key) {
  $dict = array (
     "icesupport"     => "ice_support",
     "dtlsverify"     => "dtls_verify",
     "dtlssetup"      => "dtls_setup",
     "dtlscertfile"   => "dtls_cert_file",
     "dtlsprivatekey" => "dtls_private_key",
     "dtlscafile"     => "dtls_ca_file",
     "avpf"           => "use_avpf",
     "encryption"     => "media_encryption"
  );

  return isset($dict[$key])?$dict[$key]:$key;
}

function delete_extensions($smarty, $module_name)
{
    $pLoadExtension = build_extensionsBatch($smarty);
    if (is_null($pLoadExtension)) return;
    $r = $pLoadExtension->deleteExtensions();
    if ($r) {
        $smarty->assign("mb_type", 'success');
        $smarty->assign("mb_title", _tr('Message'));
        $smarty->assign("mb_message", _tr('All extensions deletes'));
    } else {
        $smarty->assign("mb_title", _tr('Error'));
        $smarty->assign("mb_message", _tr('Could not delete the database').': '.$pLoadExtension->errMsg);
    }
}

function upload_csv($smarty, $module_name)
{
    if (!isset($_FILES['csvfile']['name']) || !is_string($_FILES['csvfile']['name']) ||
        !preg_match('/\.csv$/', $_FILES['csvfile']['name'])) {
        $smarty->assign("mb_title", _tr('Validation Error'));
        $smarty->assign("mb_message", _tr('Invalid file extension.- It must be csv'));
        return;
    }
    if (!is_uploaded_file($_FILES['csvfile']['tmp_name'])) {
        $smarty->assign("mb_title", _tr('Error'));
        $smarty->assign("mb_message", _tr('Possible file upload attack. Filename') ." :". $_FILES['csvfile']['name']);
        return;
    }

    $pLoadExtension = build_extensionsBatch($smarty);
    if (is_null($pLoadExtension)) return;
    if (!$pLoadExtension->loadExtensionsCSV($_FILES['csvfile']['tmp_name'])) {
        $smarty->assign("mb_title", _tr('Error'));
        $smarty->assign("mb_message", $pLoadExtension->errMsg);
        return;
    }
    if (!$pLoadExtension->applyExtensions()) {
        $smarty->assign("mb_title", _tr('Error'));
        $smarty->assign("mb_message", $pLoadExtension->errMsg);
        return;
    }
    $msg = _tr('Total extension updated').": ".$pLoadExtension->getNumBatch()."<br />";
    if ($pLoadExtension->getNumSipTranslated() > 0) {
        $msg .= _tr("Extensions with tech 'sip' were created as PJSIP (chan_sip is not available on this Asterisk)").
            ": ".$pLoadExtension->getNumSipTranslated()."<br />";
    }
    $smarty->assign('mb_type', 'success');
    $smarty->assign('mb_message', $msg);
}

/**
 * DSN de paloDB a partir de los ajustes de amportal.conf leídos por paloConfig. paloDB::parseDSN()
 * decodifica con rawurldecode() usuario y contraseña, por lo que aquí ambos se codifican con rawurlencode().
 */
function extensionsBatch_dsn($arrAMP, $dbname)
{
    return $arrAMP['AMPDBENGINE']['valor']."://".
           rawurlencode($arrAMP['AMPDBUSER']['valor']).":".
           rawurlencode($arrAMP['AMPDBPASS']['valor'])."@".
           $arrAMP['AMPDBHOST']['valor']."/".$dbname;
}

function build_extensionsBatch($smarty)
{
    require_once "libs/paloSantoConfig.class.php";

    $pConfig = new paloConfig("/etc", "amportal.conf", "=", "[[:space:]]*=[[:space:]]*");
    $arrAMP  = $pConfig->leer_configuracion(false);

    $pDB = new paloDB(extensionsBatch_dsn($arrAMP, 'asterisk'));
    if(!empty($pDB->errMsg)) {
        $smarty->assign("mb_message", _tr('Error when connecting to database')."<br/>".$pDB->errMsg);
        return NULL;
    }

    $pConfig = new paloConfig($arrAMP['ASTETCDIR']['valor'], "asterisk.conf", "=", "[[:space:]]*=[[:space:]]*");
    $arrAST  = $pConfig->leer_configuracion(false);

    return new paloSantoExtensionsBatch($pDB, $arrAST, $arrAMP);
}
?>
