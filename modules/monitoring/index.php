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
  | Issabel version 4.0.0-18                                               |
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
  $Id: index.php,v 1.3 2007/09/05 00:26:21 gcarrillo Exp $
  $Id: index.php,v 1.3 2008/04/14 09:22:21 afigueroa Exp $
  $Id: index.php,v 2.0 2010/02/03 09:00:00 onavarre Exp $
  $Id: index.php,v 2.1 2010-03-22 05:03:48 Eduardo Cueva ecueva@palosanto.com Exp $ */
//include tlania framework

// exten => s,n,Set(CDR(userfield)=audio:${CALLFILENAME}.${MIXMON_FORMAT})   extensions_additional
require_once "libs/paloSantoACL.class.php";

function _moduleContent(&$smarty, $module_name)
{
    require_once "modules/$module_name/configs/default.conf.php";
    require_once "modules/$module_name/libs/paloSantoMonitoring.class.php";

    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);

    load_language_module($module_name);

    //global variables
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de la carpeta de plantillas personalizadas
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    //conexion resource
    $arrConf['dsn_conn_database'] = generarDSNSistema('asteriskuser', 'asteriskcdrdb');
    $pDB = new paloDB($arrConf['dsn_conn_database']);
    $pDBACL = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pDBACL);
    $user = isset($_SESSION['tlania_user'])?$_SESSION['tlania_user']:"";
    $extension = $pACL->getUserExtension($user);
    if ($extension == '') $extension = NULL;

    // Sólo el administrador puede consultar con $extension == NULL
    if (is_null($extension)) {
        if (hasModulePrivilege($user, $module_name, 'reportany'))
            $smarty->assign("mb_message", "<b>"._tr("no_extension")."</b>");
        else{
            $smarty->assign("mb_message", "<b>"._tr("contact_admin")."</b>");
            return "";
        }
    }

    switch (getParameter('action')) {
    case 'download':
        $h = 'downloadFile';
        break;
    case 'display_record':
        $h = 'display_record';
        break;
    case 'check_recordings':
        $h = 'checkRecordings';
        break;
    default:
        $h = 'reportMonitoring';
        break;
    }
    return $h($smarty, $module_name, $local_templates_dir, $pDB, $pACL, $arrConf, $user, $extension);
}

function reportMonitoring($smarty, $module_name, $local_templates_dir, &$pDB, $pACL, $arrConf, $user, $extension)
{
    require_once "libs/paloSantoForm.class.php";
    $arrUniqueids = array();
    if (isset($_POST['uniqueid']) && is_string($_POST['uniqueid'])) {
        foreach (explode(',', $_POST['uniqueid']) as $uid) {
            $uid = trim($uid);
            // optional Asterisk systemname prefix: "<systemname>-<epoch>.<seq>"
            if (preg_match('/^([A-Za-z0-9_.]+-)?[[:digit:]]+\.[[:digit:]]+$/', $uid)) $arrUniqueids[] = $uid;
        }
    }
    if (isset($_POST['submit_eliminar']) && count($arrUniqueids) > 0) {
        deleteRecord($smarty, $module_name, $local_templates_dir, $pDB, $pACL, $arrConf, $user, $extension, $arrUniqueids);
    }

    $bPuedeVerTodos = hasModulePrivilege($user, $module_name, 'reportany');
    $bPuedeBorrar = hasModulePrivilege($user, $module_name, 'deleteany');

    $pMonitoring = new paloSantoMonitoring($pDB,
        isset($arrConf['records_dir']) ? $arrConf['records_dir'] : NULL);

    $filter_field = getParameter("filter_field");

    switch($filter_field){
        case "dst":
            $filter_field = "dst";
            $nameFilterField = _tr("Destination");
            break;
        case "recordingfile":
            $filter_field = "recordingfile";
            $nameFilterField = _tr("Type");
            break;
        default:
            $filter_field = "src";
            $nameFilterField = _tr("Source");
            break;
    }
    if($filter_field == "recordingfile"){
        $filter_value     = (string)getParameter("filter_value_recordingfile");
        $filter           = "";
        $filter_recordingfile = $filter_value;
    }
    else{
        $filter_value     = (string)getParameter("filter_value");
        $filter           = $filter_value;
        $filter_recordingfile = "";
    }
    switch($filter_value){
        case "outgoing":
              $smarty->assign("SELECTED_2", "Selected");
              $nameFilterUserfield = _tr("Outgoing");
              break;
        case "queue":
              $smarty->assign("SELECTED_3", "Selected");
              $nameFilterUserfield = _tr("Queue");
              break;
        case "group":
              $smarty->assign("SELECTED_4", "Selected");
              $nameFilterUserfield = _tr("Group");
              break;
        default:
              $smarty->assign("SELECTED_1", "Selected");
              $nameFilterUserfield = _tr("Incoming");
              break;
    }
    $date_ini = getParameter("date_start");
    $date_end = getParameter("date_end");
    $limit    = getParameter("limit");
    // Solo se aceptan los límites que ofrece el formulario de filtro
    if (!in_array((string)$limit, array('100000', '50000', '20000', '10000', '1000'), TRUE)) {
        $limit = 100000;
    }
    $limit = (int)$limit;

    $_POST['date_start'] = isset($date_ini)?$date_ini:date("d M Y");
    $_POST['date_end']   = isset($date_end)?$date_end:date("d M Y");
    $_POST['limit']      = isset($limit)?$limit:'100000';

    if($date_ini===""){
        $_POST['date_start'] = " ";
    }
    if($date_end==="")
        $_POST['date_end'] = " ";

    if (!empty($pACL->errMsg)) {
        echo "ERROR DE ACL: $pACL->errMsg <br>";
    }

    $date_initial = date('Y-m-d',strtotime($_POST['date_start']))." 00:00:00";
    $date_final   = date('Y-m-d',strtotime($_POST['date_end']))." 23:59:59";
    $_DATA = $_POST;

    // TODO: agregar filtro por extensión de usuario de Tlania sólo para reportany

    // Se asume que sólo el administrador puede consultar con extension NULL
    $param = array(
        'date_start'    =>  $date_initial,
        'date_end'      =>  $date_final,
    );
    if (!$bPuedeVerTodos) $param['extension'] = $extension;
    if ($filter_field != '' && $filter_value != '') $param[$filter_field] = $filter_value;
    $total = $pMonitoring->getNumMonitoring($param);
    $url = array('menu' => $module_name);

    $paramFilter = array(
       'filter_field'           => $filter_field,
       'filter_value'           => $filter,
       'filter_value_recordingfile' => $filter_recordingfile,
       'date_start'             => $_POST['date_start'],
       'date_end'               => $_POST['date_end'],
       'limit'                  => isset($limit)?$limit:'100000',
    );
    $url = array_merge($url, $paramFilter);

    // arreglo vacío y no null: con null DataTables leía las filas del HTML y contaba una fila vacía
    $arrData = array();
    $arrColumns = array(_tr("UniqueID"), _tr("Date"), _tr("Time"), _tr("Source"),
            _tr("Destination"),_tr("Duration"),_tr("Type"),_tr("Message"));

    // Se asume que sólo el administrador puede consultar con extension NULL
    $offset=0;
    $arrResult = $pMonitoring->getMonitoring($param, $limit, $offset);

    if (is_array($arrResult)) {
        foreach ($arrResult as $value) {
            $arrTmp = formatCallRecordingTuple($value);
            array_unshift($arrTmp, $value['uniqueid']);
            $arrTmp = escapeMonitoringGridRow($arrTmp);

            // checkbox(id_uniqueid) date time src dst hh:mm:ss rectype namefile
            if ($arrTmp[3] == '') $arrTmp[3] = "<font color='gray'>"._tr("unknown")."</font>";
            if ($arrTmp[4] == '') $arrTmp[4] = "<font color='gray'>"._tr("unknown")."</font>";
            $arrTmp[5] = "<label title='".(int)$value['duration']." "._tr('seconds')."' style='color:green'>".$arrTmp[5]."</label>";

            if ($arrTmp[7] != 'deleted') {
                $esc_recfile = htmlentities((string)$value['recordingfile'], ENT_COMPAT, 'UTF-8');
                $esc_uniqueid = htmlentities((string)$value['uniqueid'], ENT_COMPAT, 'UTF-8');
                $urlparams = array(
                    'menu'      =>  $module_name,
                    'action'    =>  'display_record',
                    'id'        =>  $value['uniqueid'],
                    'namefile'  =>  $arrTmp[7],
                    'rawmode'   =>  'yes',
                );
                $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
                // Cadena de consulta simple: una codificada con urlencode() oculta menu/action
                // a PHP y playaudio() recibía la página completa en lugar de la URL
                $recURL=$protocol.'://'.(isset($_SERVER["HTTP_HOST"]) ? $_SERVER["HTTP_HOST"] : '').'/'.'index.php?'.http_build_query($urlparams, '', '&amp;');
                $actions = "<a title=\"$esc_recfile\" href=\"javascript:playaudio('".$recURL."')\">"._tr("Listen")."</a>&nbsp;";
                $urlparams['action'] = 'download';
                $actions .= "<a title=\"$esc_recfile\" href='?".http_build_query($urlparams)."' >"._tr("Download")."</a>";

                // DataTables pagina en el navegador. Se aplazan las comprobaciones del sistema de archivos
                // para que S3FS se toque solo en las filas de la página visible.
                $recordingLink = '<span class="recording-check" data-recording-id="'.$esc_uniqueid.'">'.
                    '<span class="recording-pending">...</span>'.
                    '<span class="recording-actions" style="display:none">'.$actions.'</span>'.
                    '<span class="recording-missing" title="'.$esc_recfile.'" style="display:none;color:red"><b>'.
                    htmlentities(_tr('Recording missing'), ENT_COMPAT, 'UTF-8').'</b></span>'.
                    '</span>';
            } else {
                $recordingLink = '';
            }
            $arrTmp[7] = $recordingLink;

            $arrData[] = $arrTmp;
        }
    }

    //begin section filter
    $arrFormFilterMonitoring = createFieldFilter();
    $oFilterForm = new paloForm($smarty, $arrFormFilterMonitoring);

    $smarty->assign("INCOMING", _tr("Incoming"));
    $smarty->assign("OUTGOING", _tr("Outgoing"));
    $smarty->assign("QUEUE", _tr("Queue"));
    $smarty->assign("GROUP", _tr("Group"));
    $smarty->assign("SHOW", _tr("Show"));
    $_POST["filter_field"]           = $filter_field;
    $_POST["filter_value"]           = $filter;
    $_POST["filter_value_recordingfile"] = $filter_recordingfile;
    $_POST["limit"]                  = $limit;

    $htmlFilter = $oFilterForm->fetchForm("$local_templates_dir/filter.tpl","",$_POST);
    //end section filter

   $valueLimit = number_format($limit,0,",",".");
    if ($total == $paramFilter['limit']) {
        $msgLimit =    '<font color=red>'.
                       '<span class="glyphicon glyphicon-info-sign" aria-hidden="true"></span>'." ".
                       _tr("Limit")." = ".$valueLimit.
                       '</font>';
    } else {
        $msgLimit =    '<font color=green>'.
                       '<span class="glyphicon glyphicon-info-sign" aria-hidden="true"></span>'." ".
                       _tr("Limit")." = ".$valueLimit.
                       '</font>';
    }

    $MsgFilter = "<b>"._tr("Filter applied: ")."</b>".
    '<span class="glyphicon glyphicon-calendar" aria-hidden="true"></span>'." ".
    _tr("Start Date")." = ".monitoringFilterDate($paramFilter['date_start']).", "._tr("End Date")." = ".
    monitoringFilterDate($paramFilter['date_end'])." - ".
    '<span class="glyphicon glyphicon-phone-alt" aria-hidden="true"></span>'." ".
    htmlspecialchars($nameFilterField, ENT_QUOTES, 'UTF-8')." = ".htmlspecialchars((string)$paramFilter['filter_value'], ENT_QUOTES, 'UTF-8') .
    htmlspecialchars(_tr(ucfirst((string)$paramFilter['filter_value_recordingfile'])), ENT_QUOTES, 'UTF-8') . " - ".
    $msgLimit;
    $smarty->assign("FILTER_SHOW"  , _tr("Show Filter"));
    $smarty->assign("FILTER_MSG"  , $MsgFilter);
    $smarty->assign("COLUMNS", $arrColumns);
    $smarty->assign("CDR", json_encode($arrData));
    $smarty->assign("DELMSG", _tr("message_alert"));
    // etiquetas de la leyenda de la gráfica (javascript.js), traducidas
    $smarty->assign("CHART_LABELS", json_encode(array('all' => _tr('All'), 'deleted' => _tr('Deleted')),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    // textos de la barra de botones (javascript.js), traducidos
    $smarty->assign("UI_LABELS", json_encode(array('del' => _tr('Delete'), 'noSelection' => _tr('No row(s) selected')),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    // pie de la tabla con las filas seleccionadas (extensión Select de DataTables, javascript.js);
    // con 0 filas no se muestra nada
    $smarty->assign("SELECT_LABELS", json_encode(array('_' => _tr('%d rows selected'), '0' => '',
        '1' => _tr('1 row selected')),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    // confirmación de «Eliminar» con el número de grabaciones seleccionadas (javascript.js)
    $smarty->assign("DELETE_LABELS", json_encode(array('one' => _tr('Are you sure you wish to delete 1 recording?'),
        'many' => _tr('Are you sure you wish to delete %d recordings?')),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    $smarty->assign("puedeBorrar", json_encode($bPuedeBorrar));
    // Traducción de DataTables: solo los idiomas con un archivo lang/datatables.<lang>.json;
    // cualquier otro recae en inglés en lugar de dar un 404.
    $lang = get_language();
    if (!is_file(__DIR__."/lang/datatables.$lang.json")) $lang = 'en';
    $smarty->assign("LANG",$lang);
    $smarty->assign("module_name","monitoring");
    $content  = $oFilterForm->fetchForm("$local_templates_dir/filter.tpl", "", $paramFilter);
    $content .= $smarty->fetch("$local_templates_dir/datatables.tpl");
    return $content;
}

/**
 * Resuelve las rutas de grabaciones solo para las filas de la página mostrada actualmente.
 */
function checkRecordings($smarty, $module_name, $local_templates_dir, &$pDB, $pACL,
    $arrConf, $user, $extension)
{
    $ids = isset($_POST['recording_ids']) ? $_POST['recording_ids'] : array();
    if (!is_array($ids)) $ids = array($ids);

    $validIds = array();
    foreach ($ids as $id) {
        if (count($validIds) >= 100) break;
        if (is_string($id) && preg_match('/^[[:digit:]]+\.[[:digit:]]+$/', $id) &&
            !in_array($id, $validIds, TRUE)) {
            $validIds[] = $id;
        }
    }

    $pMonitoring = new paloSantoMonitoring($pDB,
        isset($arrConf['records_dir']) ? $arrConf['records_dir'] : NULL);
    $canViewAll = hasModulePrivilege($user, $module_name, 'reportany');
    $availability = array();
    foreach ($validIds as $id) {
        if (!$canViewAll && !$pMonitoring->recordBelongsToUser($id, $extension)) {
            continue;
        }
        $recinfo = $pMonitoring->getAudioByUniqueId($id);
        $availability[$id] = is_array($recinfo) && !$recinfo['deleted'] &&
            !is_null($recinfo['fullpath']);
    }

    header('Content-Type: application/json; charset=UTF-8');
    return json_encode($availability);
}

/* Las celdas de la tabla son HTML: uniqueid, origen y destino provienen del CDR
 * (el caller ID lo establece la parte remota) y deben escaparse antes de llegar a
 * la tabla de DataTables. */
function escapeMonitoringGridRow(array $row)
{
    foreach (array(0, 3, 4) as $i) {
        if (isset($row[$i])) $row[$i] = htmlspecialchars((string)$row[$i], ENT_QUOTES, 'UTF-8');
    }
    return $row;
}

function formatCallRecordingTuple($value)
{
    $namefile = basename((string)$value['recordingfile']);
    // Prefijos de sub-record-check: exten-<destino>-<origen>-... graba tanto llamadas internas
    // como las que llegan por una ruta entrante, y force- igual; solo el CDR distingue el sentido:
    // la ruta entrante guarda el DID en «did». conf- es una conferencia.
    $did = isset($value['did']) ? trim((string)$value['did']) : '';
    if ($namefile == 'deleted') {
        $rectype = _tr('Deleted');
    } elseif (preg_match('/^(exten|force)-/', $namefile)) {
        $rectype = ($did != '') ? _tr("Incoming") : _tr("Internal");
    } elseif (strncmp($namefile, 'conf-', 5) == 0) {
        $rectype = _tr("Conference");
    } else switch(substr($namefile, 0, 1)){
        case 'O':  // FreePBX 2.8.1
        case 'o':  // FreePBX 2.11+
            $rectype = _tr("Outgoing");
            break;
        case 'g':  // FreePBX 2.8.1
        case 'r':  // FreePBX 2.11+
            $rectype = _tr("Group");
            break;
        case "q":
            $rectype = _tr("Queue");
            break;
        default :
            $rectype = _tr("Incoming");
            break;
    }

    // Preferir cnum sobre src si difieren, para mostrar la extensión original en lugar del cidnum externo
    $src       = isset($value['src']) ? $value['src'] : '';
    $cnum      = isset($value['cnum']) ? $value['cnum'] : '';
    $final_src = $src;
    if(($cnum != $src) && ($cnum != "")) {
        $final_src = $cnum;
    }

    return array(
        date('d/m/Y',strtotime($value['calldate'])),
        date('H:i:s',strtotime($value['calldate'])),
        $final_src,
        isset($value['dst']) ? $value['dst'] : '',
        SecToHHMMSS((int)$value['duration']),
        $rectype,
        $namefile,
    );
}

function downloadFile($smarty, $module_name, $local_templates_dir, &$pDB, $pACL,
    $arrConf, $user, $extension)
{
    $record = getParameter("id");
    $namefile = getParameter('namefile');
    if (is_null($record) || !preg_match('/^[[:digit:]]+\.[[:digit:]]+$/', $record)) {
        // uniqueid ausente o inválido
        Header('HTTP/1.1 404 Not Found');
        die("<b>404 "._tr("no_file")." </b>");
    }

    $pMonitoring = new paloSantoMonitoring($pDB,
        isset($arrConf['records_dir']) ? $arrConf['records_dir'] : NULL);
    if (!hasModulePrivilege($user, $module_name, 'downloadany')) {
        if (!$pMonitoring->recordBelongsToUser($record, $extension)) {
            Header('HTTP/1.1 403 Forbidden');
            die("<b>403 "._tr("You are not authorized to download this file")." </b>");
        }
    }

    // Comprobar que el registro es válido y apunta a un archivo real
    $filebyUid = $pMonitoring->getAudioByUniqueId($record, $namefile);
    if (is_null($filebyUid) || count($filebyUid) <= 0) {
        // El uniqueid no apunta a un registro con el archivo especificado
        Header('HTTP/1.1 404 Not Found');
        die("<b>404 "._tr("no_file")." </b>");
    }
    if ($filebyUid['deleted']) {
        // El archivo especificado ha sido eliminado
        Header('HTTP/1.1 410 Gone');
        die("<b>410 "._tr("no_file")." </b>");
    }
    if (is_null($filebyUid['fullpath']) || is_null($filebyUid['mimetype'])) {
        Header('HTTP/1.1 404 Not Found');
        die("<b>404 "._tr("no_file")." </b>");
    }

    // Abrir y transmitir realmente el archivo
    $fp = fopen($filebyUid['fullpath'], 'rb');
    if (!$fp) {
        Header('HTTP/1.1 404 Not Found');
        die("<b>404 "._tr("no_file")." </b>");
    }
    header("Pragma: public");
    header("Expires: 0");
    header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
    header("Cache-Control: public");
    header("Content-Description: wav file");
    header("Content-Type: " . $filebyUid['mimetype']);
    header("Content-Disposition: attachment; filename=" . basename($filebyUid['fullpath']));
    header("Content-Transfer-Encoding: binary");
    header("Content-length: " . filesize($filebyUid['fullpath']));
    fpassthru($fp);
    fclose($fp);
}

function display_record($smarty, $module_name, $local_templates_dir, &$pDB, $pACL, $arrConf, $user, $extension){
    $file = getParameter("id");
    $namefile = getParameter('namefile');
    if (is_null($file) || !preg_match('/^[[:digit:]]+\.[[:digit:]]+$/', $file)) {
        return _tr("no_file");
    }
    $pMonitoring = new paloSantoMonitoring($pDB,
        isset($arrConf['records_dir']) ? $arrConf['records_dir'] : NULL);

    if (!hasModulePrivilege($user, $module_name, 'downloadany')) {
        if(!$pMonitoring->recordBelongsToUser($file, $extension)){
            return _tr("You are not authorized to listen this file");
        }
    }

    $recinfo = $pMonitoring->getAudioByUniqueId($file, $namefile);
    if (!is_array($recinfo)) {
        return $pMonitoring->errMsg;
    }
    $ctype = is_null($recinfo['mimetype']) ? '' : $recinfo['mimetype'];
    $audiourl = construirURL(array(
        'menu'             =>  $module_name,
        'action'           =>  'download',
        'id'               =>  $file,
        'namefile'         =>  $namefile,
        'rawmode'          =>  'yes',
        'tlaniaSession'   =>  session_id(),
    ));
    $sContenido=<<<contenido
<!DOCTYPE html>
<script>
modal.style.display = "block";
</script>
<html>
<head><title>Tlania</title></head>
<body>
    <audio src="$audiourl" controls autoplay>
        <embed src="$audiourl" width="300" height="20" autoplay="true" loop="false" type="$ctype" />
    </audio>
    <br/>
</body>
</html>
contenido;
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http");
    $sContenido=$protocol.'://'.(isset($_SERVER["HTTP_HOST"]) ? $_SERVER["HTTP_HOST"] : '').'/index.php'.$audiourl;
    return $sContenido;
}

function deleteRecord($smarty, $module_name, $local_templates_dir, &$pDB, $pACL, $arrConf, $user, $extension, $arrUniqueids)
{
    if (!hasModulePrivilege($user, $module_name, 'deleteany')) {
        $smarty->assign("mb_title", _tr("ERROR"));
        $smarty->assign("mb_message", _tr("You are not authorized to delete any records"));
        return FALSE;
    }
    $pMonitoring = new paloSantoMonitoring($pDB,
        isset($arrConf['records_dir']) ? $arrConf['records_dir'] : NULL);
    foreach ($arrUniqueids as $ID) {
        $nameFile=$pMonitoring->getAudioByUniqueId($ID);
        if (is_array($nameFile) && $nameFile['recordingfile'] != "") $pMonitoring->deleteRecordFile($ID, $nameFile['recordingfile']);
    }

    return TRUE;
}

function SecToHHMMSS($sec)
{
    $HH = 0;$MM = 0;$SS = 0;
    $segundos = $sec;

    if( $segundos/3600 >= 1 ){ $HH = (int)($segundos/3600);$segundos = $segundos%3600;} if($HH < 10) $HH = "0$HH";
    if(  $segundos/60 >= 1  ){ $MM = (int)($segundos/60);  $segundos = $segundos%60;  } if($MM < 10) $MM = "0$MM";
    $SS = $segundos; if($SS < 10) $SS = "0$SS";

    return "$HH:$MM:$SS";
}

/**
 * Fecha del filtro ("d M Y", como la entrega el selector) para la línea «Filtro aplicado», con el
 * mes abreviado traducido por el catálogo de idioma (no depende del locale de PHP). Devuelve
 * HTML escapado; una fecha vacía o que no se puede leer se muestra tal cual, escapada.
 */
function monitoringFilterDate($value)
{
    $value = trim((string)$value);
    $ts = ($value === '') ? FALSE : strtotime($value);
    if ($ts === FALSE) return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    return htmlspecialchars(date('d', $ts).' '._tr(date('M', $ts)).' '.date('Y', $ts), ENT_QUOTES, 'UTF-8');
}

function createFieldFilter(){
    $arrFilter = array(
            "src"       => _tr("Source"),
            "dst"       => _tr("Destination"),
            "recordingfile" => _tr("Type"),
                    );

    $arrFormElements = array(
            "date_start"  => array(           "LABEL"                  => _tr("Start_Date"),
                                              "REQUIRED"               => "yes",
                                              "INPUT_TYPE"             => "DATE",
                                              "INPUT_EXTRA_PARAM"      => "",
                                              "VALIDATION_TYPE"        => "ereg",
                                              "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
            "date_end"    => array(           "LABEL"                  => _tr("End_Date"),
                                              "REQUIRED"               => "yes",
                                              "INPUT_TYPE"             => "DATE",
                                              "INPUT_EXTRA_PARAM"      => "",
                                              "VALIDATION_TYPE"        => "ereg",
                                              "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
            "filter_field" => array(          "LABEL"                  => _tr("Search"),
                                              "REQUIRED"               => "no",
                                              "INPUT_TYPE"             => "SELECT",
                                              "INPUT_EXTRA_PARAM"      => $arrFilter,
                                              "VALIDATION_TYPE"        => "text",
                                              "VALIDATION_EXTRA_PARAM" => ""),
            "filter_value" => array(          "LABEL"                  => "",
                                              "REQUIRED"               => "no",
                                              "INPUT_TYPE"             => "TEXT",
                                              "INPUT_EXTRA_PARAM"      => "",
                                              "VALIDATION_TYPE"        => "text",
                                              "VALIDATION_EXTRA_PARAM" => ""),
        "limit"  => array("LABEL"                  => _tr("Limit"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "SELECT",
                            "INPUT_EXTRA_PARAM"      => array(
                                                        "100000"         => _tr("100.000"),
                                                        "50000"    => _tr("50.000"),
                                                        "20000"        => _tr("20.000"),
                                                        "10000"      => _tr("10.000"),
                                                        "1000"  => _tr("1.000")),
                            "VALIDATION_TYPE"        => "text",
                            "VALIDATION_EXTRA_PARAM" => ""),
                    );
    return $arrFormElements;
}

// Abstracción de privilegio por módulo hasta implementar (Tlania bug #1100).
// Parámetro $module se usará en un futuro al implementar paloACL::hasModulePrivilege().
function hasModulePrivilege($user, $module, $privilege)
{
    global $arrConf;

    $pDB = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pDB);

    if (method_exists($pACL, 'hasModulePrivilege'))
        return $pACL->hasModulePrivilege($user, $module, $privilege);

    $isAdmin = ($pACL->isUserAdministratorGroup($user) !== FALSE);
    return ($isAdmin && in_array($privilege, array(
        'reportany',    // ¿Está autorizado el usuario a ver la información de todos los demás?
        'downloadany',  // ¿Está autorizado el usuario a descargar grabaciones de otros usuarios?
        'deleteany',    // ¿Está autorizado el usuario a borrar grabaciones (propias o de otros)?
    )));
}
