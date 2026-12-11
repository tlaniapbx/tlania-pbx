<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * Conference module (MeetMe -> ConfBridge) regression test.
 *
 * Ejecutar: php tests/conference_test.php
 * Imprime PASS/FAIL por cada comprobación y termina con 1 cuando alguna falla.
 * Un objeto AMI falso captura las acciones que envía el módulo, y un paloDB falso
 * responde las consultas de reservas, por lo que no hacen falta Asterisk ni MariaDB.
 */

error_reporting(E_ALL);
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

$repo = dirname(__DIR__);
$failures = 0;

function check($label, $ok, $detail = '')
{
    global $failures;
    if ($ok) {
        echo "PASS: $label\n";
    } else {
        $failures++;
        echo "FAIL: $label" . ($detail !== '' ? " -- $detail" : '') . "\n";
    }
}

if (!function_exists('_tr')) {
    function _tr($s) { return $s; }
}

/* Fake AMI: records every action; ConfbridgeList returns canned events. */
class FakeAMI
{
    public $actions = array();
    public $listEvents = array();
    public $connected = false;

    function connect($server = NULL, $username = NULL, $secret = NULL, $events = 'on')
    {
        $this->connected = true;
        $this->actions[] = array('connect', array('server' => $server, 'username' => $username));
        return true;
    }

    function disconnect() { $this->connected = false; }

    function send_request($action, $parameters = array(), $retry = true)
    {
        $this->actions[] = array($action, $parameters);
        return array('Response' => 'Success', 'Message' => 'ok');
    }

    function ConfbridgeList($conference)
    {
        $this->actions[] = array('ConfbridgeList', array('Conference' => $conference));
        return isset($this->listEvents[$conference]) ? $this->listEvents[$conference] : false;
    }

    function Command($command, $actionid = NULL)
    {
        $this->actions[] = array('Command', array('Command' => $command));
        return array('Response' => 'Success', 'data' => '');
    }

    function lastAction()
    {
        $n = count($this->actions);
        return $n ? $this->actions[$n - 1] : NULL;
    }

    function actionsNamed($name)
    {
        $out = array();
        foreach ($this->actions as $a) if ($a[0] == $name) $out[] = $a[1];
        return $out;
    }
}

/* paloDB falso: responde getFirstRowQuery() desde una tabla de reservas en memoria. */
class FakeDB
{
    public $errMsg = '';
    public $connStatus = FALSE;
    public $rows = array();
    public $queries = array();

    function getFirstRowQuery($sql, $assoc = FALSE, $params = array())
    {
        $this->queries[] = array($sql, $params);
        if (preg_match('/FROM booking WHERE roomNo = \? AND status = \'A\' AND startTime <= \? AND endTime >= \?/', $sql)) {
            list($room, $now1, $now2) = $params;
            $match = NULL;
            foreach ($this->rows as $r) {
                if ($r['roomNo'] === $room && $r['status'] === 'A'
                    && $r['startTime'] <= $now1 && $r['endTime'] >= $now2) {
                    if (is_null($match) || $r['startTime'] > $match['startTime']) $match = $r;
                }
            }
            return is_null($match) ? array() : $match;
        }
        return array();
    }

    function fetchTable($sql, $assoc = FALSE, $params = array()) { return array(); }
    function genQuery($sql, $params = array()) { return TRUE; }
}

$lib = "$repo/modules/conference/libs/paloSantoConference.php";
require_once $lib;

class TestConference extends paloSantoConference
{
    public $ami;
    protected function newManager()
    {
        return $this->ami;
    }
}

$dc = array('host' => '127.0.0.1', 'user' => 'admin', 'password' => 'secret');
$db = new FakeDB();
$conf = new TestConference($db);
$ami = new FakeAMI();
$conf->ami = $ami;

/* ---- bridge naming ---- */
check('bridge name for booking room is namespaced', paloSantoConference::bridgeName('4242') === 'booking_4242',
    var_export(paloSantoConference::bridgeName('4242'), true));

/* ---- list callers: ConfbridgeList ---- */
$ami->listEvents['booking_4242'] = array(
    array('Event' => 'ConfbridgeList', 'Conference' => 'booking_4242', 'Admin' => 'No',
        'MarkedUser' => 'No', 'Muted' => 'Yes', 'AnsweredTime' => '75',
        'Channel' => 'PJSIP/1001-0000000a', 'CallerIDNum' => '1001', 'CallerIDName' => 'Alice'),
    array('Event' => 'ConfbridgeList', 'Conference' => 'booking_4242', 'Admin' => 'Yes',
        'MarkedUser' => 'Yes', 'Muted' => 'No', 'AnsweredTime' => '3725',
        'Channel' => 'Local/1002@from-internal-00000001;1', 'CallerIDNum' => '1002', 'CallerIDName' => 'Bob'),
);
$callers = $conf->ObtainCallers($dc, '4242');
$list = $ami->actionsNamed('ConfbridgeList');
check('ObtainCallers sends ConfbridgeList for the booking bridge',
    count($list) == 1 && $list[0] == array('Conference' => 'booking_4242'), json_encode($list));
check('ObtainCallers never sends a CLI Command', count($ami->actionsNamed('Command')) == 0);
check('ObtainCallers returns one entry per participant', is_array($callers) && count($callers) == 2,
    json_encode($callers));
check('caller entry carries channel, callerid, mute state and duration',
    isset($callers[0]) && $callers[0]['channel'] === 'PJSIP/1001-0000000a'
    && $callers[0]['callerId'] === '1001' && $callers[0]['muted'] === TRUE
    && $callers[0]['duration'] === '00:01:15'
    && $callers[1]['muted'] === FALSE && $callers[1]['admin'] === TRUE
    && $callers[1]['duration'] === '01:02:05', json_encode($callers));
check('ObtainCallers on an empty conference returns an empty array',
    $conf->ObtainCallers($dc, '9999') === array());
check('ObtainCallers rejects a non-numeric room', $conf->ObtainCallers($dc, '42;x') === array());

/* ---- mute / unmute ---- */
$ami->actions = array();
$conf->MuteCaller($dc, '4242', 'PJSIP/1001-0000000a', 'on');
check('MuteCaller on sends ConfbridgeMute with Conference and Channel',
    $ami->lastAction() == array('ConfbridgeMute', array('Conference' => 'booking_4242', 'Channel' => 'PJSIP/1001-0000000a')),
    json_encode($ami->lastAction()));
$conf->MuteCaller($dc, '4242', 'PJSIP/1001-0000000a', 'off');
check('MuteCaller off sends ConfbridgeUnmute with Conference and Channel',
    $ami->lastAction() == array('ConfbridgeUnmute', array('Conference' => 'booking_4242', 'Channel' => 'PJSIP/1001-0000000a')),
    json_encode($ami->lastAction()));
$before = count($ami->actions);
check('MuteCaller rejects a channel with a newline', $conf->MuteCaller($dc, '4242', "PJSIP/1\r\nAction: Originate", 'on') === FALSE
    && count($ami->actions) == $before);
check('MuteCaller rejects the special value all', $conf->MuteCaller($dc, '4242', 'all', 'on') === FALSE);

/* ---- kick ---- */
$ami->actions = array();
$conf->KickCaller($dc, '4242', 'PJSIP/1001-0000000a');
check('KickCaller sends ConfbridgeKick with Conference and Channel',
    $ami->lastAction() == array('ConfbridgeKick', array('Conference' => 'booking_4242', 'Channel' => 'PJSIP/1001-0000000a')),
    json_encode($ami->lastAction()));
$conf->KickAllCallers($dc, '4242');
check('KickAllCallers sends ConfbridgeKick Channel=all',
    $ami->lastAction() == array('ConfbridgeKick', array('Conference' => 'booking_4242', 'Channel' => 'all')),
    json_encode($ami->lastAction()));
check('KickAllCallers rejects a non-numeric room', $conf->KickAllCallers($dc, 'x') === FALSE);

/* ---- invite: Originate hacia ConfBridge ---- */
$ami->actions = array();
$r = $conf->InviteCaller($dc, '4242', '1001', 'Conference<4242>');
$orig = $ami->actionsNamed('Originate');
check('InviteCaller sends exactly one Originate', count($orig) == 1, json_encode($ami->actions));
check('Originate targets ConfBridge with the bridge and default profiles',
    isset($orig[0]) && $orig[0]['Application'] === 'ConfBridge'
    && $orig[0]['Data'] === 'booking_4242,default_bridge,default_user'
    && $orig[0]['Channel'] === 'Local/1001@from-internal'
    && $orig[0]['CallerID'] === 'Conference<4242>'
    && $orig[0]['Async'] === 'true', json_encode($orig));
check('InviteCaller reports success', $r !== FALSE);
check('InviteCaller does not query CoreSettings', count($ami->actionsNamed('CoreSettings')) == 0);
check('InviteCaller rejects a non-numeric device', $conf->InviteCaller($dc, '4242', '10;01', 'x') === FALSE);

/* ---- validación de la reserva (entrada telefónica) ---- */
$db->rows = array(
    array('bookId' => 1, 'roomNo' => '4242', 'roomPass' => '1111', 'silPass' => '9999',
        'startTime' => '2026-11-15 10:00:00', 'endTime' => '2026-11-15 11:00:00',
        'maxUser' => '5', 'status' => 'A', 'aFlags' => 'asdAir', 'uFlags' => 'dimw', 'confDesc' => 'Weekly'),
    array('bookId' => 2, 'roomNo' => '5000', 'roomPass' => '', 'silPass' => '',
        'startTime' => '2026-11-15 10:00:00', 'endTime' => '2026-11-15 11:00:00',
        'maxUser' => '10', 'status' => 'A', 'aFlags' => 'asdA', 'uFlags' => 'd', 'confDesc' => 'Open'),
);
$now = '2026-11-15 10:30:00';
$b = $conf->findActiveBooking('4242', $now);
check('findActiveBooking finds a booking inside its time window', is_array($b) && $b['bookId'] == 1, json_encode($b));
check('findActiveBooking rejects a booking before its window', is_null($conf->findActiveBooking('4242', '2026-11-15 09:59:59')));
check('findActiveBooking rejects a booking after its window', is_null($conf->findActiveBooking('4242', '2026-11-15 11:00:01')));
check('findActiveBooking rejects an unknown room', is_null($conf->findActiveBooking('7777', $now)));
check('findActiveBooking rejects a non-numeric room', is_null($conf->findActiveBooking('42*', $now)));
check('bookingRole: moderator PIN gives admin', $conf->bookingRole($b, '9999') === 'admin');
check('bookingRole: user PIN gives user', $conf->bookingRole($b, '1111') === 'user');
check('bookingRole: wrong PIN is refused', is_null($conf->bookingRole($b, '0000')));
check('bookingRole: empty PIN is refused when a PIN is set', is_null($conf->bookingRole($b, '')));
$open = $conf->findActiveBooking('5000', $now);
check('bookingRequiresPin: false without PINs, true with', $conf->bookingRequiresPin($open) === FALSE
    && $conf->bookingRequiresPin($b) === TRUE);
check('bookingRole: room without PINs admits users', $conf->bookingRole($open, '') === 'user');

$s = $conf->confbridgeSettings($b, 'admin', $now);
check('admin settings: admin, marked, announce, record, max_members, timeout',
    isset($s['CONFBRIDGE(user,admin)']) && $s['CONFBRIDGE(user,admin)'] === 'yes'
    && $s['CONFBRIDGE(user,marked)'] === 'yes'
    && $s['CONFBRIDGE(user,announce_join_leave)'] === 'yes'
    && $s['CONFBRIDGE(bridge,record_conference)'] === 'yes'
    && $s['CONFBRIDGE(bridge,max_members)'] === '5'
    && $s['TIMEOUT(absolute)'] === '1800'
    && !isset($s['CONFBRIDGE(user,startmuted)']), json_encode($s));
$s = $conf->confbridgeSettings($b, 'user', $now);
check('user settings: listen-only, wait for leader, announce, no admin',
    !isset($s['CONFBRIDGE(user,admin)'])
    && $s['CONFBRIDGE(user,startmuted)'] === 'yes'
    && $s['CONFBRIDGE(user,wait_marked)'] === 'yes'
    && $s['CONFBRIDGE(user,end_marked)'] === 'yes'
    && $s['CONFBRIDGE(user,announce_join_leave)'] === 'yes'
    && $s['CONFBRIDGE(bridge,max_members)'] === '5', json_encode($s));
$s = $conf->confbridgeSettings($open, 'user', $now);
check('plain user settings carry only max_members and timeout',
    $s == array('CONFBRIDGE(bridge,max_members)' => '10', 'TIMEOUT(absolute)' => '1800'), json_encode($s));

/* ---- DSN ---- */
$cfg = array('AMPDBENGINE' => array('valor' => 'mysql'), 'AMPDBUSER' => array('valor' => 'asteriskuser'),
    'AMPDBPASS' => array('valor' => 'p@ss:w/rd#1%'), 'AMPDBHOST' => array('valor' => 'localhost'));
$dsn = paloSantoConference::buildDSN($cfg, 'meetme');
check('buildDSN rawurlencodes the password', $dsn === 'mysql://asteriskuser:' . rawurlencode('p@ss:w/rd#1%') . '@localhost/meetme', $dsn);

/* ---- sin restos de MeetMe / res_monitor ---- */
$scan = array(
    "$repo/modules/conference/index.php",
    "$repo/modules/conference/libs/paloSantoConference.php",
    "$repo/setup/extensions_override_tlania.conf",
    "$repo/setup/asterisk/agi-bin/intervenir.agi",
);
// Solo uso en la aplicación/CLI: el nombre de base de datos de reservas "meetme" puede permanecer.
$pattern = '/MeetMe\s*\(|[\'"]MeetMe[\'"]|[Mm]eet[Mm]e\s+(list|mute|unmute|kick)|MEETME_|TOUCH_MONITOR_/';
foreach ($scan as $f) {
    $txt = file_get_contents($f);
    $hit = preg_match_all($pattern, $txt, $m);
    check('no MeetMe/res_monitor usage in ' . substr($f, strlen($repo) + 1), $hit == 0, implode(', ', array_unique($m[0])));
}

$override = file_get_contents("$repo/setup/extensions_override_tlania.conf");
check('override keeps [macro-hangupcall] with hangup.agi', strpos($override, '[macro-hangupcall]') !== FALSE
    && strpos($override, 'AGI(hangup.agi)') !== FALSE);
check('override macro-hangupcall ends with Hangup then Return (Gosub-safe)',
    preg_match('/AGI\(hangup\.agi\)\s*\nexten => s,n,Hangup\(?\)?\s*\nexten => s,n,Return\(\$\{GOSUB_RETVAL\}\)/', $override) === 1);
check('override defines the booking dial-in context joining ConfBridge',
    strpos($override, '[tlania-conference-booking]') !== FALSE
    && preg_match('/ConfBridge\(\$\{TLANIA_CONF_BRIDGE\}\)/', $override) === 1);

$agi = file_get_contents("$repo/setup/asterisk/agi-bin/intervenir.agi");
check('intervenir.agi barges in with ChanSpy', preg_match('/ChanSpy/', $agi) === 1);
check('intervenir.agi drops the hardcoded AMI credentials and room 9000',
    strpos($agi, 'abc999') === FALSE && strpos($agi, '9000') === FALSE && stripos($agi, 'Redirect') === FALSE);

$bagi = file_get_contents(__DIR__.'/../setup/asterisk/agi-bin/tlania-conference-booking.agi');
check('booking AGI compares times in the server zone (load_default_timezone before the lookup)',
    ($p1 = strpos($bagi, 'load_default_timezone();')) !== FALSE && $p1 < strpos($bagi, 'findActiveBooking('));

/* QA-026: en «Nueva Conferencia» las opciones de moderador y de usuario se apiñaban y «Esperar por Líder» se partía
 * en dos líneas junto a la duración. Cada casilla va con su texto en una etiqueta que no se parte, separada de
 * la siguiente por un margen (sin &nbsp;), y el texto activa la casilla. */
$tpl = file_get_contents(__DIR__.'/../modules/conference/themes/default/new_conference.tpl');
foreach (array('moderator_options_1' => 'announce', 'moderator_options_2' => 'record', 'user_options_1' => 'announce',
               'user_options_2' => 'listen_only', 'user_options_3' => 'wait_for_leader') as $field => $text) {
    check("new conference: $field and its text share a label that does not wrap",
        strpos($tpl, '<label class="conference-option" style="display:inline-block; white-space:nowrap; margin:0 16px 4px 0; font-weight:normal;">{$'.$field.'.INPUT} {$'.$text.'}</label>') !== FALSE);
}
check('new conference: no &nbsp; padding between the option checkboxes',
    !preg_match('/\{\$(moderator|user)_options_\d\.INPUT\}\{\$\w+\}&nbsp;/', $tpl));

echo $failures ? "\n$failures check(s) FAILED\n" : "\nAll checks passed\n";
exit($failures ? 1 : 0);
