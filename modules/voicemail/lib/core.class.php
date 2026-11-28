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
  | Issabel version 4.0.4                                                |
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
  $Id: puntosF_Voicemail.class.php,v 1.0 2011-03-30 15:00:00 Alberto Santos F.  asantos@palosanto.com Exp $*/

$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/libs/paloSantoConfig.class.php");
require_once("$root/libs/misc.lib.php");
require_once("$root/configs/default.conf.php");
require_once("$root/libs/paloSantoDB.class.php");
require_once("$root/libs/paloSantoACL.class.php");
require_once("$root/modules/voicemail/lib/paloSantoVoiceMail.class.php");

class core_Voicemail
{
    /**
     * Mensaje de descripción del error
     *
     * @var array
     */
    private $errMsg;

    /**
     * ID de usuario ACL del usuario autenticado
     *
     * @var integer
     */
    private $_id_user;

    /**
     * Arreglo que contiene un objeto paloDB; la clave es el DSN de una base de datos específica
     *
     * @var array
     */
    private $_dbCache;

    /**
     * Object paloACL
     *
     * @var object
     */
    private $_pACL;

    /**
     * DSN para la conexión a la base de datos asterisk
     *
     * @var string
     */
    private $_astDSN;

    /**
     * Constructor
     *
     * @param   array|null  $ampConf    amportal.conf ya analizado (formato paloConfig),
     *                                  leído de /etc/amportal.conf cuando es NULL
     */
    public function __construct(?array $ampConf = NULL)
    {
        $this->errMsg   = NULL;
        $this->_id_user = NULL;
        $this->_dbCache = array();
        $this->_pACL    = NULL;
        if (is_null($ampConf)) {
            $pConfig = new paloConfig("/etc", "amportal.conf", "=", "[[:space:]]*=[[:space:]]*");
            $ampConf = $pConfig->leer_configuracion(false);
        }
        $this->_astDSN = self::buildAsteriskDSN(is_array($ampConf) ? $ampConf : array());
    }

    /**
     * Construye el DSN de la base de datos asterisk a partir de los valores de amportal.conf.
     * Usuario y contraseña se codifican con rawurlencode() porque paloDB::parseDSN()
     * los decodifica con rawurldecode(), de modo que las contraseñas con caracteres especiales se conservan.
     *
     * @param   array   $ampConf    amportal.conf ya analizado (formato paloConfig)
     * @return  string  DSN
     */
    public static function buildAsteriskDSN(array $ampConf)
    {
        $v = function ($k, $default = '') use ($ampConf) {
            return isset($ampConf[$k]['valor']) ? (string)$ampConf[$k]['valor'] : $default;
        };
        return $v('AMPDBENGINE', 'mysql')."://".
            rawurlencode($v('AMPDBUSER')).":".
            rawurlencode($v('AMPDBPASS'))."@".
            $v('AMPDBHOST', 'localhost')."/asterisk";
    }

    /**
     * DSN de la base de datos asterisk
     *
     * @return  string
     */
    public function getAsteriskDSN()
    {
        return $this->_astDSN;
    }

    /**
     * Función estática que crea un arreglo con todos los puntos funcionales con los parámetros IN y OUT
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        $arrData["listVoicemail"]["params_IN"] = array(
            "startdate"      => array("type" => "date",   "required" => true),
            "enddate"        => array("type" => "date",   "required" => true)
        );

        $arrData["listVoicemail"]["params_OUT"] = array(
            "totalVoicemail" => array("type" => "positiveInteger",   "required" => true),
            "voicemail"      => array("type" => "array",   "required" => true, "minOccurs"=>"0", "maxOccurs"=>"unbounded",
                "params" => array(
                    "date"         => array("type" => "date",            "required" => true),
                    "time"         => array("type" => "date",            "required" => true),
                    "callerid"     => array("type" => "string",          "required" => true),
                    "extension"    => array("type" => "string",          "required" => true),
                    "duration"     => array("type" => "positiveInteger", "required" => true)
                        )
                    )
            );

        $arrData["delVoicemail"]["params_IN"] = array(
            "file"      => array("type" => "string",  "required" => true)
        );

        $arrData["delVoicemail"]["params_OUT"] = array(
            "return" => array("type" => "boolean",   "required" => true)
        );

        $arrData["setConfiguration"]["params_IN"] = array(
            "enable"               => array("type" => "boolean",  "required" => true),
            "email"                => array("type" => "string",   "required" => true),
            "pagerEmail"           => array("type" => "string",   "required" => false),
            "password"             => array("type" => "string",   "required" => true),
            "confirmPassword"      => array("type" => "string",   "required" => true),
            "emailAttachment"      => array("type" => "boolean",  "required" => true),
            "playCID"              => array("type" => "boolean",  "required" => true),
            "playEnvelope"         => array("type" => "boolean",  "required" => true),
            "deleteVmail"          => array("type" => "boolean",  "required" => true)
        );

        $arrData["setConfiguration"]["params_OUT"] = array(
            "return" => array("type" => "boolean",   "required" => true)
        );

        $arrData["downloadVoicemail"]["params_IN"] = array(
            "file"      => array("type" => "string",  "required" => true)
        );

        $arrData["downloadVoicemail"]["params_OUT"] = array(
            "audio"       => array("type" => "string",   "required" => true),
            "contentType" => array("type" => "string",   "required" => true),
            "size"        => array("type" => "string",   "required" => true)
        );

        $arrData["listenVoicemail"]["params_IN"] = array(
            "file"      => array("type" => "string",  "required" => true)
        );

        $arrData["listenVoicemail"]["params_OUT"] = array(
            "return"       => array("type" => "boolean",   "required" => true)
        );

        return $arrData;
    }

    /**
     * Función que crea, si no existe en el atributo dbCache, un nuevo objeto paloDB para el DSN dado
     *
     * @param   string   $sDSN   DSN de una base de datos específica
     * @return  object   objeto paloDB de la base de datos indicada
     */
    private function & _getDB($sDSN)
    {
        if (!isset($this->_dbCache[$sDSN])) {
            $this->_dbCache[$sDSN] = new paloDB($sDSN);
        }
        return $this->_dbCache[$sDSN];
    }

    /**
     * Función que crea, si no existe en el atributo _pACL, un nuevo objeto paloACL
     *
     * @return  object   objeto paloACL
     */
    private function & _getACL()
    {
        global $arrConf;

        if (is_null($this->_pACL)) {
            $pDB_acl = $this->_getDB($arrConf['tlania_dsn']['acl']);
            $this->_pACL = new paloACL($pDB_acl);
        }
        return $this->_pACL;
    }

    /**
     * Función que lee el ID del usuario de login, que se supone está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  integer   ID de usuario ACL del usuario autenticado, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no existe
     */
    private function _leerIdUser()
    {
        if (!is_null($this->_id_user)) return $this->_id_user;

        $pACL = $this->_getACL();
        $id_user = $pACL->getIdUser($_SERVER['PHP_AUTH_USER']);
        if ($id_user == FALSE) {
            $this->errMsg["fc"] = 'INTERNAL';
            $this->errMsg["fm"] = 'User-ID not found';
            $this->errMsg["fd"] = 'Could not find User-ID in ACL for user '.$_SERVER['PHP_AUTH_USER'];
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        $this->_id_user = $id_user;
        return $id_user;
    }

    /**
     * Función que obtiene la extensión del usuario de login, que se supone está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  string   extensión del usuario de login, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no tiene una extensión     *                   asignada
     */
    private function _leerExtension()
    {
        // Identificar el usuario para averiguar el número telefónico origen
        $id_user = $this->_leerIdUser();

        $pACL = $this->_getACL();
        $user = $pACL->getUsers($id_user);
        if ($user === FALSE) {
            $this->errMsg["fc"] = 'ACL';
            $this->errMsg["fm"] = 'ACL lookup failed';
            $this->errMsg["fd"] = 'Unable to read information from ACL - '.$pACL->errMsg;
            $this->errMsg["cn"] = get_class($pACL);
            return NULL;
        }

        // Verificar si tiene una extensión
        $extension = $user[0][3];
        if ($extension == "") {
            $this->errMsg["fc"] = 'EXTENSION';
            $this->errMsg["fm"] = 'Extension lookup failed';
            $this->errMsg["fd"] = 'No extension has been set for user '.$_SERVER['PHP_AUTH_USER'];
            $this->errMsg["cn"] = get_class($pACL);
            return NULL;
        }

        return $extension;
    }

    /**
     * Función que verifica si el parámetro puede interpretarse como una fecha, y devuelve el valor canónico de la fecha
     * con el formato yyyy-mm-dd en hora local.
     *
     * @param   string   $sDateString   cadena de fecha a interpretar como fecha
     * @return  date     fecha interpretada, o NULL si $sDateString no puede interpretarse
     */
    private function _checkDateFormat($sDateString)
    {
        $sTimestamp = strtotime($sDateString);
        if ($sTimestamp === FALSE) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid format';
            $this->errMsg["fd"] = 'Unrecognized date format, expected yyyy-mm-dd';
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        return date('Y-m-d', $sTimestamp);
    }

    /**
     * Punto funcional que devuelve un arreglo con la lista de voicemails de la extensión del usuario autenticado
     *
     * @param   date      $startdate   fecha más baja en que pudo crearse el voicemail
     * @param   date      $enddate     fecha más alta en que pudo crearse el voicemail
     * @return  array     Arreglo con la lista de todos los voicemails en el rango especificado, o false si ocurre un error
     */
    public function listVoicemail($startdate, $enddate)
    {
        if(!isset($startdate) || !isset($enddate)){
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Required Parameter';
            $this->errMsg["fd"] = "The Parameters 'startdate' and 'enddate' are required";
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        $archivos=array();
        $extension = $this->_leerExtension();
        if (is_null($extension)) return false;

        $sFechaInicio = $this->_checkDateFormat(isset($startdate) ? $startdate : NULL);
        $sFechaFinal  = $this->_checkDateFormat(isset($enddate) ? $enddate : NULL);

        if (is_null($sFechaInicio) || is_null($sFechaFinal)) return false;

        if ($sFechaFinal < $sFechaInicio) {
            $t = $sFechaFinal; $sFechaFinal = $sFechaInicio; $sFechaInicio = $t;
        }

        $paloVoice = new paloSantoVoiceMail();
        $rs = $paloVoice->listVoicemail(array(
            'date_start'    => $sFechaInicio,
            'date_end'      => $sFechaFinal,
            'extension'     => $extension,
        ));
        $arrData = array();
        foreach ($rs as $t) {
            $arrData[] = array(
                'date'      =>  date('Y-m-d', $t['origtime']),
                'time'      =>  date('H:i:s', $t['origtime']),
                'callerid'  =>  $t['callerid'],
                'extension' =>  $t['extension'],
                'duration'  =>  $t['duration'],
            );
        }

        return array(
            "totalVoicemail" => count($arrData),
            "voicemail"      => $arrData);
    }

    /**
     * Punto funcional que elimina un voicemail
     *
     * @param   string      $file   nombre del archivo de voicemail a eliminar
     * @return  boolean   True si el voicemail se eliminó, o false si ocurre un error
     */
    public function delVoicemail($file)
    {
        if(!isset($file)){
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Required Parameter';
            $this->errMsg["fd"] = "The Parameter 'file' is required";
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        $extension = $this->_leerExtension();
        if (is_null($extension)) return false;
        $paloVoice = new paloSantoVoiceMail();
        if (!$paloVoice->deleteVoiceMail($extension, $file)) {
            $this->errMsg = array(
                'fc'    =>  'ERROR',
                'fm'    =>  'File does not exist',
                'fd'    =>  $paloVoice->errMsg,
                'cn'    =>  get_class($this),
            );
            return FALSE;
        }
        return true;
    }

    /**
     * Punto funcional que establece la configuración del voicemail de la extensión del usuario autenticado
     *
     * @param   boolean     $enable               true si la configuración se habilitará o false si se deshabilitará
     * @param   string      $email                correo electrónico del voicemail
     * @param   string      $pagerEmail           (opcional) correo electrónico de buscapersonas del voicemail
     * @param   string      $password             contraseña del voicemail
     * @param   string      $confirmPassword      debe ser igual a $password
     * @param   boolean     $emailAttachment      true si el adjunto por correo está activado o false si está desactivado
     * @param   boolean     $playCID              true si la reproducción del CID está activada o false si está desactivada
     * @param   boolean     $playEnvelope         true si la reproducción del sobre está activada o false si está desactivada
     * @param   boolean     $deleteVmail          true si la eliminación del Vmail está activada o false si está desactivada
     * @return  boolean    True si el voicemail se configuró, o false si ocurre un error
     */
    public function setConfiguration($enable, $email, $pagerEmail, $password, $confirmPassword, $emailAttachment, $playCID, $playEnvelope, $deleteVmail)
    {
        $extension = $this->_leerExtension();
        if (is_null($extension)) return false;

        if(!isset($enable) || !isset($email) || !isset($password) || !isset($confirmPassword) || !isset($emailAttachment) || !isset($playCID) || !isset($playEnvelope) || !isset($deleteVmail)){
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Required Parameter';
            $this->errMsg["fd"] = "The Parameters 'enable', 'email', 'password', 'confirmPassword', 'emailAttachment', 'playCID', 'playEnvelope' and 'deleteVmail' are required";
            $this->errMsg["cn"] = get_class($this);
            return false;
        }

        if(!preg_match("/^[a-z0-9]+([\._\-]?[a-z0-9]+[_\-]?)*@[a-z0-9]+([\._\-]?[a-z0-9]+)*(\.[a-z0-9]{2,4})+$/",$email)){
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Validation Error';
            $this->errMsg["fd"] = "$email is not a valid email";
            $this->errMsg["cn"] = get_class($this);
            return false;
        }

        if(isset($pagerEmail))
            if(!preg_match("/^[a-z0-9]+([\._\-]?[a-z0-9]+[_\-]?)*@[a-z0-9]+([\._\-]?[a-z0-9]+)*(\.[a-z0-9]{2,4})+$/",$pagerEmail)){
                $this->errMsg["fc"] = 'PARAMERROR';
                $this->errMsg["fm"] = 'Validation Error';
                $this->errMsg["fd"] = "$pagerEmail is not a valid email";
                $this->errMsg["cn"] = get_class($this);
                return false;
            }

        if($password != $confirmPassword){
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Validation Error';
            $this->errMsg["fd"] = "'password' and 'confirmPassword' do not match";
            $this->errMsg["cn"] = get_class($this);
            return false;
        }

        $paloVoice = new paloSantoVoiceMail();
        $bandera = $paloVoice->writeFileVoiceMail($extension, $enable
            ? array(
                'voicemail_password'    =>  $password,
                // user_name se conserva
                'user_email_address'    =>  $email,
                'pager_email_address'   =>  $pagerEmail,
                'user_options'          =>  array(
                    // toda bandera distinta de las indicadas abajo se conserva
                    'attach'    =>  $emailAttachment ? 'yes' : 'no',
                    'saycid'    =>  $playCID     ? 'yes' : 'no',
                    'envelope'  =>  $playEnvelope? 'yes' : 'no',
                    'delete'    =>  $deleteVmail ? 'yes' : 'no',
                ),
            )
            : NULL);

        if(!$bandera){
            $this->errMsg["fc"] = 'ERROR';
            $this->errMsg["fm"] = 'Error writing the file';
            $this->errMsg["fd"] = "An error occurs while writing the file: {$paloVoice->errMsg}";
            $this->errMsg["cn"] = get_class($paloVoice);
            return false;
        }
        return true;
    }


    /**
     * Punto funcional que obtiene el tamaño y el tipo de contenido de un voicemail a descargar y lo devuelve con el contenido como       * cadena, pero codificada en base64, del archivo de voicemail
     *
     * @param   string      $file   nombre del archivo de voicemail a descargar
     * @return  array   Arreglo con el tamaño, el tipo de contenido y el audio como cadena en código base64, o false si ocurre un error
     */
    public function downloadVoicemail($file)
    {
        if(!isset($file)){
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Required Parameter';
            $this->errMsg["fd"] = "The Parameter 'file' is required";
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        $extension = $this->_leerExtension();
        if (is_null($extension)) return false;

        $paloVoice = new paloSantoVoiceMail();
        $msgbase = substr($file, 0, -4);
        $recinfo = $paloVoice->resolveVoiceMailFiles($extension, $msgbase);
        if (is_null($recinfo)) {
            $this->errMsg = array(
                'fc'    =>  'ERROR',
                'fm'    =>  'File does not exist',
                'fd'    =>  $paloVoice->errMsg,
                'cn'    =>  get_class($this),
            );
            return FALSE;
        }
        $voicemailPath = NULL;
        foreach ($recinfo['recordings'] as $rec) {
            if (basename($rec['fullpath']) == $file) {
                $voicemailPath = $rec['fullpath'];
                $ctype = $rec['mimetype'];
                $size = filesize($voicemailPath);
                break;
            }
        }
        if (is_null($voicemailPath)) {
            $this->errMsg = array(
                'fc'    =>  'FILERROR',
                'fm'    =>  'Wrong Audio format file',
                'fd'    =>  'The file $file does not have a correct audio format',
                'cn'    =>  get_class($this),
            );
            return FALSE;
        }

        $audio = file_get_contents($voicemailPath);
        if($audio=="" || $size == 0){
            $this->errMsg["fc"] = 'ERROR';
            $this->errMsg["fm"] = 'File Error';
            $this->errMsg["fd"] = "The file $file is empty";
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        return array("audio"       => base64_encode($audio),
                     "contentType" => $ctype,
                     "size"        => $size);
    }

    //TODO: Queda pendiente este punto funcional debido a que hay problemas para escuchar el voicemail ya que pide plug in el browser
    public function listenVoicemail($file)
    {
        return true;
    }

    /**
     *
     * Función que devuelve el mensaje de error
     *
     * @return  string   Mensaje de error si hubo un error.
     */
    public function getError()
    {
        return $this->errMsg;
    }
}

?>
