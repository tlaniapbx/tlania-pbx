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
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 5                                                    |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  +----------------------------------------------------------------------+
*/

/**
 * Política de comandos de la página web de la CLI de Asterisk.
 *
 * Solo se permiten comandos de solo lectura. Un comando se acepta cuando, tras
 * colapsar los espacios en blanco y pasar a minúsculas, es igual a uno de los prefijos
 * siguientes o empieza por el prefijo seguido de un espacio. Asterisk compara las
 * palabras de la CLI completas, por lo que "core show" no puede usarse para llegar a otro
 * comando. Todo lo demás (originate, system, module load/unload/reload,
 * core stop/restart, channel request hangup, database put/del, ...) se
 * rechaza.
 */
class paloSantoAsteriskCli
{
    const MAX_LENGTH = 256;

    /**
     * Prefijos de comandos de solo lectura permitidos.
     *
     * @var array
     */
    private static $_allowedPrefixes = array(
        'core show',            // core show channels, version, uptime, settings, hints...
        'core ping',
        'pjsip show',           // endpoints, endpoint, contacts, registrations, aors...
        'pjsip list',
        'iax2 show',
        'dahdi show',
        'dialplan show',
        'queue show',
        'confbridge list',
        'confbridge show',      // profile/menu definitions
        'module show',
        // 'database show' eliminado: vuelca toda la AstDB
        // 'database showkey' eliminado: imprime los valores AMPUSER/<ext>/password
        'manager show',
        'voicemail show',
        'agent show',
        'features show',
        'cdr show',
        'cel show',
        'moh show',
        'logger show',
        'bridge show',
        'http show',
        'stun show',
        'devicestate list',
        'presencestate list',
    );

    /**
     * @return  array   La lista de prefijos de comandos permitidos
     */
    static function allowedPrefixes()
    {
        return self::$_allowedPrefixes;
    }

    /**
     * Normaliza un comando: recorta y colapsa secuencias de espacios en blanco.
     *
     * @param   string  $command
     * @return  string
     */
    static function normalize($command)
    {
        return trim(preg_replace('/\s+/', ' ', (string)$command));
    }

    /**
     * Indica si $command es un comando de CLI de solo lectura permitido.
     *
     * @param   mixed   $command
     * @return  bool
     */
    static function isAllowed($command)
    {
        if (!is_string($command)) return FALSE;
        // Solo ASCII imprimible: sin caracteres de control ni saltos de línea
        if (!preg_match('/^[\x20-\x7E]+$/', $command)) return FALSE;
        $cmd = strtolower(self::normalize($command));
        if ($cmd === '' || strlen($cmd) > self::MAX_LENGTH) return FALSE;
        // prefijos permitidos que imprimirían secretos almacenados
        foreach (array('pjsip show auth', 'pjsip list auth') as $secret) {
            if ($cmd === $secret || strpos($cmd, $secret) === 0) return FALSE;
        }
        foreach (self::$_allowedPrefixes as $prefix) {
            if ($cmd === $prefix || strpos($cmd, $prefix.' ') === 0) return TRUE;
        }
        return FALSE;
    }
}
