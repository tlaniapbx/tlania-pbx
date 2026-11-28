<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-27.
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
  $Id: SOAP_Voicemail.class.php,v 1.0 2011-03-31 13:20:00 Alberto Santos F.  asantos@palosanto.com Exp $*/

$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/modules/voicemail/lib/core.class.php");

/*
 * Las operaciones SOAP reciben un objeto $request, mientras que core_Voicemail recibe los
 * parámetros uno por uno. PHP 8 rechaza sobrescrituras con firmas incompatibles, por lo que
 * esta clase envuelve un core_Voicemail en lugar de extenderlo; las operaciones SOAP no cambian.
 */
class SOAP_Voicemail
{
    /**
     * Implementación del voicemail
     *
     * @var core_Voicemail
     */
    private $core;

    /**
     * Objeto del servidor SOAP
     *
     * @var object
     */
    private $objSOAPServer;

    /**
     * Constructor
     *
     * @param  object   $objSOAPServer     Objeto del servidor SOAP
     */
    public function __construct($objSOAPServer)
    {
        $this->core = new core_Voicemail();
        $this->objSOAPServer = $objSOAPServer;
    }

    /**
     * Valor de un campo de la petición SOAP, NULL si se omitió (campos opcionales)
     */
    private static function _param($request, $name)
    {
        return (is_object($request) && isset($request->$name)) ? $request->$name : NULL;
    }

    /**
     * Lanza el SOAP fault con el error de core_Voicemail
     */
    private function _fault()
    {
        $eMSG = $this->core->getError();
        $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
    }

    /**
     * Función estática que llama a core_Voicemail::getFP()
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        return core_Voicemail::getFP();
    }

    /**
     * Función que implementa la llamada SOAP para listar los voicemails asociados a la extensión del usuario autenticado.
     * Si ocurre un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  startdate: (date) fecha más baja en que pudo crearse el voicemail
     *                  enddate:   (date) fecha más alta en que pudo crearse el voicemail
     * @return  mixed   Arreglo con la información de los voicemails.
     */
    public function listVoicemail($request)
    {
        $return = $this->core->listVoicemail(self::_param($request, 'startdate'), self::_param($request, 'enddate'));
        if(!$return){
            $this->_fault();
        }
        return $return;
    }

    /**
     * Función que implementa la llamada SOAP para eliminar un voicemail asociado a la extensión del usuario autenticado.
     * Si ocurre un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  file:  (string) nombre del archivo de voicemail a eliminar
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function delVoicemail($request)
    {
        $return = $this->core->delVoicemail(self::_param($request, 'file'));
        if(!$return){
            $this->_fault();
        }
        return array("return" => $return);
    }

    /**
     * Función que implementa la llamada SOAP para establecer la configuración del voicemail asociada a la extensión del usuario autenticado.
     * Si ocurre un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  enable:              (boolean) TRUE si la configuración se habilitará o FALSE si se deshabilitará
     *                  email:               (string) correo electrónico del voicemail
     *                  pagerEmail:          (string,Optional) correo electrónico de buscapersonas del voicemail 
     *                  password:            (string) contraseña del voicemail
     *                  confirmPassword:     (string) debe ser igual a password
     *                  emailAttachment:     (boolean) TRUE si el adjunto por correo está 'on' o FALSE si está 'off'
     *                  playCID:             (boolean) TRUE si la reproducción del CID está 'on' o FALSE si está 'off'
     *                  playEnvelope:        (boolean) TRUE si la reproducción del sobre está 'on' o FALSE si está 'off'
     *                  deleteVmail:         (boolean) TRUE si la eliminación del Vmail está 'on' o FALSE si está 'off'
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function setConfiguration($request)
    {
        $return = $this->core->setConfiguration(
            self::_param($request, 'enable'),
            self::_param($request, 'email'),
            self::_param($request, 'pagerEmail'),
            self::_param($request, 'password'),
            self::_param($request, 'confirmPassword'),
            self::_param($request, 'emailAttachment'),
            self::_param($request, 'playCID'),
            self::_param($request, 'playEnvelope'),
            self::_param($request, 'deleteVmail'));
        if(!$return){
            $this->_fault();
        }
        return array("return" => $return);
    }

    /**
     * Función que implementa la llamada SOAP para descargar un Voicemail asociado a la extensión del usuario autenticado.
     * Si ocurre un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  file:   (string)  nombre del archivo de voicemail a descargar
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function downloadVoicemail($request)
    {
        $return = $this->core->downloadVoicemail(self::_param($request, 'file'));
        if(!$return){
            $this->_fault();
        }
        return $return;
    }

    /**
     * Función que implementa la llamada SOAP para escuchar un Voicemail asociado a la extensión del usuario autenticado.
     * Si ocurre un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  file:   (string)  nombre del archivo de voicemail a escuchar
     * @return  TODO:FALTA LA IMPLEMENTACIÓN DE LA FUNCIÓN LISTENVOICEMAIL DEL PADRE
     */
    public function listenVoicemail($request)
    {
        $return = $this->core->listenVoicemail(self::_param($request, 'file'));
        if(!$return){
            $this->_fault();
        }
        return array("return" => $return);
    }
}
?>