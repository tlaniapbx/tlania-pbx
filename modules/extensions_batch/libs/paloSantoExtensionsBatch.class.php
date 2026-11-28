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
  $Id: paloSantoExtensionsBatch.class.php, Thu 28 Sep 2023 07:15:14 PM EDT, nicolas@issabel.com
*/
require_once '/var/lib/asterisk/agi-bin/phpagi-asmanager.php';

define('VOICEMAIL_CONFIG', '/etc/asterisk/voicemail.conf');

class paloSantoExtensionsBatch
{
    private $_amportal;
    private $_astconfig;
    private $_DB;
    var $errMsg;

    private $_colRequeridas = array('name', 'extension', 'secret', 'tech');
    private $_batch = array();
    private $_numSipTranslated = 0;

    /**
     * Procedimiento para reunir en un solo lugar el título a asignar a cada
     * etiqueta interna
     *
     * @return  arreglo tag=>título
     */
    function getFieldTitles()
    {
        return array(
            'name'                  => 'Display Name',
            'extension'             => 'User Extension',
            'directdid'             => 'Direct DID',
            'outboundcid'           => 'Outbound CID',
            'callwaiting'           => 'Call Waiting',
            'secret'                => 'Secret',
            'voicemail'             => 'Voicemail Status',
            'vm_secret'             => 'Voicemail Password',
            'email_address'         => 'VM Email Address',
            'pager_email_address'   => 'VM Pager Email Address',
            'vm_options'            => 'VM Options',
            'email_attachment'      => 'VM Email Attachment',
            'play_cid'              => 'VM Play CID',
            'play_envelope'         => 'VM Play Envelope',
            'delete_vmail'          => 'VM Delete Vmail',
            'context'               => 'Context',
            'tech'                  => 'Tech',
            'nat'                   => 'Nat',
            'port'                  => 'Port',
            'callgroup'             => 'Callgroup',
            'pickupgroup'           => 'Pickupgroup',
            'disallow'              => 'Disallow',
            'allow'                 => 'Allow',
            'deny'                  => 'Deny',
            'permit'                => 'Permit',
            'recording_in_external' => 'Record Incoming External',
            'recording_out_external'=> 'Record Outgoing External',
            'recording_in_internal' => 'Record Incoming Internal',
            'recording_out_internal'=> 'Record Outgoing Internal',
            'recording_ondemand'    => 'Record On Demand',
            'recording_priority'    => 'Record Priority',
            'dtlscertfile'          => 'DTLS Certificate File',
            'dtlsprivatekey'        => 'DTLS Private Key',
            'dtlscafile'            => 'DTLS Certificate Authority File',
            'encryption'            => 'Media Encryption',
            'message_context'       => 'Message Context',
            'subscribe_context'     => 'Subscribe Context',
            'allow_subscribe'       => 'Allow Subscribe',
            'max_contacts'          => 'Max Contacts',
            'qualify_timeout'       => 'Qualify Timeout',
            'authenticate_qualify'  => 'Authenticate Qualify',
            'accountcode'           => 'Accountcode',
            'transport'             => 'Transport',
            'rtcp_mux'              => 'RTCP Mux',
            'media_use_received_transport' =>  'Media Use Received Transport',
            'direct_media'          => 'Direct Media',
            'avpf'                  => 'Enable Audio Video Profile',
            'force_avp'             => 'Force Audio Video Profile',
            'icesupport'            => 'ICE Support',
            'dtlsverify'            => 'DTLS Verify',
            'dtlsenable'            => 'Enable DTLS',
	    'dtlssetup'             => 'DTLS Setup',
	    'stir_shaken'           => 'STIR Shaken',
	    'force_rport'           => 'Force RPort',
	    'rtp_symmetric'         => 'RTP Symmetric',



        );
    }



    function __construct(&$pDB, $arrAST, $arrAMP)
    {
        $this->_amportal = $arrAMP;
        $this->_astconfig = $arrAST;

        // Se recibe como parámetro una referencia a una conexión paloDB
        if (is_object($pDB)) {
            $this->_DB =& $pDB;
            $this->errMsg = $this->_DB->errMsg;
        } else {
            $dsn = (string)$pDB;
            $this->_DB = new paloDB($dsn);

            if (!$this->_DB->connStatus) {
                $this->errMsg = $this->_DB->errMsg;
                // debo llenar alguna variable de error
            } else {
                // debo llenar alguna variable de error
            }
        }
    }

    /**
     * Procedimiento para leer la información de todas las extensiones del
     * sistema, y devolver la lista. Esta función se usa para la descarga CSV.
     *
     * @return  NULL en caso de error, o un arreglo con la siguiente estructura:
            [extension] => 1086
            [name] => P Cuenta SIP
            [outboundcid] =>
            [tech] => pjsip
            [parameters] => Array
                (
                    [dtmfmode] => rfc2833
                    [canreinvite] => no
                    [context] => from-internal
                    [secret] => 1086pppp
                    [port] => 5060
                    [nat] => yes
                    [qualify] => yes
                    [callgroup] =>
                    [pickupgroup] =>
                    [disallow] =>
                    [allow] =>
                    [dial] => PJSIP/1086
                    [accountcode] =>
                    [type] => friend
                    [host] => dynamic
                    [mailbox] => 1086@device
                    [deny] => 0.0.0.0/0.0.0.0
                    [permit] => 0.0.0.0/0.0.0.0
                    [account] => 1086
                    [callerid] => device <1086>
                    [recording_in_external] => enabled|dontcare|disabled
                    [recording_out_external] => enabled|dontcare|disabled
                    [recording_in_internal] => enabled|dontcare|disabled
                    [recording_out_internal] => enabled|dontcare|disabled
                    [recording_ondemand] => enabled|disabled
                    [recording_priority] => 10
                )

            [callwaiting] => DISABLED
            [directdid] =>
            [voicemail] => disable
            [vm_secret] =>
            [email_address] =>
            [pager_email_address] =>
            [vm_options] =>
            [email_attachment] => no
            [play_cid] => no
            [play_envelope] => no
            [delete_vmail] => no
     *
     */
    function queryExtensions()
    {
        $astman = new AGI_AsteriskManager();
        if (!$astman->connect("127.0.0.1", 'admin' , obtenerClaveAMIAdmin())) {
            $this->errMsg = "Error connect AGI_AsteriskManager";
            return NULL;
        }

        // Lista básica de extensiones
        $sql = 'SELECT u.extension, u.name, u.outboundcid, d.tech '.
            'FROM users u, devices d WHERE u.extension = d.id';
        $recordset = $this->_DB->fetchTable($sql, TRUE);
        if (!is_array($recordset)) {
            $this->errMsg = $this->_DB->errMsg;
            return NULL;
        }

        // Parámetros de las extensiones
        $sql =  '(SELECT "sip" AS tech, id, keyword, data FROM sip) UNION '.
                '(SELECT "iax2" AS tech, id, keyword, data FROM iax)';
        $r = $this->_DB->fetchTable($sql, TRUE);
        if (!is_array($r)) {
            $this->errMsg = $this->_DB->errMsg;
            return NULL;
        }
        $prop = array();
        foreach ($r as $tupla) {
            $prop[$tupla['tech']][$tupla['id']][$tupla['keyword']] = $tupla['data'];
        }
        unset($r);

        // Parámetros de llamada en espera
        $callwait = array();
        foreach ($astman->database_show('CW') as $cw_key => $status) {
            // [/CW/5011] => ENABLED
            $regs = NULL;
            if (preg_match('|^/CW/(\w+)|', $cw_key, $regs)) $callwait[$regs[1]] = $status;
        }

        $recording = array();
        foreach ($astman->database_show('AMPUSER') as $ampuser_key => $status) {
            $regs = NULL;
            if (trim($status) != '' &&
                preg_match('|^/AMPUSER/(\w+)/recording(/(\w+)(/(\w+))?)?|', $ampuser_key, $regs)) {
                if (!isset($recording[$regs[1]])) {
                    // Valores por omisión para extensión
                    $recording[$regs[1]] = array(
                        'recording_in_external'     =>  'dontcare',
                        'recording_out_external'    =>  'dontcare',
                        'recording_in_internal'     =>  'dontcare',
                        'recording_out_internal'    =>  'dontcare',
                        'recording_ondemand'        =>  'disabled',
                        'recording_priority'        =>  10,
                    );
                }
                if (!isset($regs[2])) {
                    // out=Adhoc|in=Adhoc
                    // TODO: implementar mapeo no trivial
                } else {
                    $key = 'recording_'.$regs[3].(isset($regs[5]) ? '_'.$regs[5] : '');
                    if (isset($recording[$regs[1]][$key])) {
                        $recording[$regs[1]][$key] = $status;
                    }
                }
            }
        }

        // Se carga la totalidad de voicemail.conf
        $voicemailData = array();
        foreach (file(VOICEMAIL_CONFIG) as $s) {
           $regs = NULL;
           if (preg_match('/^\s*(\d+)\s*=>\s*(.+)/', trim($s), $regs)) {
               $vmext = $regs[1];
               $fields = array_map('trim', explode(',', $regs[2]));
               $properties = array(
                   'vm_secret'              => $fields[0],
                   'email_address'          => $fields[2],
                   'pager_email_address'    => $fields[3],
               );
               $fields = array_map('trim', explode('|', $fields[4]));
               foreach ($fields as $propval) {
                   $regs = NULL;
                   if (preg_match('/^(.+)=(.+)$/', $propval, $regs))
                       $properties[$regs[1]] = $regs[2];
               }
               $voicemailData[$vmext] = $properties;
           }
        }

        // Combinar todo
        for ($i = 0; $i < count($recordset); $i++) {
            $tech = $recordset[$i]['tech'];
            $ext = $recordset[$i]['extension'];
            $recordset[$i] = array_merge($recordset[$i], array(
                'callwaiting'           =>  (isset($callwait[$ext])
                                            ? $callwait[$ext]
                                            : 'DISABLED'),
                'directdid'             =>  $this->_queryDIDByExt($ext),
                'voicemail'             => 'disable',
                'vm_secret'             => '',
                'email_address'         => '',
                'pager_email_address'   => '',
                'vm_options'            =>  '',
                'email_attachment'      => 'no',
                'play_cid'              => 'no',
                'play_envelope'         => 'no',
                'delete_vmail'          => 'no',
                'parameters'            =>  array(),
            ));

            if($tech=='pjsip') { $tech='sip'; }

            if (isset($prop[$tech][$ext]))   { 
                $recordset[$i]['parameters'] = $prop[$tech][$ext];
            }

            if (isset($recording[$ext]))
                $recordset[$i]['parameters'] = array_merge($recordset[$i]['parameters'], $recording[$ext]);

            if (isset($voicemailData[$ext])) {
                $recordset[$i]['voicemail'] = 'enabled';
                $vmprop = $voicemailData[$ext];
                foreach (array(
                        'vm_secret'             => 'vm_secret',
                        'email_address'         => 'email_address',
                        'pager_email_address'   => 'pager_email_address',
                        'attach'                => 'email_attachment',
                        'saycid'                => 'play_cid',
                        'envelope'              => 'play_envelope',
                        'delete'                => 'delete_vmail',
                    ) as $k1 => $k2) {
                    if (isset($vmprop[$k1])) {
                        $recordset[$i][$k2] = $vmprop[$k1];
                        unset($vmprop[$k1]);
                    }
                }
                $vmoptions = array();
                foreach ($vmprop as $k => $v) $vmoptions[] = "$k=$v";
                $recordset[$i]['vm_options'] = implode('|', $vmoptions);
            }
        }
        $astman->disconnect();
        return $recordset;
    }

    private function _queryDIDByExt($extension)
    {
        $sql = 'SELECT description, extension FROM incoming WHERE destination LIKE ?';
        $tupla = $this->_DB->getFirstRowQuery($sql, TRUE, array("%$extension%"));
        if (!is_array($tupla)) {
            $this->errMsg = $this->_DB->errMsg;
            return "";
        }
        if (!empty($tupla['extension'])) return $tupla['extension'];
        if (!empty($tupla['description'])) return $tupla['description'];
        return '';
    }

    /**
     * Procedimiento para cargar extensiones desde un archivo CSV. Las claves de
     * las opciones de la extensión se deducen a partir de las cabeceras de la
     * primera fila. La mayoría de las validaciones sobre los valores de las
     * propiedades se delegan a addExtension()
     *
     * @param   string  $sFilePath  Ruta al archivo CSV a procesar
     *
     * @return  bool    VERDADERO en carga exitosa, FALSO en error
     */
    function loadExtensionsCSV($sFilePath)
    {
        $hArchivo = fopen($sFilePath, 'r');
        if (!$hArchivo) {
            $this->errMsg = _tr("The file is incorrect or empty") .": $sFilePath";
            return FALSE;
        }

        // Lista de cabeceras y el campo correspondiente de propiedad
        $fieldTags = array_flip($this->getFieldTitles());

        // Construir mapa de posición de columna a clave correspondiente
        $mapaCol = array();
        $tupla = fgetcsv($hArchivo, 4096, ',', '"', '');
        if (!is_array($tupla)) $tupla = array();
        foreach ($tupla as $i => $h) {
            if (isset($fieldTags[$h])) $mapaCol[$i] = $fieldTags[$h];
        }

        $exito = TRUE;

        // Verificación de columnas requeridas
        if ($exito) {
            if (count(array_intersect($this->_colRequeridas, $mapaCol)) < 4) {
                $this->errMsg = _tr("Verify the header") ." - ".
                    _tr("At minimum there must be the columns").
                    ": \"Display Name\", \"User Extension\", \"Secret\", \"Tech\"";
                $exito = FALSE;
            }
        }

        // Cargar el resto del archivo
        if ($exito) {
            $numLinea = 2;
            while ($exito && $tupla = fgetcsv($hArchivo, 4096, ',', '"', '')) {
                $extension = array('line_number' => $numLinea);
                foreach ($tupla as $i => $v) {
                    if (isset($mapaCol[$i]) && is_string($v) && trim($v) != '') $extension[$mapaCol[$i]] = trim($v);
                }

                if (!$this->addExtension($extension)) {
                    $this->errMsg = _tr('Line')." $numLinea: ".$this->errMsg;
                    $exito = FALSE;
                }

                $numLinea++;
            }
        }

        fclose($hArchivo);
        return $exito;
    }

    function getNumBatch() { return count($this->_batch); }

    /**
     * Procedimiento para agregar una nueva extensión a la lista de extensiones
     * a procesar, luego de validar que sus propiedades sean consistentes.
     *
     * @param   array   $extension  Tupla de las propiedades de la extensión
     *
     * @return  bool    VERDADERO si la extensión nueva se acepta, FALSO si no.
     */
    function addExtension($extension)
    {
        $numLinea = isset($extension['line_number']) ? $extension['line_number'] : _tr('(unavailable)');

        // Valores por omisión
        if (!isset($extension['deny'])) $extension['deny'] = '0.0.0.0/0.0.0.0';
        if (!isset($extension['permit'])) $extension['permit'] = '0.0.0.0/0.0.0.0';
        if (!isset($extension['context'])) $extension['context'] = 'from-internal';

        foreach (array('recording_in_external', 'recording_out_external',
            'recording_in_internal', 'recording_out_internal') as $k) {
            if (!isset($extension[$k])) $extension[$k] = 'dontcare';
            $extension[$k] = strtolower($extension[$k]);
            if ($extension[$k] == 'enabled') $extension[$k] = 'always';
            if ($extension[$k] == 'disabled') $extension[$k] = 'never';
            if (!in_array($extension[$k], array('always', 'dontcare', 'never')))
                $extension[$k] = 'dontcare';
        }
        if (!isset($extension['recording_ondemand'])) $extension['recording_ondemand'] = 'disabled';
        $extension['recording_ondemand'] = strtolower($extension['recording_ondemand']);
        if (!in_array($extension['recording_ondemand'], array('enabled', 'disabled')))
            $extension['recording_ondemand'] = 'disabled';
        if (!isset($extension['recording_priority']) ||
            !ctype_digit($extension['recording_priority']))
            $extension['recording_priority'] = 10;
        if ($extension['recording_priority'] < 0 || $extension['recording_priority'] > 20)
            $extension['recording_priority'] = 10;

        // TODO: mapear parámetros antiguos 'record_in', 'record_out' Adhoc|Always|Never

        $extension['voicemail'] = (isset($extension['voicemail']) &&
            stripos($extension['voicemail'], 'enable') === 0)
            ? 'enable' : 'disable';
        $extension['callwaiting'] = (isset($extension['callwaiting']) &&
            stripos($extension['callwaiting'], 'ENABLE') === 0)
            ? 'ENABLED' : 'DISABLED';

        // Esta transformación estaba presente en implementación anterior
        if (isset($extension['outboundcid'])) {
            $extension['outboundcid'] = str_replace('“', '"', $extension['outboundcid']);
            $extension['outboundcid'] = str_replace('”', '"', $extension['outboundcid']);
        }

        if (!isset($extension['extension'])) {
            $this->errMsg = _tr("Can't exist a extension empty. Line").": $numLinea";
            return FALSE;
        }
        if (!isset($extension['name'])) {
            $this->errMsg = _tr("Can't exist a display name empty. Line").": $numLinea";
            return FALSE;
        }
        if (!isset($extension['tech'])) {
            $this->errMsg = _tr("Can't exist a technology empty. Line").": $numLinea";
            return FALSE;
        }
        if (!isset($extension['secret']) || !$this->_valida_password($extension['secret'])) {
            $this->errMsg = _tr("Secret weak. Line").": $numLinea";
            return FALSE;
        }
        $extension['tech'] = strtolower($extension['tech']);
        if (!in_array($extension['tech'], array('sip', 'iax', 'iax2', 'pjsip'))) {
            $this->errMsg = _tr("Error, extension")." ".$extension['extension'].
                " "._tr("has a wrong tech in line")." $numLinea "._tr("Tech must be pjsip or iax2 (sip is imported as pjsip)");
            return FALSE;
        }
        if ($extension['tech'] == 'iax') $extension['tech'] = 'iax2';
        if ($extension['tech'] == 'sip') {
            // chan_sip no existe en Asterisk 21+: las filas SIP heredadas se importan como PJSIP
            $extension = $this->_translateLegacySip($extension);
        }

        // Ninguno de los valores admite saltos de línea
        foreach ($extension as $k => $v) {
            if (strpbrk($v, "\r\n") !== FALSE) {
                $this->errMsg = _tr('Newlines not allowed for field').": $k";
                return FALSE;
            }
        }

        // El número de extensión debe ser numérico
        if (!ctype_digit($extension['extension'])) {
            $this->errMsg = _tr('Invalid extension, must be numeric');
            return FALSE;
        }

        // Si el password de voicemail está definido, debe ser numérico (Tlania bug #1238)
        if (isset($extension['vm_secret']) && !ctype_digit($extension['vm_secret'])) {
            $this->errMsg = _tr('Voicemail password must be numeric');
            return FALSE;
        }

        // Los valores de deny y permit deben ser IPs válidas
        $pattern = "/^(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]\d|\d)(?:[.](?:25[0-5]|2[0-4]\d|1\d\d|[1-9]\d|\d)){3}\/(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]\d|\d)(?:[.](?:25[0-5]|2[0-4]\d|1\d\d|[1-9]\d|\d)){3}$/";
        foreach (array('deny', 'permit') as $k) {
            $ipmasklist = explode('&', $extension[$k]);
            foreach ($ipmasklist as $ipmask) {
                if ($ipmask != '0.0.0.0/0.0.0.0' && !preg_match($pattern, $ipmask)) {
                    $this->errMsg = _tr('Invalid IP/mask for field').": $k";
                    return FALSE;
                }
            }
        }

        // No se admiten extensiones repetidas
        if (isset($this->_batch[$extension['extension']])) {
            $n2 = isset($this->_batch[$extension['extension']]['line_number'])
                ? $this->_batch[$extension['extension']]['line_number']
                : _tr('(unavailable)');
            $this->errMsg = _tr("Error, extension")." ".$extension['extension'].
                " "._tr("repeat in lines")." $n2";
            return FALSE;
        }

        $this->_batch[$extension['extension']] = $extension;
        if (!empty($extension['translated_from_sip'])) $this->_numSipTranslated++;

        return TRUE;
    }

    /**
     * Número de extensiones aceptadas cuya tecnología en el CSV era la heredada 'sip' y que se
     * escribirán como dispositivos PJSIP.
     */
    function getNumSipTranslated() { return $this->_numSipTranslated; }

    /**
     * Convierte una fila de CSV con la tecnología heredada chan_sip en una fila PJSIP: la tecnología pasa a
     * 'pjsip', la lista de transportes de chan_sip ("udp", "ws,wss,udp", "no") pasa a ser el
     * nombre de transporte PJSIP de tlaniaPBX, y encryption=yes de chan_sip pasa a SDES.
     */
    private function _translateLegacySip($extension)
    {
        $extension['tech'] = 'pjsip';
        $extension['translated_from_sip'] = TRUE;
        if (isset($extension['transport'])) {
            $extension['transport'] = $this->_pjsipTransport($extension['transport']);
        }
        if (isset($extension['encryption'])) {
            $enc = strtolower($extension['encryption']);
            if ($enc == 'yes') $extension['encryption'] = 'sdes';
            elseif (!in_array($enc, array('no', 'sdes', 'dtls'))) $extension['encryption'] = 'no';
        }
        return $extension;
    }

    /**
     * Asigna un valor de transporte a uno de los transportes PJSIP que define tlaniaPBX
     * (transport-udp|tcp|tls|ws|wss). Los valores desconocidos recaen en transport-udp,
     * el valor por defecto de tlaniaPBX para dispositivos PJSIP nuevos.
     */
    private function _pjsipTransport($transport)
    {
        $valid = array('transport-udp', 'transport-tcp', 'transport-tls', 'transport-ws', 'transport-wss');
        $transport = strtolower(trim((string)$transport));
        if (in_array($transport, $valid)) return $transport;
        $first = trim(strtok($transport, ','));
        if (in_array('transport-'.$first, $valid)) return 'transport-'.$first;
        return 'transport-udp';
    }

    /**
     * Procedimiento para validar un Secret de cuenta de SIP/IAX. La regla usada
     * por TlaniaPBX es: el secreto debe ser de al menos 6 caracteres, y debe de
     * tener al menos dos dígitos y dos letras. Pero se admiten caracteres
     * arbitrarios fuera de estas restricciones.
     *
     * @param   string  $Secret Secreto a validar
     *
     * @return  VERDADERO si el secreto es válido, FALSO si no.
     */
    private function _valida_password($Secret)
    {
        if(strlen($Secret) <= 5)
            return false;

        return (preg_match('/[[:alpha:]].*[[:alpha:]]/', $Secret)
            && preg_match('/[[:digit:]].*[[:digit:]]/', $Secret));
    }

    /**
     * Procedimiento para realizar todos los cambios correspondientes a las
     * extensiones agregadas con addExtension().
     *
     * @return  bool    VERDADERO en caso de éxito, FALSO si fallo.
     */
    function applyExtensions()
    {
        ksort($this->_batch);

        $astman = new AGI_AsteriskManager();
        if (!$astman->connect("127.0.0.1", 'admin' , obtenerClaveAMIAdmin())) {
            $this->errMsg = "Error connect AGI_AsteriskManager";
            return FALSE;
        }

        $exito = TRUE;
        $this->_DB->beginTransaction();

        if ($exito) foreach ($this->_batch as $extension) {
            $exito = $this->_updateTechDevices($extension); if (!$exito) break;
            $exito = $this->_updateUsers($extension); if (!$exito) break;
            $exito = $this->_updateDevices($extension); if (!$exito) break;
            $exito = $this->_updateDirectDID($extension); if (!$exito) break;
            $exito = $this->_updateCallWaiting($extension, $astman); if (!$exito) break;
            $exito = $this->_updateAsteriskDB($extension, $astman); if (!$exito) break;
        }

        if ($exito) $exito = $this->_updateVoicemailConf();

        // Aplicar cambios a la base de datos
        if (!$exito) {
            $this->_DB->rollBack();
            return FALSE;
        }
        $this->_DB->commit();

        $exito = $this->_recargarAsterisk($astman);
        $astman->disconnect();
        return $exito;
    }

    /**
     * Valor de un ajuste de amportal.conf tal como lo lee paloConfig, o $default si no está definido.
     */
    private function _ampConf($key, $default)
    {
        return (isset($this->_amportal[$key]['valor']) && $this->_amportal[$key]['valor'] !== '')
            ? $this->_amportal[$key]['valor'] : $default;
    }

    /**
     * Cadena de marcado del dispositivo: PJSIP/<ext> o IAX2/<ext>.
     */
    private function _dialString($extension)
    {
        return (($extension['tech'] == 'iax2') ? 'IAX2/' : 'PJSIP/').$extension['extension'];
    }

    /**
     * Filas (keyword => data) de la tabla sip/iax de una extensión.
     *
     * Para PJSIP es exactamente el conjunto de palabras clave que la GUI de tlaniaPBX guarda para un nuevo
     * dispositivo pjsip (campos devinfo_* de la tecnología 'pjsip' de core, tal como los guarda
     * core_devices_addsip($account, 'pjsip'), más sus 'account' y
     * 'callerid' finales), con los mismos valores por defecto (ajustes DEVICE_* de amportal.conf).
     */
    /* $existing: keyword => data ya almacenados para este dispositivo. Un ajuste que el
     * CSV no incluye conserva ese valor en lugar del valor por defecto. */
    private function _buildTechProperties($extension, array $existing = array())
    {
        $ext = $extension['extension'];
        $v = function ($key, $default, $keyword = NULL) use ($extension, $existing) {
            if (isset($extension[$key])) return $extension[$key];
            if (!is_null($keyword) && isset($existing[$keyword])) return $existing[$keyword];
            return $default;
        };

        if ($extension['tech'] == 'iax2') {
            return array(
                'callerid'      =>  'device <'.$ext.'>',
                'account'       =>  $ext,
                'mailbox'       =>  $ext.(($extension['voicemail'] == 'enable') ? '@default' : '@device'),
                'accountcode'   =>  $v('accountcode', ''),
                'allow'         =>  $v('allow', ''),
                'disallow'      =>  $v('disallow', ''),
                'qualify'       =>  'yes',
                'type'          =>  'friend',
                'host'          =>  'dynamic',
                'context'       =>  $extension['context'],
                'secret'        =>  $extension['secret'],
                'deny'          =>  $extension['deny'],
                'permit'        =>  $extension['permit'],
                'nat'           =>  $v('nat', ''),
                'dial'              =>  'IAX2/'.$ext,
                'port'              =>  4569,
                'requirecalltoken'  =>  'yes',
                'setvar'            =>  'REALCALLERIDNUM='.$ext,
                'transfer'  =>  'yes',
            );
        }

        // PJSIP (tlaniaPBX core functions.inc.php, devtechs 'pjsip')
        return array(
            'secret'                       =>  $extension['secret'],
            'dtmfmode'                     =>  $v('dtmfmode', 'rfc2833', 'dtmfmode'),
            'context'                      =>  $extension['context'],
            'trustrpid'                    =>  $this->_ampConf('DEVICE_SIP_TRUSTRPID', 'yes'),
            'sendrpid'                     =>  $this->_ampConf('DEVICE_SIP_SENDRPID', 'no'),
            'qualifyfreq'                  =>  $this->_ampConf('DEVICE_SIP_QUALIFYFREQ', '60'),
            'transport'                    =>  $this->_pjsipTransport($v('transport', 'transport-udp')),
            'rtcp_mux'                     =>  $v('rtcp_mux', 'no', 'rtcp_mux'),
            'callgroup'                    =>  $v('callgroup', $this->_ampConf('DEVICE_CALLGROUP', ''), 'callgroup'),
            'pickupgroup'                  =>  $v('pickupgroup', $this->_ampConf('DEVICE_PICKUPGROUP', ''), 'pickupgroup'),
            'disallow'                     =>  $v('disallow', $this->_ampConf('DEVICE_DISALLOW', ''), 'disallow'),
            'allow'                        =>  $v('allow', $this->_ampConf('DEVICE_ALLOW', ''), 'allow'),
            'dial'                         =>  'PJSIP/'.$ext,
            'accountcode'                  =>  $v('accountcode', '', 'accountcode'),
            'mailbox'                      =>  $ext,
            'deny'                         =>  $extension['deny'],
            'permit'                       =>  $extension['permit'],
            'ice_support'                  =>  $v('icesupport', 'no', 'ice_support'),
            'use_avpf'                     =>  $v('avpf', 'no', 'use_avpf'),
            'dtls_cert_file'               =>  $v('dtlscertfile', '', 'dtls_cert_file'),
            'dtls_private_key'             =>  $v('dtlsprivatekey', '', 'dtls_private_key'),
            'dtls_ca_file'                 =>  $v('dtlscafile', '', 'dtls_ca_file'),
            'dtls_setup'                   =>  $v('dtlssetup', 'actpass', 'dtls_setup'),
            'dtls_verify'                  =>  $v('dtlsverify', 'no', 'dtls_verify'),
            'media_encryption'             =>  $v('encryption', 'no', 'media_encryption'),
            'message_context'              =>  $v('message_context', '', 'message_context'),
            'subscribe_context'            =>  $v('subscribe_context', '', 'subscribe_context'),
            'allow_subscribe'              =>  $v('allow_subscribe', 'yes', 'allow_subscribe'),
            'stir_shaken'                  =>  $v('stir_shaken', 'off', 'stir_shaken'),
            'nat'                          =>  $v('nat', $this->_ampConf('DEVICE_SIP_NAT', 'no'), 'nat'),
            'max_contacts'                 =>  $v('max_contacts', '1', 'max_contacts'),
            'remove_existing'              =>  'no',
            'qualify_timeout'              =>  $v('qualify_timeout', '3.0', 'qualify_timeout'),
            'authenticate_qualify'         =>  $v('authenticate_qualify', 'no', 'authenticate_qualify'),
            'direct_media'                 =>  $v('direct_media', $this->_ampConf('DEVICE_SIP_CANREINVITE', 'no'), 'direct_media'),
            'media_use_received_transport' =>  $v('media_use_received_transport', 'no', 'media_use_received_transport'),
            'outbound_proxy'               =>  '',
            'account'                      =>  $ext,
            'callerid'                     =>  $extension['name'].' <'.$ext.'>',
        );
    }

    private function _updateTechDevices($extension)
    {
        $prop = $this->_buildTechProperties($extension);

        if ($extension['tech'] == 'pjsip') {
            // los ajustes que el CSV no incluye conservan su valor almacenado
            $existing = array();
            $rows = $this->_DB->fetchTable('SELECT keyword, data FROM sip WHERE id = ?', TRUE, array($extension['extension']));
            if (is_array($rows)) foreach ($rows as $r) {
                if (isset($r['keyword'])) $existing[$r['keyword']] = $r['data'];
            }
            $prop = $this->_buildTechProperties($extension, $existing);
            /* Como el guardado de un dispositivo en tlaniaPBX (core_devices_delsip + core_devices_addsip):
             * se reemplaza toda fila anterior de este id, de modo que las palabras clave obsoletas de chan_sip
             * (host, port, type, username...) no acaben en pjsip.conf. */
            foreach (array('DELETE FROM iax WHERE id = ?', 'DELETE FROM sip WHERE id = ?') as $sqlborrar) {
                if (!$this->_DB->genQuery($sqlborrar, array($extension['extension']))) {
                    $this->errMsg = $this->_DB->errMsg;
                    return FALSE;
                }
            }
            $sqlinsert = 'INSERT INTO sip (id, keyword, data, flags) VALUES (?, ?, ?, ?)';
            $flag = 2;  // tlaniaPBX omite las filas con flags = 1 al generar pjsip.conf
            foreach ($prop as $k => $v) {
                if (!$this->_DB->genQuery($sqlinsert, array($extension['extension'], $k, $v, $flag++))) {
                    $this->errMsg = "Ext: {$extension['extension']} - "._tr('Error updating Tech').': '.$this->_DB->errMsg;
                    return FALSE;
                }
            }
            return TRUE;
        }

        /* IAX2: se elimina la misma extensión presente en la tabla sip y luego cada
         * propiedad se actualiza o se inserta */
        if (!$this->_DB->genQuery('DELETE FROM sip WHERE id = ?', array($extension['extension']))) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        $sqlleer = "SELECT COUNT(*) AS n FROM iax WHERE id = ? AND keyword = ?";
        $sqlupdate = "UPDATE iax SET data = ?, flags = ? WHERE id = CAST(? AS CHAR) AND keyword = ?";
        $sqlinsert = "INSERT INTO iax (data, id, keyword, flags) VALUES (?, ?, ?, ?)";

        // Como core_devices_addiax2(): los flags empiezan en 2, tlaniaPBX omite las filas con flags = 1
        // cuando genera iax_additional.conf
        $flag = 1;
        foreach ($prop as $k => $v) {
            $flag++;
            $tupla = $this->_DB->getFirstRowQuery($sqlleer, TRUE, array($extension['extension'], $k));
            if (!is_array($tupla)) {
                $this->errMsg = $this->_DB->errMsg;
                return FALSE;
            }
            $r = $this->_DB->genQuery(
                (($tupla['n'] > 0) ? $sqlupdate : $sqlinsert),
                ($tupla['n'] > 0)
                    ? array($v, $flag, $extension['extension'], $k)
                    : array($v, $extension['extension'], $k, $flag));
            if (!$r) {
                $this->errMsg = "Ext: {$extension['extension']} - "._tr('Error updating Tech').': '.$this->_DB->errMsg;
                return FALSE;
            }
        }
        return TRUE;
    }

    private function _updateUsers($extension)
    {
        $tupla = $this->_DB->getFirstRowQuery(
            'SELECT COUNT(*) AS n FROM users WHERE extension = ?',
            TRUE, array($extension['extension']));
        if (!is_array($tupla)) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        $sql = ($tupla['n'] > 0)
            ? 'UPDATE users SET name = ?, voicemail = ?, recording = ?, outboundcid = ? '.
              'WHERE extension = ?'
            : 'INSERT INTO users (password, ringtimer, noanswer, mohclass, sipname, '.
                    'name, voicemail, recording, outboundcid, extension) '.
              'VALUES ("", 0, "", "default", "", ?, ?, ?, ?, ?)';
        $params = array(
            $extension['name'],
            ($extension['voicemail'] == 'enable') ? 'default' : 'novm',
            //TlaniaPBX 2.11: recording ya no se usa en mysql sino en astdb
            //'out='.$extension['record_out'].'|in='.$extension['record_in'],
            '',
            isset($extension['outboundcid']) ? $extension['outboundcid'] : '',
            $extension['extension']);
        if (!$this->_DB->genQuery($sql, $params)) {
            $this->errMsg = "Ext: {$extension['extension']} - "._tr('Error updating Users').': '.$this->_DB->errMsg;
            return FALSE;
        }
        return TRUE;
    }

    private function _updateDevices($extension)
    {
        $dial = $this->_dialString($extension);

        $tupla = $this->_DB->getFirstRowQuery(
            'SELECT COUNT(*) AS n FROM devices WHERE id = ?',
            TRUE, array($extension['extension']));
        if (!is_array($tupla)) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        $sql = ($tupla['n'] > 0)
            ? 'UPDATE devices SET tech = ?, dial = ?, description = ?, user = ? WHERE id = ?'
            : 'INSERT INTO devices (devicetype, emergency_cid, tech, dial, description, user, id) '.
              'VALUES ("fixed", "", ?, ?, ?, ?, ?)';
        $params = array(
            $extension['tech'],
            $dial,
            $extension['name'],
            $extension['extension'],
            $extension['extension']);
        if (!$this->_DB->genQuery($sql, $params)) {
            $this->errMsg = "Ext: {$extension['extension']} - "._tr('Error updating Devices').': '.$this->_DB->errMsg;
            return FALSE;
        }
        return TRUE;
    }

    private function _updateDirectDID($extension)
    {
        if (!isset($extension['directdid'])) return TRUE;

        $tupla = $this->_DB->getFirstRowQuery(
            'SELECT COUNT(*) AS n FROM incoming WHERE destination LIKE ?',
            TRUE, array('%'.$extension['extension'].'%'));
        if (!is_array($tupla)) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        if ($tupla['n'] > 0) {
            $sql = 'UPDATE incoming SET extension = ?, description = ?, destination = ? '.
                   'WHERE destination LIKE ? LIMIT 1';
            $params = array(
                $extension['directdid'],
                $extension['directdid'],
                'from-did-direct,'.$extension['extension'].',1',
                '%'.$extension['extension'].'%');
        } else {
            // mohclass es NOT NULL sin valor por defecto: el modo SQL estricto
            // (MariaDB >= 10.2.4) rechaza la fila cuando se omite
            $sql = 'INSERT INTO incoming (cidnum, extension, description, destination, '.
                        'privacyman, alertinfo, ringing, mohclass, grppre, delay_answer, '.
                        'pricid, pmmaxretries, pmminlength) '.
                   'VALUES ("", ?, ?, ?, 0, "", "", "default", "", 0, "", "", "")';
            $params = array(
                $extension['directdid'],
                $extension['directdid'],
                'from-did-direct,'.$extension['extension'].',1');
        }
        if (!$this->_DB->genQuery($sql, $params)) {
            $this->errMsg = "Ext: {$extension['extension']} - "._tr('Error to insert or update Direct DID').': '.$this->_DB->errMsg;
            return FALSE;
        }
        return TRUE;
    }

    private function _updateCallWaiting($extension, $astman)
    {
        return ($extension['callwaiting'] == 'ENABLED')
            ? $astman->database_put('CW', $extension['extension'], 'ENABLED')
            : $astman->database_del('CW', $extension['extension']);
    }

    private function _updateAsteriskDB($extension, $astman)
    {
        $dial = $this->_dialString($extension);

        $dbprops = array(
            'AMPUSER'   => array(
                'cidname'       =>  '"'.$extension['name'].'"',
                'cidnum'        =>  $extension['extension'],
                'device'        =>  $extension['extension'],
                'noanswer'      =>  '',
                'outboundcid'   =>  str_replace(
                                        array('"', ' '), array("'", ''),
                                        isset($extension['outboundcid']) ? $extension['outboundcid'] : ''),
                'password'      =>  '',
                'ringtimer'     =>  0,
                'voicemail'     =>  ($extension['voicemail'] == 'enable') ? 'default' : 'novm',

                // Parámetros obsoletos en TlaniaPBX 2.11
                //'recording'     =>  'out='.$extension['record_out'].'|in='.$extension['record_in'],
                'recording'     =>  '',

                // TlaniaPBX 2.11: nuevos parámetros (dontcare|always|never)
                'recording/in/external' =>  $extension['recording_in_external'],
                'recording/in/internal' =>  $extension['recording_in_internal'],
                'recording/out/external'=>  $extension['recording_out_external'],
                'recording/out/internal'=>  $extension['recording_out_internal'],
                'recording/ondemand'    =>  $extension['recording_ondemand'],
                'recording/priority'    =>  $extension['recording_priority'], // 1..20 default 10

                // TlaniaPBX 2.11: por ahora las siguientes propiedades no se setean desde archivo
                'answermode'            =>  'disabled',
                'cfringtimer'           =>  0,
                'concurrency_limit'     =>  0,
                'language'              =>  '',
                'queues/qnostate'       =>  'usestate',
            ),
            'DEVICE'    => array(
                'default_user'  =>  $extension['extension'],
                'dial'          =>  $dial,
                'type'          =>  'fixed',
                'user'          =>  $extension['extension'],
            ),
        );
        foreach ($dbprops as $family => $keyvals) foreach ($keyvals as $key => $value) {
            if (!$astman->database_put($family, $extension['extension'].'/'.$key, $value)) {
                $this->errMsg = "Ext: {$extension['extension']} - "._tr('Error processing Database Family');
                return FALSE;
            }
        }
        return TRUE;
    }

    private function _updateVoicemailConf()
    {
        $lineas = file(VOICEMAIL_CONFIG);
        if ($lineas === FALSE) {
            $this->errMsg = _tr('Failed to open voicemail config');
            return FALSE;
        }

        // Quitar referencias anteriores a extensiones nuevas
        $lineas = $this->_removeMailboxLines($lineas, $this->_batch);

        // Agregar líneas de voicemail
        foreach ($this->_batch as $extension) if ($extension['voicemail'] == 'enable') {
            foreach (array('email_attachment', 'play_cid', 'play_envelope', 'delete_vmail') as $k)
                if (!isset($extension[$k]) || $extension[$k] != 'yes') $extension[$k] = 'no';
            $lineas[] = $extension['extension'].' => '.implode(',', array(
                isset($extension['vm_secret']) ? $extension['vm_secret'] : '',
                $extension['name'],
                isset($extension['email_address']) ? $extension['email_address'] : '',
                isset($extension['pager_email_address']) ? $extension['pager_email_address'] : '',
                (isset($extension['vm_options']) ? $extension['vm_options'].'|' : '').
                    implode('|', array(
                        'attach='.$extension['email_attachment'],
                        'saycid='.$extension['play_cid'],
                        'envelope='.$extension['play_envelope'],
                        'delete='.$extension['delete_vmail']))
            ))."\n";
        }

        return (file_put_contents(VOICEMAIL_CONFIG, $lineas) !== FALSE);
    }

    /* Líneas de voicemail.conf sin las líneas de buzón "<ext> => ..." de las
     * extensiones que son claves de $extensions */
    private function _removeMailboxLines($lineas, $extensions)
    {
        $l2 = array();
        foreach ($lineas as $linea) {
            $regs = NULL;
            if (preg_match('/^(\d+)\s+=>/', $linea, $regs) && isset($extensions[$regs[1]])) continue;
            $l2[] = $linea;
        }
        return $l2;
    }

    function deleteExtensions()
    {
        $astman = new AGI_AsteriskManager();
        if (!$astman->connect("127.0.0.1", 'admin' , obtenerClaveAMIAdmin())) {
            $this->errMsg = "Error connect AGI_AsteriskManager";
            return FALSE;
        }

        $exito = TRUE;
        $this->_DB->beginTransaction();

        // Lista de extensiones a borrar
        $sql = "SELECT id FROM devices WHERE tech = 'sip' OR tech = 'iax2' OR tech = 'pjsip'";
        $recordset = $this->_DB->fetchTable($sql);
        if (!is_array($recordset)) {
            $this->errMsg = $this->_DB->errMsg;
            $exito = FALSE;
        }
        $extlist = array();
        if (is_array($recordset)) foreach ($recordset as $tupla) $extlist[] = $tupla[0];
        unset($recordset);

        foreach ($extlist as $ext) {
            // Borrar propiedades en base de datos de Asterisk
            foreach (array('AMPUSER', 'DEVICE', 'CW', 'CF', 'CFB', 'CFU') as $family) {
                $astman->database_deltree($family.'/'.$ext);
            }
            if (!$exito) break;
        }

        if ($exito) {
            foreach (array(
                "DELETE s FROM sip s INNER JOIN devices d ON s.id=d.id and d.tech='sip'",
                "DELETE s FROM sip s INNER JOIN devices d ON s.id=d.id and d.tech='pjsip'",
                "DELETE i FROM iax i INNER JOIN devices d ON i.id=d.id and d.tech='iax2'",
                "DELETE u FROM users u INNER JOIN devices d ON u.extension=d.id and (d.tech='sip' or d.tech='iax2' or d.tech='pjsip')",
                "DELETE FROM devices WHERE tech='sip' or tech='iax2' or tech ='pjsip'",
                ) as $sql) {
                if (!$this->_DB->genQuery($sql)) {
                    $this->errMsg = $this->_DB->errMsg;
                    $exito = FALSE; break;
                }
            }
        }

        // Aplicar cambios a la base de datos
        if (!$exito) {
            $this->_DB->rollBack();
            return FALSE;
        }
        $this->_DB->commit();

        /* Los buzones de las extensiones eliminadas también se quitan (tlaniaPBX elimina la
         * entrada de voicemail.conf cuando se elimina una extensión desde su GUI) */
        $exitoVM = TRUE;
        if (count($extlist) > 0) {
            $lineas = file(VOICEMAIL_CONFIG);
            $exitoVM = ($lineas !== FALSE) && (file_put_contents(VOICEMAIL_CONFIG,
                $this->_removeMailboxLines($lineas, array_flip($extlist))) !== FALSE);
        }

        $exito = $this->_recargarAsterisk($astman);
        $astman->disconnect();
        if (!$exitoVM) {
            $this->errMsg = _tr('Failed to open voicemail config');
            return FALSE;
        }
        return $exito;
    }

    /**
     * Aplica la nueva configuración como lo hace "Apply Config" de tlaniaPBX (do_reload()):
     * regenera /etc/asterisk con retrieve_conf, recarga Asterisk mediante AMI y limpia
     * la bandera need_reload. El servidor web ya se ejecuta como el usuario asterisk, por lo que
     * retrieve_conf se ejecuta directamente. Cuando retrieve_conf falla, se activa need_reload (como lo hace
     * needreload() de tlaniaPBX) para que la GUI siga ofreciendo "Apply Config".
     * Los hooks PRE_RELOAD/POST_RELOAD y el retirado bounce_op.sh no se ejecutan desde aquí.
     */
    private function _recargarAsterisk($astman)
    {
        $ampbin = $this->_ampConf('AMPBIN', '/var/lib/asterisk/bin');
        $retrieve = rtrim($ampbin, '/').'/retrieve_conf';
        $output = array();
        $exit_val = -1;
        if ($ampbin[0] == '/' && is_file($retrieve) && is_executable($retrieve)) {
            exec(escapeshellarg($retrieve).' 2>&1', $output, $exit_val);
        }
        if ($exit_val != 0) {
            $this->_DB->genQuery("UPDATE admin SET value = 'true' WHERE variable = 'need_reload'");
            $this->errMsg = _tr('Extensions saved, but retrieve_conf failed: apply the configuration from the PBX menu').
                ' (exit '.$exit_val.')';
            return FALSE;
        }

        //recargar asterisk (Reload también recarga MOH)
        $r = $astman->Reload();
        if (!is_array($r) || !isset($r['Response']) || $r['Response'] != 'Success') {
            $this->_DB->genQuery("UPDATE admin SET value = 'true' WHERE variable = 'need_reload'");
            $this->errMsg = _tr('Extensions saved, but Asterisk could not be reloaded: apply the configuration from the PBX menu');
            return FALSE;
        }

        //store asterisk reloaded status
        $sql = "UPDATE admin SET value = 'false' WHERE variable = 'need_reload'";
        if (!$this->_DB->genQuery($sql)) {
            $this->errMsg = $this->_DB->errMsg;
            return FALSE;
        }
        return TRUE;
    }
}
?>
