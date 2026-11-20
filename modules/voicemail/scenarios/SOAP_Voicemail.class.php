<?php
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

class SOAP_Voicemail extends core_Voicemail
{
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
        parent::__construct();
        $this->objSOAPServer = $objSOAPServer;
    }

    /**
     * Función estática que llama a la función getFP de su clase padre
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        return parent::getFP();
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
        $return = parent::listVoicemail($request->startdate, $request->enddate);
        if(!$return){
            $eMSG = parent::getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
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
        $return = parent::delVoicemail($request->file);
        if(!$return){
            $eMSG = parent::getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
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
        $return = parent::setConfiguration($request->enable, $request->email, $request->pagerEmail, $request->password, $request->confirmPassword, $request->emailAttachment, $request->playCID, $request->playEnvelope, $request->deleteVmail);
        if(!$return){
            $eMSG = parent::getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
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
        $return = parent::downloadVoicemail($request->file);
        if(!$return){
            $eMSG = parent::getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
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
        $return = parent::listenVoicemail($request->file);
        if(!$return){
            $eMSG = parent::getError();
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
        }
        return array("return" => $return);
    }
}
?>