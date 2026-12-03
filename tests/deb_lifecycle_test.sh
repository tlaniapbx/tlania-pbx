#!/bin/bash
# Tlania PBX
# Open Source IP Telephony and Unified Communications
# https://github.com/tlaniapbx
# Based on Issabel 5
#
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2016,SC2317,SC2034  # check() evalúa el texto de su condición más tarde, con eval (ahí se leen las variables)
# tlania-pbx instalado y su ciclo de vida de dpkg: la pasada de
# tlania-framework creó el menú de PBX y las bases de datos del módulo (control_panel_design,
# trunk, meetme) y ejecutó setup/installer.php; la configuración de Apache está habilitada; festival.service está
# instalado pero ni habilitado ni iniciado; /etc/vsftpd.conf es idéntico byte por byte a lo que entregó
# vsftpd. remove retira los menús y conserva las bases de datos; una reinstalación ejecuta "update",
# nunca "install"; purge elimina las bases de datos y el registro del módulo.
# Se ejecuta como root con systemd como PID 1, tlaniapbx instalado y el paquete construido en
# $TLANIA_DEB_DIR (listado en .github/ci/skip hasta que el flujo deb13 instale tlaniapbx);
# deja el paquete instalado de nuevo.
# Uso: TLANIA_DEB_DIR=<directorio con el .deb> bash tests/deb_lifecycle_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; return 1; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-pbx
STATE=/var/lib/tlania/modules; LOG=/var/log/tlania/module-sync.log; DB=/var/www/db
[ "$(id -u)" = 0 ] || { bad "runs as root"; finish; }
[ -d /run/systemd/system ] || { bad "systemd is PID 1 (run in a tlania/base:deb13 container)"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version)
deb=${TLANIA_DEB_DIR:-}/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $deb (TLANIA_DEB_DIR)"; finish; }
status() { dpkg-query -W -f='${db:Status-Status}' "$P" 2>/dev/null; }
[ "$(status)" = installed ] || apt-get install -y -qq "$deb" >/dev/null 2>&1
T=$(mktemp -d)
cleanup() { [ "$(status)" = installed ] || dpkg -i "$deb" >/dev/null 2>&1; rm -rf "$T"; }
trap cleanup EXIT

menu() { sqlite3 "$DB"/menu.db "select count(*) from menu where id='$1'"; }
lastlog() { grep " $P " "$LOG" | tail -1; }
db_up() { mariadb-admin ping >/dev/null 2>&1; }
meetme() { [ -n "$(mariadb -N -e "SHOW DATABASES LIKE 'meetme'" 2>/dev/null)" ]; }
trunkrow() { [ "$(runuser -u asterisk -- sqlite3 "$DB"/trunk.db "select count(*) from trunk_lifecycle_probe" 2>/dev/null)" = 1 ]; }
vsftpd_pristine() {
    local want
    want=$(dpkg-query -W -f='${Conffiles}\n' vsftpd | awk '$1 == "/etc/vsftpd.conf" { print $2 }')
    [ -n "$want" ] && [ "$(md5sum < /etc/vsftpd.conf | cut -d' ' -f1)" = "$want" ]
}

# installed state
check "installed" '[ "$(status)" = installed ]'
check "menu rows pbxconfig and its pages present after the framework pass" '[ "$(menu pbxconfig)" = 1 ] && [ "$(menu voicemail)" = 1 ]'
check "legacy menu id endpoints_batch absent (menu_obsolete)" '[ "$(menu endpoints_batch)" = 0 ]'
check "module record = installed version" '[ "$(cat "$STATE/$P.version")" = "$ver" ]'
check "tlania-module-sync --check exits 0" 'tlania-module-sync --check >/dev/null'
check "sqlite databases of db.info owned by asterisk" '[ "$(stat -c %U $DB/trunk.db)" = asterisk ] && [ "$(stat -c %U $DB/control_panel_design.db)" = asterisk ]'
check "meetme database created in MariaDB" 'db_up && meetme'
check "installer.php: extensions_override include written as asterisk" 'grep -q "^#include extensions_override_tlania.conf" /etc/asterisk/extensions_override_tlaniapbx.conf && [ "$(stat -c %U /etc/asterisk/extensions_override_tlania.conf)" = asterisk ]'
check "R6: /etc/vsftpd.conf byte-identical to the vsftpd conffile" 'vsftpd_pristine'
check "wstunnel-asterisk conf enabled (a2enconf)" '[ -L /etc/apache2/conf-enabled/wstunnel-asterisk.conf ]'
check "apache2 configuration valid" 'apache2ctl -t >/dev/null 2>&1'
check "festival.service installed, neither enabled nor active" '[ -f /usr/lib/systemd/system/festival.service ] && ! systemctl is-enabled --quiet festival.service && ! systemctl is-active --quiet festival.service'
check "/var/log/festival asterisk:asterisk 0755 (tmpfiles.d)" '[ "$(stat -c "%U:%G %a" /var/log/festival)" = "asterisk:asterisk 755" ]'
check "AGI scripts executable, music on hold readable" '[ -x /var/lib/asterisk/agi-bin/wakeup.php ] && [ -r /var/lib/asterisk/moh/little_tlania.wav ] && ! ls /var/lib/asterisk/moh/fpm-* >/dev/null 2>&1'
check "post-install-amp hook names the installed installer.php" 'grep -q "^installer=./usr/share/tlania/module_installer/tlania-pbx/setup/installer.php.$" /usr/share/tlania/post-install-amp.d/50-pbx-sso && [ -f /usr/share/tlania/module_installer/tlania-pbx/setup/installer.php ]'

runuser -u asterisk -- sqlite3 $DB/trunk.db "CREATE TABLE IF NOT EXISTS trunk_lifecycle_probe (v TEXT); DELETE FROM trunk_lifecycle_probe; INSERT INTO trunk_lifecycle_probe VALUES ('user data');"
check "seeded a row in trunk.db" 'trunkrow'
systemctl start festival.service >/dev/null 2>&1 || true

dpkg -r $P > "$T/out" 2>&1; rc=$?
check "remove: dpkg succeeds" '[ "$rc" = 0 ] || { cat "$T/out"; false; }'
check "remove: the pass logged removed" 'lastlog | grep -q "$P removed ok"'
check "remove: menu rows gone" '[ "$(menu pbxconfig)" = 0 ] && [ "$(menu voicemail)" = 0 ]'
check "remove: databases and data kept (D40)" 'trunkrow && [ -f $DB/control_panel_design.db ] && meetme'
check "remove: wstunnel-asterisk conf disabled, apache2 still valid" '[ ! -e /etc/apache2/conf-enabled/wstunnel-asterisk.conf ] && apache2ctl -t >/dev/null 2>&1'
check "remove: festival.service stopped" '! systemctl is-active --quiet festival.service'
check "remove: record kept with state removed" '[ -e "$STATE/$P.version" ] && [ -e "$STATE/$P.removed" ]'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "reinstall after remove: dpkg succeeds" '[ "$rc" = 0 ]'
check "reinstall after remove: update, never install" 'lastlog | grep -q "$P update ok" && [ -z "$(ls $DB | grep -E "^(trunk|control_panel_design)_")" ]'
check "reinstall after remove: menu rows back, data intact" '[ "$(menu pbxconfig)" = 1 ] && trunkrow && [ ! -e "$STATE/$P.removed" ]'
check "reinstall after remove: wstunnel-asterisk conf enabled again" '[ -L /etc/apache2/conf-enabled/wstunnel-asterisk.conf ]'
check "R6: /etc/vsftpd.conf still byte-identical" 'vsftpd_pristine'

# seguridad como root: /var/log/festival pertenece a asterisk; lo que asterisk planta allí (un enlace
# a un archivo de root) lo elimina asterisk como nombre, y root nunca lo sigue en purge
install -m 0600 /dev/null "$T/victim"; echo keep > "$T/victim"
runuser -u asterisk -- sh -c 'echo log > /var/log/festival/festival.log; ln -s "$1" /var/log/festival/planted' sh "$T/victim"

dpkg --purge $P > "$T/out" 2>&1; rc=$?
check "purge: planted link in /var/log/festival not followed (target untouched)" '[ "$(cat "$T/victim")" = keep ]'
check "purge: dpkg succeeds" '[ "$rc" = 0 ] || { cat "$T/out"; false; }'
check "purge: sqlite databases deleted" '[ ! -e $DB/trunk.db ] && [ ! -e $DB/control_panel_design.db ]'
check "purge: meetme database dropped" 'db_up && ! meetme'
check "purge: record and request gone" '[ -z "$(ls "$STATE" | grep "^$P\.")" ]'
check "purge: menu rows gone" '[ "$(menu pbxconfig)" = 0 ]'
check "purge: festival log directory and the unit gone" '[ ! -e /var/log/festival ] && [ ! -e /usr/lib/systemd/system/festival.service ]'
check "purge: conf-available file gone, apache2 still valid" '[ ! -e /etc/apache2/conf-available/wstunnel-asterisk.conf ] && apache2ctl -t >/dev/null 2>&1'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "install after purge: install action, menu rows and databases back" '[ "$rc" = 0 ] && lastlog | grep -q "$P install ok" && [ "$(menu pbxconfig)" = 1 ] && [ -f $DB/trunk.db ]'
check "tlania-module-sync --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
finish
