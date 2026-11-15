<?php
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
 * Command policy for the Asterisk CLI web page.
 *
 * Only read-only commands are allowed. A command is accepted when, after
 * collapsing whitespace and lowercasing, it equals one of the prefixes
 * below or starts with the prefix followed by a space. Asterisk matches
 * CLI words in full, so "core show" cannot be abused to reach another
 * command. Everything else (originate, system, module load/unload/reload,
 * core stop/restart, channel request hangup, database put/del, ...) is
 * rejected.
 */
class paloSantoAsteriskCli
{
    const MAX_LENGTH = 256;

    /**
     * Allowed read-only command prefixes.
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
        // 'database show' removed: it dumps the whole AstDB
        // 'database showkey' removed: it prints AMPUSER/<ext>/password values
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
     * @return  array   The list of allowed command prefixes
     */
    static function allowedPrefixes()
    {
        return self::$_allowedPrefixes;
    }

    /**
     * Normalize a command: trim and collapse runs of whitespace.
     *
     * @param   string  $command
     * @return  string
     */
    static function normalize($command)
    {
        return trim(preg_replace('/\s+/', ' ', (string)$command));
    }

    /**
     * Whether $command is an allowed read-only CLI command.
     *
     * @param   mixed   $command
     * @return  bool
     */
    static function isAllowed($command)
    {
        if (!is_string($command)) return FALSE;
        // Printable ASCII only: no control characters or line breaks
        if (!preg_match('/^[\x20-\x7E]+$/', $command)) return FALSE;
        $cmd = strtolower(self::normalize($command));
        if ($cmd === '' || strlen($cmd) > self::MAX_LENGTH) return FALSE;
        // allowed prefixes that would print stored secrets
        foreach (array('pjsip show auth', 'pjsip list auth') as $secret) {
            if ($cmd === $secret || strpos($cmd, $secret) === 0) return FALSE;
        }
        foreach (self::$_allowedPrefixes as $prefix) {
            if ($cmd === $prefix || strpos($cmd, $prefix.' ') === 0) return TRUE;
        }
        return FALSE;
    }
}
