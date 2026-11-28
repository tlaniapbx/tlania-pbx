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
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 0.5                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2021 Issabel Foundation                                |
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
  $Id: paloSantoConference.php, Thu 20 May 2021 08:46:55 AM EDT, nicolas@issabel.com
*/


/*
 * Las conferencias programadas (tabla de reservas de la base de datos MariaDB "meetme") se ejecutan
 * sobre ConfBridge: MeetMe se eliminó en Asterisk 21 (ASTERISK-29548). Los
 * participantes activos se gestionan mediante las acciones AMI de ConfBridge, y quienes
 * llaman entran a través de [tlania-conference-booking] (extensions_override_tlania.conf),
 * cuyo AGI valida la sala, el PIN y la ventana horaria con findActiveBooking(),
 * bookingRole() y confbridgeSettings().
 */
class paloSantoConference {
    var $_DB;
    var $errMsg;

    const AMI_LIBRARY = '/var/lib/asterisk/agi-bin/phpagi-asmanager.php';
    const BRIDGE_PREFIX = 'booking_';
    // Perfiles de ConfBridge integrados, también generados por el módulo de conferencias de tlaniaPBX
    const BRIDGE_PROFILE = 'default_bridge';
    const USER_PROFILE = 'default_user';
    const INVITE_CONTEXT = 'from-internal';

    function __construct(&$pDB)
    {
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

    private function _queryBooking($sQueryFields, $date_start = '', $date_end = '',
        $field_name = '', $field_pattern = '', $conference_state = '')
    {
        // Parámetros base de la petición SQL
        $sPeticionSQL = "SELECT $sQueryFields FROM booking";
        $condicionWhere = array();
        $paramWhere = array();

        // Fecha según el estado de la conferencia
        if (!empty($date_start) && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date_start)) {
            $this->errMsg = _tr('Invalid date start');
            return NULL;
        }
        if (!empty($date_end) && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date_end)) {
            $this->errMsg = _tr('Invalid date end');
            return NULL;
        }
        switch ($conference_state) {
        case 'Past_Conferences':
            $condicionWhere[] = 'endTime <= ?';
            $paramWhere[] = $date_end;
            break;
        case 'Future_Conferences':
            $condicionWhere[] = 'startTime >= ?';
            $paramWhere[] = $date_start;
            break;
        default:
            $condicionWhere[] = 'startTime <= ?';
            $paramWhere[] = $date_start;
            $condicionWhere[] = 'endTime >= ?';
            $paramWhere[] = $date_end;
            break;
        }

        // Filtrado adicional por subcadena
        if (!empty($field_name) and !empty($field_pattern)) {
            if (!in_array($field_name, array('roomNo', 'roomPass', 'silPass',
                'maxUser', 'status', 'confOwner', 'confDesc', 'aFlags', 'uFlags'))) {
                $this->errMsg = _tr('Invalid text field');
                return NULL;
            }
            // las condiciones se unen con AND más abajo
            $condicionWhere[] = "$field_name LIKE ?";
            $paramWhere[] = "%$field_pattern%";
        }

        // Armar SQL con WHERE
        if (count($condicionWhere) > 0) {
            $sPeticionSQL .= ' WHERE '.implode(' AND ', $condicionWhere);
        }

        return array($sPeticionSQL, $paramWhere);
    }

    function ObtainConferences($limit, $offset, $date_start = '', $date_end = '',
        $field_name = '', $field_pattern = '', $conference_state = '')
    {
        list($sPeticionSQL, $paramWhere) = $this->_queryBooking(
            'roomNo, confDesc, startTime, endTime, maxUser, bookId, roomPass, '.
            'confOwner, silPass, aFlags, uFlags', $date_start, $date_end,
            $field_name, $field_pattern, $conference_state);
        $sPeticionSQL .= ' ORDER BY startTime';
        if (!empty($limit)) {
        	$sPeticionSQL .= ' LIMIT ? OFFSET ?';
            $paramWhere[] = $limit; $paramWhere[] = $offset;
        }
        $result = $this->_DB->fetchTable($sPeticionSQL, TRUE, $paramWhere);
        if (!is_array($result)) {
            $this->errMsg = $this->_DB->errMsg;
        	$result = NULL;
        }
        return $result;
    }

    function ObtainConferenceData($bookId)
    {
    	$sPeticionSQL =
            'SELECT roomNo, confDesc, startTime, endTime, maxUser, bookId, '.
                'roomPass, confOwner, silPass, aFlags, uFlags FROM booking '.
            'WHERE bookId = ?';
        $result = $this->_DB->getFirstRowQuery($sPeticionSQL, TRUE, array($bookId));
        if (!is_array($result)) {
            $this->errMsg = $this->_DB->errMsg;
            $result = NULL;
        }
        return $result;
    }

    function ObtainNumConferences($date_start = '', $date_end = '',
        $field_name = '', $field_pattern = '', $conference_state = '')
    {
        list($sPeticionSQL, $paramWhere) = $this->_queryBooking(
            'COUNT(*)', $date_start, $date_end, $field_name, $field_pattern,
            $conference_state);
        $result = $this->_DB->getFirstRowQuery($sPeticionSQL, FALSE, $paramWhere);
        if (!is_array($result)) {
            $this->errMsg = $this->_DB->errMsg;
            $result = NULL;
        }
        return $result;
    }

    function CreateConference($sNombreConf, $sNumeroConf, $sFechaInicio,
        $iSegundosDuracion, $iMaxUsuarios, $opciones = NULL)
    {
    	if (!is_array($opciones)) $opciones = array();
        $sPeticionSQL =
            'INSERT INTO booking (confDesc, confOwner, roomNo, silPass, aFlags, '.
                'roomPass, uFlags, startTime, endTime, maxUser, clientId, '.
                'status, sequenceNo, recurInterval) '.
            'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
        $paramSQL = array(
            $sNombreConf,
            isset($opciones['confOwner']) ? $opciones['confOwner'] : '',
            $sNumeroConf,
            isset($opciones['silPass']) ? $opciones['silPass'] : '',
            'asdA'.
                ((isset($opciones['moderatorAnnounce']) && $opciones['moderatorAnnounce']) ? 'i' : '').
                ((isset($opciones['moderatorRecord']) && $opciones['moderatorRecord']) ? 'r' : ''),
            isset($opciones['roomPass']) ? $opciones['roomPass'] : '',
            'd'.
                ((isset($opciones['userAnnounce']) && $opciones['userAnnounce']) ? 'i' : '').
                ((isset($opciones['userListenOnly']) && $opciones['userListenOnly']) ? 'm' : '').
                ((isset($opciones['userWaitLeader']) && $opciones['userWaitLeader']) ? 'w' : ''),
            $sFechaInicio,
            date('Y-m-d H:i:s', strtotime($sFechaInicio) + $iSegundosDuracion),
            $iMaxUsuarios,
            0,      // clientId
            'A',    // status
            0,      // sequenceNo: Si se usa recurrencia debe autoincrementar
            0,      // recurInterval: Si se usa recurrencia debe calcularse el tiempo
        );
        $result = $this->_DB->genQuery($sPeticionSQL, $paramSQL);
        if (!$result) {
            $this->errMsg = $this->_DB->errMsg;
        	return NULL;
        }
        return $this->_DB->getLastInsertId();
    }

    function ConferenceNumberExist($number)
    {
        $result = $this->_DB->getFirstRowQuery(
            'SELECT COUNT(*) FROM booking WHERE roomNo = ?', FALSE,
            array($number));
        return (is_array($result) && $result[0] > 0);
    }

    function DeleteConference($BookId)
    {
        return $this->_DB->genQuery(
            'DELETE FROM booking WHERE bookId = ?',
            array($BookId));
    }

    /**
     * Construye un DSN de paloDB a partir de los valores de amportal.conf. La contraseña se
     * codifica con rawurlencode() porque paloDB::parseDSN() la decodifica con rawurldecode(), de modo que las
     * contraseñas con @ : / # % se conservan.
     */
    static function buildDSN($arrConfig, $database)
    {
        $value = function ($key) use ($arrConfig) {
            return isset($arrConfig[$key]['valor']) ? (string)$arrConfig[$key]['valor'] : '';
        };
        return $value('AMPDBENGINE').'://'.
            rawurlencode($value('AMPDBUSER')).':'.
            rawurlencode($value('AMPDBPASS')).'@'.
            $value('AMPDBHOST').'/'.$database;
    }

    /**
     * Nombre de conferencia ConfBridge de una sala reservada. Con espacio de nombres para que una sala
     * reservada nunca se mezcle con una conferencia de tlaniaPBX (ext-meetme) que use
     * el mismo número.
     */
    static function bridgeName($room)
    {
        return self::BRIDGE_PREFIX.$room;
    }

    /* Abre la conexión con el Asterisk Manager. Los tests la sobrescriben. */
    protected function newManager()
    {
        if (!class_exists('AGI_AsteriskManager')) {
            require_once self::AMI_LIBRARY;
        }
        return new AGI_AsteriskManager();
    }

    private function _connectManager($data_connection)
    {
        $astman = $this->newManager();
        if (!$astman->connect($data_connection['host'], $data_connection['user'],
            $data_connection['password'])) {
            $this->errMsg = _tr("Error when connecting to Asterisk Manager");
            return NULL;
        }
        return $astman;
    }

    private function _sendAction($data_connection, $action, $parameters)
    {
        $astman = $this->_connectManager($data_connection);
        if (is_null($astman)) return FALSE;
        $r = $astman->send_request($action, $parameters);
        $astman->disconnect();
        if (!is_array($r) || !isset($r['Response']) || strcasecmp($r['Response'], 'Success') != 0) {
            $this->errMsg = (is_array($r) && isset($r['Message'])) ? $r['Message'] : _tr('Asterisk Manager request failed');
            return FALSE;
        }
        return $r;
    }

    /* Un nombre de canal único y completo tomado de ConfbridgeList. Los valores especiales
     * "all" y "participants" de ConfbridgeMute/Kick no se aceptan
     * aquí, ni tampoco nada que pueda inyectar cabeceras AMI. */
    private static function _validChannel($channel)
    {
        return is_string($channel)
            && preg_match('!^[A-Za-z0-9_]+/[\x21-\x7e]+$!', $channel)
            && !in_array(strtolower($channel), array('all', 'participants'));
    }

    private static function _formatDuration($seconds)
    {
        $seconds = max(0, (int)$seconds);
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600),
            intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Participantes de una sala reservada, a partir de la acción AMI ConfbridgeList.
     * Cada entrada: channel, callerId, callerName, muted, admin, duration.
     */
    function ObtainCallers($data_connection, $room)
    {
        $arrCallers = array();
        if (!ctype_digit((string)$room)) return $arrCallers;

        $astman = $this->_connectManager($data_connection);
        if (is_null($astman)) return $arrCallers;
        // FALSE cuando la conferencia no está activa ("No active conferences.")
        $events = $astman->ConfbridgeList(self::bridgeName($room));
        $astman->disconnect();
        if (!is_array($events)) return $arrCallers;

        foreach ($events as $ev) {
            if (!isset($ev['Channel'])) continue;
            $arrCallers[] = array(
                'channel'    => $ev['Channel'],
                'callerId'   => isset($ev['CallerIDNum']) ? $ev['CallerIDNum'] : '',
                'callerName' => isset($ev['CallerIDName']) ? $ev['CallerIDName'] : '',
                'muted'      => (isset($ev['Muted']) && strcasecmp($ev['Muted'], 'Yes') == 0),
                'admin'      => (isset($ev['Admin']) && strcasecmp($ev['Admin'], 'Yes') == 0),
                'duration'   => self::_formatDuration(isset($ev['AnsweredTime']) ? $ev['AnsweredTime'] : 0),
            );
        }
        return $arrCallers;
    }

    function MuteCaller($data_connection, $room, $channel, $mute)
    {
        if (!ctype_digit((string)$room)) return FALSE;
        if (!self::_validChannel($channel)) return FALSE;

        return $this->_sendAction($data_connection,
            ($mute == 'on') ? 'ConfbridgeMute' : 'ConfbridgeUnmute',
            array('Conference' => self::bridgeName($room), 'Channel' => $channel));
    }

    function KickCaller($data_connection, $room, $channel)
    {
        if (!ctype_digit((string)$room)) return FALSE;
        if (!self::_validChannel($channel)) return FALSE;

        return $this->_sendAction($data_connection, 'ConfbridgeKick',
            array('Conference' => self::bridgeName($room), 'Channel' => $channel));
    }

    function KickAllCallers($data_connection, $room)
    {
        if (!ctype_digit((string)$room)) return FALSE;

        return $this->_sendAction($data_connection, 'ConfbridgeKick',
            array('Conference' => self::bridgeName($room), 'Channel' => 'all'));
    }

    /* Llama a un dispositivo y lo incorpora a la sala reservada. */
    function InviteCaller($data_connection, $room, $device, $callerId)
    {
        if (!ctype_digit((string)$device)) return FALSE;
        if (!ctype_digit((string)$room)) return FALSE;
        if (preg_match('/[\x00-\x1f\x7f]/', (string)$callerId)) return FALSE;

        return $this->_sendAction($data_connection, 'Originate', array(
            'Channel'     => 'Local/'.$device.'@'.self::INVITE_CONTEXT,
            'CallerID'    => $callerId,
            'Application' => 'ConfBridge',
            'Data'        => self::bridgeName($room).','.self::BRIDGE_PROFILE.','.self::USER_PROFILE,
            'Async'       => 'true',
        ));
    }

    /**
     * Reserva de $room que está activa ($now dentro de startTime..endTime) o
     * NULL. $now es por defecto la hora actual, 'Y-m-d H:i:s'.
     */
    function findActiveBooking($room, $now = NULL)
    {
        if (!ctype_digit((string)$room)) return NULL;
        if (is_null($now)) $now = date('Y-m-d H:i:s');

        $result = $this->_DB->getFirstRowQuery(
            'SELECT bookId, roomNo, roomPass, silPass, startTime, endTime, '.
                'maxUser, status, aFlags, uFlags, confDesc '.
            'FROM booking WHERE roomNo = ? AND status = \'A\' AND startTime <= ? AND endTime >= ? '.
            'ORDER BY startTime DESC LIMIT 1',
            TRUE, array((string)$room, $now, $now));
        if (!is_array($result) || count($result) == 0) {
            if (!is_array($result)) $this->errMsg = $this->_DB->errMsg;
            return NULL;
        }
        return $result;
    }

    function bookingRequiresPin($booking)
    {
        return ((string)$booking['roomPass'] !== '' || (string)$booking['silPass'] !== '');
    }

    /**
     * 'admin' para el PIN de moderador (silPass), 'user' para el PIN de usuario
     * (roomPass) o una sala sin PIN de usuario, NULL cuando se rechaza el PIN.
     */
    function bookingRole($booking, $pin)
    {
        $pin = (string)$pin;
        $silPass = (string)$booking['silPass'];
        $roomPass = (string)$booking['roomPass'];

        if ($silPass !== '' && $pin !== '' && hash_equals($silPass, $pin)) return 'admin';
        if ($roomPass === '') {
            // Sin PIN de usuario: cualquiera puede entrar, salvo que solo exista un PIN de moderador
            // y quien llama haya marcado uno incorrecto.
            return ($pin === '' || $silPass === '') ? 'user' : NULL;
        }
        if ($pin !== '' && hash_equals($roomPass, $pin)) return 'user';
        return NULL;
    }

    /**
     * Variables/funciones de canal que se fijan antes de ConfBridge(bridge), a partir de las
     * banderas de la época MeetMe guardadas en la reserva: aFlags (moderador) i=anunciar,
     * r=grabar; uFlags (usuario) i=anunciar, m=solo escuchar, w=esperar al líder.
     * TIMEOUT(absolute) termina la llamada cuando termina la reserva.
     */
    function confbridgeSettings($booking, $role, $now = NULL)
    {
        if (is_null($now)) $now = date('Y-m-d H:i:s');
        $flags = ($role == 'admin') ? substr((string)$booking['aFlags'], 4) : substr((string)$booking['uFlags'], 1);
        if ($flags === FALSE) $flags = '';

        $s = array();
        if ($role == 'admin') {
            $s['CONFBRIDGE(user,admin)'] = 'yes';
            $s['CONFBRIDGE(user,marked)'] = 'yes';
            if (strpos($flags, 'r') !== FALSE) $s['CONFBRIDGE(bridge,record_conference)'] = 'yes';
        } else {
            if (strpos($flags, 'm') !== FALSE) $s['CONFBRIDGE(user,startmuted)'] = 'yes';
            if (strpos($flags, 'w') !== FALSE) {
                $s['CONFBRIDGE(user,wait_marked)'] = 'yes';
                $s['CONFBRIDGE(user,end_marked)'] = 'yes';
            }
        }
        if (strpos($flags, 'i') !== FALSE) $s['CONFBRIDGE(user,announce_join_leave)'] = 'yes';
        if (ctype_digit((string)$booking['maxUser']) && (int)$booking['maxUser'] > 0) {
            $s['CONFBRIDGE(bridge,max_members)'] = (string)(int)$booking['maxUser'];
        }
        $remaining = strtotime($booking['endTime']) - strtotime($now);
        $s['TIMEOUT(absolute)'] = (string)max(1, $remaining);
        return $s;
    }

    function getDeviceTlaniaPBX($dsn)
    {
        $pDB = new paloDB($dsn);
        if($pDB->connStatus)
            return false;
        $sqlPeticion = "select id, concat(description,' <',user,'>') label FROM devices ORDER BY id ASC;";
        $result = $pDB->fetchTable($sqlPeticion,true); //se consulta a la base asterisk
        $pDB->disconnect();
        $arrDevices = array();
        if(is_array($result) && count($result)>0){
                $arrDevices['unselected'] = "-- "._tr('Unselected')." --";
            foreach($result as $key => $device){
                $arrDevices[$device['id']] = $device['label'];
            }
        }
        else{
            $arrDevices['no_device'] = "-- "._tr('No Extensions')." --";
        }
	return $arrDevices;
    }

    //CB para corregir el problema - número de teléfono activo
    function ConferenceNumberExistDateRange($number,$fecha_ini)
    {
        $query = "SELECT COUNT(*) as NUM  FROM booking WHERE roomNo = ? AND endTime > ?";
        $result = $this->_DB->getFirstRowQuery($query, FALSE, array($number, $fecha_ini));
        if(is_array($result) && isset($result[0]) && $result[0] > 0)
            return true;
        else
          return false;
    }
    //CB - END
}
?>
