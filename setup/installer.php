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
  | Issabel version 4.0                                                  |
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
*/

/*
 * Instalador del módulo tlania-pbx. El %post del RPM lo ejecuta como el usuario asterisk
 * (setsid -w runuser -u asterisk -- /usr/bin/php installer.php), nunca como
 * root: todos los archivos que toca (/var/www/db/*.db, /etc/asterisk/*) pertenecen a
 * asterisk. No ejecuta comandos de shell; SQLite se accede mediante PDO.
 *
 * Estado de salida: 0 cuando todos los pasos tuvieron éxito, 1 en caso contrario (cada paso se ejecuta igualmente).
 *
 * --sso-only: solo instala el archivo SSO. Lo usa el hook post-install-amp.d/50-pbx-sso,
 * que tlaniaPBX ejecuta tras cada install_amp correcto: en una instalación nueva el %post
 * corre antes de que install_amp cree /var/www/html/admin. Las pruebas cambian el
 * directorio admin con TLANIA_PBX_ADMIN_DIR, que solo se respeta con TLANIA_SCRIPTLET_TEST=1.
 */

if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "installer.php must not run as root; run it as the asterisk user\n");
    exit(1);
}

$DataBaseRoot = '/var/www/db';
$AsteriskEtc  = '/etc/asterisk';
$SetupDir     = __DIR__;
$AdminDir     = '/var/www/html/admin';
if (getenv('TLANIA_SCRIPTLET_TEST') === '1' && getenv('TLANIA_PBX_ADMIN_DIR') !== FALSE) {
    $AdminDir = getenv('TLANIA_PBX_ADMIN_DIR');
}

$args = array_slice($argv, 1);
if ($args === array('--sso-only')) {
    $ok = runStep('sso', function () use ($SetupDir, $AdminDir) {
        installSSO($SetupDir, $AdminDir);
    });
    exit($ok ? 0 : 1);
}
if (count($args) > 0) {
    fwrite(STDERR, "usage: installer.php [--sso-only]\n");
    exit(2);
}

$ok = TRUE;
$ok = runStep('trunk.db', function () use ($DataBaseRoot) {
    setupTrunkDB($DataBaseRoot);
}) && $ok;
$ok = runStep('acl.db', function () use ($DataBaseRoot) {
    grantOperatorControlPanel("$DataBaseRoot/acl.db");
}) && $ok;
$ok = runStep('extensions_override', function () use ($SetupDir, $AsteriskEtc) {
    installExtensionsOverride($SetupDir, $AsteriskEtc);
}) && $ok;
$ok = runStep('sso', function () use ($SetupDir, $AdminDir) {
    installSSO($SetupDir, $AdminDir);
}) && $ok;
exit($ok ? 0 : 1);

function runStep($name, callable $step)
{
    try {
        $step();
        return TRUE;
    } catch (Throwable $e) {
        fwrite(STDERR, "ERR: $name: ".$e->getMessage()."\n");
        return FALSE;
    }
}

function openSqlite($path)
{
    $db = new PDO('sqlite:'.$path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}

function tableExists(PDO $db, $table)
{
    $st = $db->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
    $st->execute(array($table));
    return (bool)$st->fetchColumn();
}

// $table es siempre un literal de este archivo (PRAGMA no admite parámetros).
function columnExists(PDO $db, $table, $column)
{
    foreach ($db->query("PRAGMA table_info($table)") as $row) {
        if ($row['name'] == $column) return TRUE;
    }
    return FALSE;
}

/**
 * Asegura que /var/www/db/trunk.db tenga el esquema actual (provider,
 * attribute, provider_account, trunk_bill), conservando las filas de trunk_bill.
 *
 * tlania-dbprocess crea trunk.db solo con trunk_bill, por lo que una instalación nueva
 * lo reemplaza por el esquema completo. Una base de datos de Elastix 1.x/2.0 (con troncales
 * de proveedor, sin provider_account) se conserva como trunk-old.db: esas troncales eran
 * peers chan_sip/IAX y no se migran, ya que chan_sip no existe en
 * Asterisk 21+; deben recrearse como troncales PJSIP en tlaniaPBX.
 */
function setupTrunkDB($DataBaseRoot)
{
    $trunkDB = "$DataBaseRoot/trunk.db";
    $newDB   = "$DataBaseRoot/trunk-pbx.db";
    $bills   = array();
    $legacy  = FALSE;

    if (file_exists($trunkDB)) {
        $db = openSqlite($trunkDB);
        if (tableExists($db, 'provider_account')) {
            updateTrunkDB($db);
            return;
        }
        if (tableExists($db, 'trunk_bill')) {
            $bills = $db->query('SELECT trunk FROM trunk_bill')->fetchAll(PDO::FETCH_COLUMN);
        }
        if (tableExists($db, 'trunk')) {
            $legacy = TRUE;
            $n = (int)$db->query('SELECT COUNT(*) FROM trunk')->fetchColumn();
            if ($n > 0) {
                echo "NOTICE: $n legacy provider trunk(s) in trunk.db were not migrated: ".
                    "chan_sip is not available in Asterisk 21+. Recreate them as PJSIP ".
                    "trunks in PBX Configuration > Trunks. The old database is kept as ".
                    "$DataBaseRoot/trunk-old.db\n";
            }
        }
        $db = NULL;
    }

    // Construir la nueva base de datos junto a la antigua y luego renombrarla en su lugar.
    if (file_exists($newDB) || is_link($newDB)) unlink($newDB);
    $db = openSqlite($newDB);
    $db->exec(trunkSchema());
    $st = $db->prepare('INSERT INTO trunk_bill (trunk) VALUES (?)');
    foreach ($bills as $trunk) $st->execute(array($trunk));
    $db = NULL;

    if ($legacy && !rename($trunkDB, "$DataBaseRoot/trunk-old.db")) {
        unlink($newDB);
        throw new RuntimeException("cannot rename $trunkDB to trunk-old.db");
    }
    if (!rename($newDB, $trunkDB)) {
        unlink($newDB);
        throw new RuntimeException("cannot rename $newDB to $trunkDB");
    }
    echo "trunk.db created with ".count($bills)." billed trunk(s)\n";
}

function updateTrunkDB(PDO $db)
{
    if (!columnExists($db, 'provider_account', 'id_trunk')) {
        $db->exec('ALTER TABLE provider_account ADD COLUMN id_trunk INTEGER');
    }
    if (!columnExists($db, 'provider', 'orden')) {
        $db->beginTransaction();
        $db->exec('ALTER TABLE provider ADD COLUMN orden INTEGER');
        $st = $db->prepare('UPDATE provider SET orden = ? WHERE id = ?');
        // provider id => display order
        foreach (array(1 => 1, 2 => 2, 9 => 3, 6 => 4, 7 => 5, 4 => 6, 3 => 7, 8 => 8, 10 => 9) as $id => $orden) {
            $st->execute(array($orden, $id));
        }
        $db->commit();
    }
}

/**
 * Otorga al grupo Operator acceso al Panel de Operador (control_panel)
 * cuando ambos existen y falta el permiso.
 */
function grantOperatorControlPanel($aclDB)
{
    if (!file_exists($aclDB)) {
        echo "NOTICE: $aclDB not found, skipping Operator permissions\n";
        return;
    }
    $db = openSqlite($aclDB);
    $n = $db->exec(
        "INSERT INTO acl_group_permission (id_action, id_group, id_resource) ".
        "SELECT 1, g.id, r.id FROM acl_group g, acl_resource r ".
        "WHERE g.name = 'Operator' AND r.name = 'control_panel' ".
        "AND NOT EXISTS (SELECT 1 FROM acl_group_permission p ".
        "WHERE p.id_group = g.id AND p.id_resource = r.id)");
    if ($n > 0) echo "updating group Operator with permissions in Control Panel Module\n";
}

/**
 * Instala extensions_override_tlania.conf en /etc/asterisk y lo incluye
 * desde extensions_override_tlaniapbx.conf (una sola vez).
 */
function installExtensionsOverride($SetupDir, $AsteriskEtc)
{
    $content = file_get_contents("$SetupDir/extensions_override_tlania.conf");
    if ($content === FALSE) {
        throw new RuntimeException("cannot read $SetupDir/extensions_override_tlania.conf");
    }
    writeFileAtomic("$AsteriskEtc/extensions_override_tlania.conf", $content);

    $includer = "$AsteriskEtc/extensions_override_tlaniapbx.conf";
    $current = '';
    if (file_exists($includer)) {
        $current = file_get_contents($includer);
        if ($current === FALSE) throw new RuntimeException("cannot read $includer");
    }
    if (!preg_match('/^#include\s+extensions_override_tlania\.conf\s*$/m', $current)) {
        writeFileAtomic($includer, "#include extensions_override_tlania.conf\n".$current);
        echo "macros tlania written.\n";
    }
}

// Escribir mediante un archivo temporal creado de forma exclusiva y renombrarlo en su lugar.
/**
 * Copia el archivo SSO en el directorio web de tlaniaPBX. El directorio pertenece
 * a tlaniaPBX (install_amp lo crea como asterisk): cuando todavía no existe,
 * el archivo se omite con un aviso; el hook post-install-amp.d/50-pbx-sso lo instala
 * después de install_amp (installer.php --sso-only).
 */
function installSSO($SetupDir, $adminDir)
{
    $src = "$SetupDir/var/www/html/admin/tlania_tlaniapbx_auth.php";
    if (!is_dir($adminDir) || is_link($adminDir)) {
        fwrite(STDOUT, "NOTICE: $adminDir not present (tlaniaPBX not installed yet), SSO file not installed\n");
        return;
    }
    $content = file_get_contents($src);
    if ($content === FALSE) {
        throw new RuntimeException("cannot read $src");
    }
    writeFileAtomic("$adminDir/tlania_tlaniapbx_auth.php", $content);
}

function writeFileAtomic($path, $data)
{
    $tmp = $path.'.pbxnew.'.bin2hex(random_bytes(6));
    $fp = @fopen($tmp, 'x');
    if ($fp === FALSE) throw new RuntimeException("cannot create $tmp");
    $written = fwrite($fp, $data);
    fclose($fp);
    $mode = file_exists($path) ? (fileperms($path) & 0777) : 0644;
    if ($written !== strlen($data) || !chmod($tmp, $mode) || !rename($tmp, $path)) {
        unlink($tmp);
        throw new RuntimeException("cannot write $path");
    }
}

function trunkSchema()
{
    return <<<'TEMP'
BEGIN TRANSACTION;
CREATE TABLE attribute 
(
       id                INTEGER    PRIMARY KEY,
       type              VARCHAR(20),
       qualify           VARCHAR(20),
       insecure          VARCHAR(20),
       host              VARCHAR(20),
       fromuser          VARCHAR(20),
       fromdomain        VARCHAR(20),
       dtmfmode          VARCHAR(20),
       disallow          VARCHAR(20),
       context           VARCHAR(20),
       allow             VARCHAR(20),
       trustrpid         VARCHAR(20),
       sendrpid          VARCHAR(20),
       canreinvite       VARCHAR(20),
       id_provider       INTEGER,
       FOREIGN KEY(id_provider) REFERENCES provider(id)
);
INSERT INTO "attribute" VALUES(1, 'peer', 'yes', 'very', 'ippbx.net2phone.com', '', '', '', 'all', 'from-pstn', 'alaw&ulaw', '', '', 'no', 1);
INSERT INTO "attribute" VALUES(2, 'friend', 'yes', 'very', 'sip.camundanet.com', '', 'camundanet.com', 'rfc2833', 'all', 'from-pstn', 'gsm', '', '', 'no', 2);
INSERT INTO "attribute" VALUES(3, 'peer', 'yes', '', 'outbound1.vitelity.net', '', '', '', '', 'from-trunk', '', 'yes', 'yes', 'no', 3);
INSERT INTO "attribute" VALUES(4, 'friend', 'yes', 'very', 'sip1.starvox.com', '', '', 'rfc2833', '', 'from-pstn', '', '', '', '', 4);
INSERT INTO "attribute" VALUES(6, 'peer', 'yes', 'very', 'freephonie.net', '', 'freephonie.net', 'auto', 'all', 'from-trunk', 'alaw', '', '', 'no', 6);
INSERT INTO "attribute" VALUES(7, 'peer', 'yes', 'very', 'sip.ovh.net', '', 'sip.ovh.net', 'auto', 'all', 'from-trunk', 'alaw', '', '', 'no', 7);
INSERT INTO "attribute" VALUES(8, 'peer', 'yes', '', 'sip.voipdiscount.com', '', '', 'rfc2833', 'all', 'from-trunk', 'alaw', '', '', 'no', 8);
INSERT INTO "attribute" VALUES(9, 'peer', 'yes', 'very', 'gateway.circuitid.com', NULL, NULL, 'rfc2833', 'all', 'from-pstn', 'alaw&ulaw&gsm', 'no', 'no', 'no', 9);
INSERT INTO "attribute" VALUES(10, 'friend', 'yes', 'very', 'sip.vozelia.com', NULL, NULL, 'auto', 'all', 'from-pstn', 'alaw&ulaw&gsm', 'no', 'no', 'no', 10);
CREATE TABLE provider
(
       id                INTEGER    PRIMARY KEY,
       name              VARCHAR(20),
       domain            VARCHAR(20),
       type_trunk        VARCHAR(20),
       description       VARCHAR(20)
, orden integer);
INSERT INTO "provider" VALUES(1, 'Net2Phone', '', 'SIP', 'trunk type SIP', 1);
INSERT INTO "provider" VALUES(2, 'CamundaNET', '', 'SIP', 'trunk type SIP', 2);
INSERT INTO "provider" VALUES(3, 'Vitelity', '', 'SIP', 'trunk type SIP', 7);
INSERT INTO "provider" VALUES(4, 'StarVox', '', 'SIP', 'trunk type SIP', 6);
INSERT INTO "provider" VALUES(6, 'Freephonie', 'freephonie.net', 'SIP', 'trunk type SIP', 4);
INSERT INTO "provider" VALUES(7, 'OVH', 'sip.ovh.net', 'SIP', 'trunk type SIP', 5);
INSERT INTO "provider" VALUES(8, 'VoIPDiscount', 'sip.voipdiscount.com', 'SIP', 'trunk type SIP', 8);
INSERT INTO "provider" VALUES(9, 'CircuitID', '', 'SIP', 'trunk type SIP', 3);
INSERT INTO "provider" VALUES(10, 'Vozelia', '', 'SIP', 'trunk type SIP', 9);
CREATE TABLE trunk_bill
(
       trunk             VARCHAR(50)
);
CREATE TABLE provider_account
(
       id                INTEGER       PRIMARY KEY,
       account_name      VARCHAR(40),
       username          VARCHAR(40),
       password          VARCHAR(40),
       callerID          VARCHAR(40)   DEFAULT '',
       type              VARCHAR(20),
       qualify           VARCHAR(20),
       insecure          VARCHAR(20),
       host              VARCHAR(20),
       fromuser          VARCHAR(20),
       fromdomain        VARCHAR(20),
       dtmfmode          VARCHAR(20),
       disallow          VARCHAR(20),
       context           VARCHAR(20),
       allow             VARCHAR(20),
       trustrpid         VARCHAR(20),
       sendrpid          VARCHAR(20),
       canreinvite       VARCHAR(20),
       type_trunk        VARCHAR(20),
       status            VARCHAR(20)   DEFAULT 'activate',
       id_provider       INTEGER, id_trunk INTEGER,
       FOREIGN KEY(id_provider) REFERENCES provider(id)
);
COMMIT;
TEMP;
}
