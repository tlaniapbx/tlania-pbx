<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-17, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2021 Issabel Foundation                                |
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
*/

function _moduleContent(&$smarty, $module_name)
{

    include_once "libs/paloSantoConfig.class.php";
    include_once "libs/misc.lib.php";

    require_once "modules/$module_name/configs/default.conf.php";
    require_once "modules/$module_name/libs/TlaniaQRConfig.class.php";

    load_language_module($module_name);

    //global variables
    global $arrConf;
    global $arrConfModule;
    global $arrLang;

    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de la carpeta de plantillas personalizadas
    $base_dir = dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir = (isset($arrConf['templates_dir'])) ? $arrConf['templates_dir'] : 'themes';
    $local_templates_dir = "$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    $myQR = new TlaniaQRConfig();
    $allips = $myQR->getIPs();
    $templates = $myQR->getAvailableTemplates();

    $arrLangEscaped = array_map('escapeQuote', $arrLang);

    $smarty->assign(array(
        'MODULE_NAME'       =>  $module_name,
        'LABEL_QR'          =>  _tr("Display List of QR Configuration codes"),
        'TLANIA_HOST_IP'   =>  _tr("Tlania Host/IP Address"),
        'ALL_IP'            =>  $allips,
        'TEMPLATES'         =>  $templates,
        'QRCODE_GENERATOR'  =>  _tr("Generate QR Code list for softphones"),
        'GENERATE'          =>  _tr("Generate"),
        'BRAND'             =>  _tr("Phone Brand"),
        'CLOSE'             =>  _tr("Close"),
        'LANG'              =>  $arrLangEscaped,
    ));

    switch (getParameter('action')) {
    case 'qrlist':
        return qr_list($smarty, $local_templates_dir, $_REQUEST, $arrLangEscaped);
    default:
        return $smarty->fetch("$local_templates_dir/qrbatch.tpl");
    }
}

function qr_list($smarty, $local_templates_dir, $request, $arrLangEscaped)
{
    $myQR = new TlaniaQRConfig();

    $pLoadExtension = build_extensionsBatch($smarty);
    $r = $pLoadExtension->queryExtensions();

    $brand  = isset($request['template']) ? (string)$request['template'] : '';
    $template = $myQR->getTemplate($brand);

    $server_ip = isset($request['asteriskip']) ? (string)$request['asteriskip'] : '';
    if (!is_array($r)) {
        print $pLoadExtension->errMsg;
        return;
    }
    $codes=array();
    $names=array();

    foreach ($r as $tupla) {
        if(preg_match("/sip/i",$tupla['tech'])) {
            $extension = $tupla['extension'];
            $name      = $tupla['name'];
            $secret    = $tupla['parameters']['secret'];
            $qrcode = $myQR->generateQR($extension,$name,$secret,$server_ip,$template);
            $codes[$extension]=$qrcode;
            $names[$extension]=$name;
        }
    }
    $smarty->assign("codes", $codes);
    $smarty->assign("names", $names);
    $smarty->assign("LANG",  $arrLangEscaped);

    return $smarty->fetch("$local_templates_dir/qrlist.tpl");
}

function build_extensionsBatch($smarty)
{
    require_once "libs/paloSantoConfig.class.php";
    require_once "modules/extensions_batch/libs/paloSantoExtensionsBatch.class.php";

    $pConfig = new paloConfig("/etc", "amportal.conf", "=", "[[:space:]]*=[[:space:]]*");
    $arrAMP  = $pConfig->leer_configuracion(false);

    // paloDB::parseDSN() decodifica con rawurldecode() usuario y contraseña
    $dsnAsterisk = $arrAMP['AMPDBENGINE']['valor']."://".
                   rawurlencode($arrAMP['AMPDBUSER']['valor']). ":".
                   rawurlencode($arrAMP['AMPDBPASS']['valor']). "@".
                   $arrAMP['AMPDBHOST']['valor']. "/asterisk";

    $pDB = new paloDB($dsnAsterisk);
    if(!empty($pDB->errMsg)) {
        $smarty->assign("mb_message", _tr('Error when connecting to database')."<br/>".$pDB->errMsg);
        return NULL;
    }

    $pConfig = new paloConfig($arrAMP['ASTETCDIR']['valor'], "asterisk.conf", "=", "[[:space:]]*=[[:space:]]*");
    $arrAST  = $pConfig->leer_configuracion(false);

    return new paloSantoExtensionsBatch($pDB, $arrAST, $arrAMP);
}

function escapeQuote($val) {
   $val = addcslashes($val, '"');
   return $val;
}

