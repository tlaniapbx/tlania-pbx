<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
  /* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0.4-5                                               |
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
  $Id: index.php,v 1.1 2011-04-14 11:04:34 Alberto Santos asantos@palosanto.com Exp $ */
//include tlania framework
include_once "libs/paloSantoGrid.class.php";
include_once "libs/paloSantoForm.class.php";

function _moduleContent(&$smarty, $module_name)
{
    //include module files
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantoFestival.class.php";
    include_once "libs/paloSantoJSON.class.php";

    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);

    load_language_module($module_name);

    //global variables
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de la carpeta de plantillas personalizadas
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];


    //actions
    $action = getAction();
    $content = "";

    switch($action){
        case "change":
            $content = changeStatusFestival();
            break;
        default: // view_form
            $content = viewFormFestival($smarty, $module_name, $local_templates_dir, $arrConf);
            break;
    }
    return $content;
}

function viewFormFestival($smarty, $module_name, $local_templates_dir, $arrConf)
{
    $pFestival = new paloSantoFestival();
    if (!$pFestival->isFestivalInstalled()) {
        // Festival es opcional (no está empaquetado para EL10): mostrar un aviso, no errores
        $smarty->assign("mb_title", _tr("Message").":");
        $smarty->assign("mb_message", _tr("Festival is not installed").". ".
            _tr("Install the festival package to use text to speech."));
        return '';
    }
    $arrFormFestival = createFieldForm();
    $oForm = new paloForm($smarty,$arrFormFestival);
    $_DATA = $_POST;
    if($pFestival->isFestivalActivated())
        $_DATA["status"] = "on";
    else
        $_DATA["status"] = "off";
    $smarty->assign("SAVE", _tr("Save"));
    $smarty->assign("LBL_SWITCH_ON", htmlspecialchars(_tr("Switch on"), ENT_QUOTES, 'UTF-8'));
    $smarty->assign("LBL_SWITCH_OFF", htmlspecialchars(_tr("Switch off"), ENT_QUOTES, 'UTF-8'));
    $smarty->assign("icon", "modules/$module_name/images/pbx_tools_festival.png");
    $htmlForm = $oForm->fetchForm("$local_templates_dir/form.tpl",_tr("Festival"), $_DATA);
    $content = "<form  method='POST' style='margin-bottom:0;' action='?menu=$module_name'>".$htmlForm."</form>";

    return $content;
}

function changeStatusFestival()
{
    $pFestival  = new paloSantoFestival();
    $jsonObject = new PaloSantoJSON();
    $status    = getParameter("status");
    // mb_type ("success" o "error") elige la variante de la alerta del tema en javascript.js
    $arrMessage["button_title"] = _tr("Dismiss");
    $arrMessage["mb_type"]  = "error";
    $arrMessage["mb_title"] = _tr("ERROR").":";
    $arrMessage["mb_message"] = '';
    if (!$pFestival->isFestivalInstalled()) {
        $arrMessage["mb_message"] = _tr("Festival is not installed").". ".
            _tr("Install the festival package to use text to speech.");
        $jsonObject->set_message($arrMessage);
        return $jsonObject->createJSON();
    }
    if($status=="activate"){
        switch ($pFestival->activateFestival()) {
        case 1:     // Servicio iniciado, se modificó archivo
        // cae al siguiente caso
        case 0:     // Servicio iniciado, sin modificación
            $arrMessage["mb_type"]  = "success";
            $arrMessage["mb_title"] = _tr("Message").":";
            $arrMessage["mb_message"] = _tr("Festival has been successfully activated");
            break;
        case -1:    // Error al iniciar servicio
            $arrMessage["mb_message"] = $pFestival->getError();
            break;
        }
    }
    elseif($status=="deactivate"){
        if(!$pFestival->isFestivalActivated()){
            $arrMessage["mb_message"] = _tr("Festival is already deactivated");
            $jsonObject->set_message($arrMessage);
            return $jsonObject->createJSON();
        }
        if($pFestival->deactivateFestival()){
            $arrMessage["mb_type"]  = "success";
            $arrMessage["mb_title"] = _tr("Message").":";
            $arrMessage["mb_message"] = _tr("Festival has been successfully deactivated");
        }
        else{
            $arrMessage["mb_message"] = _tr("Festival could not be deactivated");
        }
    }
    $jsonObject->set_message($arrMessage);
    return $jsonObject->createJSON();
}

function createFieldForm()
{
    $arrFields = array(
            "status"   => array(            "LABEL"                  => _tr("Status"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "CHECKBOX",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => "",
                                            ),

            );
    return $arrFields;
}

function getAction()
{
    if(getParameter("action") == "change") //Obtener parámetro por POST (envío del formulario)
        return "change";
    else
        return "report";
}
?>
