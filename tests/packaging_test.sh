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
# shellcheck disable=SC2016,SC2317,SC2034  # dcheck() evalúa el texto de su condición más tarde, con eval (ahí se leen las variables)
# .deb construido de tlania-pbx más comprobaciones estáticas de setup/installer.php, el
# helper de festival, su unidad y la tarea cron. Las comprobaciones del paquete leen el propio paquete con
# dpkg-deb (sin analizar el spec). Paquetes: $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh).
# Falla, nunca omite, cuando no está definido.
# Uso: TLANIA_DEB_DIR=<directorio con el .deb> bash tests/packaging_test.sh
set -u

REPO=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
INSTALLER=$REPO/setup/installer.php
FESTIVAL=$REPO/setup/usr/share/tlania/privileged/festival
UNIT=$REPO/setup/etc/systemd/system/festival.service
CRON=$REPO/setup/etc/cron.daily/asterisk_cleanup

fails=0; passes=0
pass() { echo "PASS: $*"; passes=$((passes + 1)); }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
# check "descripción" comando...: PASS cuando el comando tiene éxito
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
# refute "descripción" comando...: PASS cuando el comando falla (patrón ausente)
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }
# dcheck "descripción" 'condición': PASS cuando el texto de la condición, evaluado, tiene éxito
dcheck() { if eval "$2" >/dev/null 2>&1; then pass "$1"; else fail "$1"; fi; }
finish() { echo "tests: pass=$passes fail=$fails"; [ "$fails" -eq 0 ]; exit $?; }

check "menu.xml: well-formed" php -r 'exit(simplexml_load_file($argv[1]) === false ? 1 : 0);' "$REPO/menu.xml"
# endpoints_batch ya no existe (lo retira menu_obsolete); endpoint_configurator y control_panel son
# de tlania-endpointconfig2 y tlania-control-panel: aquí no se declaran, ni siquiera en comentarios
for id in endpoints_batch endpoint_configurator control_panel; do
    refute "menu.xml: no stale declaration of $id" grep -q "menuid=\"$id\"" "$REPO/menu.xml"
done

# --- installer.php ---
refute "installer: no shell execution functions" \
    grep -Eq '(^|[^a-zA-Z_>:])(exec|system|passthru|shell_exec|popen|proc_open)[[:space:]]*\(|`' "$INSTALLER"
refute "installer: no PRE_RELOAD/POST_RELOAD/AMPBIN" grep -Eq 'PRE_RELOAD|POST_RELOAD|AMPBIN' "$INSTALLER"
refute "installer: no chan_sip config files" grep -Eq 'sip_custom|sip_registrations|sip_register' "$INSTALLER"
refute "installer: no /tmp paths" grep -q '/tmp' "$INSTALLER"
check "installer: php -l" php -l "$INSTALLER"

# --- helper privilegiado de festival ---
check "festival helper: uses systemctl" grep -q '/usr/bin/systemctl' "$FESTIVAL"
refute "festival helper: no chkconfig/service" grep -Eq 'chkconfig|/sbin/service' "$FESTIVAL"
refute "festival helper: no shell-string execution" \
    grep -Eq '(^|[^a-zA-Z_>:])(exec|system|passthru|shell_exec|popen)[[:space:]]*\(|`' "$FESTIVAL"
check "festival helper: php -l" php -l "$FESTIVAL"

# --- systemd unit / cron ---
check "festival.service exists" test -f "$UNIT"
check "festival.service runs as asterisk" grep -q '^User=asterisk' "$UNIT"
check "cron cleanup runs as asterisk" grep -q 'runuser -u asterisk --' "$CRON"

# --- dead files ---
# UL-058 E-6: scripts AGI de terceros sin licencia que ningún plan de marcado usa
for f in setup/migrationFilesMonitor.php setup/migrationFilesMonitor2.php setup/bin/asterisk.reload \
         setup/etc/init.d/festival setup/asterisk/agi-bin/festival-script.pl \
         setup/asterisk/agi-bin/festival-weather-script.pl setup/asterisk/agi-bin/weather.agi \
         setup/asterisk/agi-bin/wakeconfirm.agi setup/asterisk/agi-bin/wakeup.php setup/asterisk/agi-bin/imap.agi; do
    refute "removed: $f" test -e "$REPO/$f"
done
refute "removed: setup/asterisk/moh/fpm-*.wav (FreePlay Music, licensed for Asterisk only, FX-98)" \
    compgen -G "$REPO/setup/asterisk/moh/fpm-*"
check "setup/asterisk/moh still holds music on hold (FX-98)" compgen -G "$REPO/setup/asterisk/moh/*.wav"
# UL-058 E-5: la música en espera es de Kevin MacLeod (CC-BY-3.0), con los nombres y el formato de antes:
# WAV PCM de 16 bits, mono, 8000 Hz (el formato nativo de la telefonía, sin transcodificar en Asterisk)
for f in do_tlania_dream_of_electric_sheep.wav la_terminal.wav little_tlania.wav; do
    check "music on hold $f: PCM 16-bit mono 8000 Hz WAV" python3 -I -c '
import sys, wave
w = wave.open(sys.argv[1], "rb")
sys.exit(0 if (w.getcomptype(), w.getnchannels(), w.getsampwidth(), w.getframerate()) == ("NONE", 1, 2, 8000) else 1)' \
        "$REPO/setup/asterisk/moh/$f"
done
check "music on hold: the three tracks of Kevin MacLeod replace the uncredited ones (UL-058 E-5)" \
    test "$(cd "$REPO/setup/asterisk/moh" && sha256sum do_tlania_dream_of_electric_sheep.wav la_terminal.wav little_tlania.wav | cut -c1-64 | paste -sd' ')" = "6dcb8a381980c84122318fb8239f2aa4e09cd03af1da7921779df3fc57b74b09 b879eee66f1922a57c47b974088818c1f997caa627b1b261cbb386eb716a95a6 f6a6217a7c9b5b334f30924eeeb4fc0af59cd42706c43b59e16e4cfdbcbe39e6"
refute "removed: setup/etc/asterisk/sip_notify_custom_*.conf" compgen -G "$REPO/setup/etc/asterisk/sip_notify_custom*"
check "installer.php: installs the SSO file as asterisk" grep -q "installSSO(\$SetupDir, \$AdminDir)" "$INSTALLER"
check "installer.php: the SSO file goes to /var/www/html/admin" grep -q "^\$AdminDir     = '/var/www/html/admin';" "$INSTALLER"

# --- el paquete construido -------------------------------------------------------------------------
P=tlania-pbx
[ -n "${TLANIA_DEB_DIR:-}" ] || { fail "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
ver=$(dpkg-parsechangelog -l "$REPO/debian/changelog" -S Version 2>/dev/null)
deb=$TLANIA_DEB_DIR/${P}_${ver}_all.deb
[ -f "$deb" ] || { fail "built package $(basename "$deb") in $TLANIA_DEB_DIR"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -c "$deb" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$T/list"
dpkg-deb -e "$deb" "$T/ctl"
# scripts de mantenedor sin sus comentarios (explican qué se eliminó y por qué)
for s in preinst postinst prerm postrm; do [ -f "$T/ctl/$s" ] && sed 's/^[[:space:]]*#.*//' "$T/ctl/$s" > "$T/ctl/$s.code"; done
dpkg-deb -x "$deb" "$T/root"
has()   { awk '{ print $3 }' "$T/list" | grep -qx "$1"; }
mode()  { awk -v p="$1" '$3 == p { print $1 }' "$T/list"; }
field() { dpkg-deb -f "$deb" "$1"; }
inst=/usr/share/tlania/module_installer/$P

# campos de control
dcheck "version continues the RPM line (5.0.0-19 -> 5.0.0.20 or later)" 'dpkg --compare-versions "$ver" ge 5.0.0.20'
dcheck "changelog distribution trixie" '[ "$(dpkg-parsechangelog -l "$REPO/debian/changelog" -S Distribution)" = trixie ]'
dcheck "source format 3.0 (native)" '[ "$(cat "$REPO/debian/source/format")" = "3.0 (native)" ]'
dcheck "Architecture: all" '[ "$(field Architecture)" = all ]'
dcheck "Section: comm" '[ "$(field Section)" = comm ]'
dep=$(field Depends)
for p in tlania-framework tlania-config-helpers tlaniapbx vsftpd php-cli php8.4-cli php8.4-sqlite3 psmisc sqlite3 procps; do
    dcheck "Depends names $p" 'tr "," "\n" <<< "$dep" | grep -qE "^ *$p( |\$)"'
done
dcheck "Depends: tlania-framework (>= 5.0.0.31) (corrected module trigger)" 'grep -q "tlania-framework (>= 5.0.0.31)" <<< "$dep"'
dcheck "Depends: tlaniapbx (>= 2.12.0.27)" 'grep -q "tlaniapbx (>= 2.12.0.27)" <<< "$dep"'
sug=$(field Suggests)
for p in festival libttspico-utils libasterisk-agi-perl libdate-manip-perl libdata-uuid-perl libmail-imapclient-perl libmime-tools-perl; do
    dcheck "Suggests names $p" 'tr "," "\n" <<< "$sug" | grep -qE "^ *$p( |\$)"'
done
dcheck "festival and pico only suggested (TTS degrades without them)" '! grep -qE "festival|pico" <<< "$dep"'

# PEAR: todo archivo del paquete que carga una biblioteca de php-pear (por ejemplo, hangup.agi carga
# Console/Getopt.php) obliga a declarar php-pear en Depends; no basta con que llegue por otro paquete
pear_users=$(grep -rlE "(require|include)(_once)?[[:space:]]*\(?[[:space:]]*['\"](PEAR|System|Console/Getopt|Archive/Tar|Structures/Graph|XML/Util|OS/Guess)\.php['\"]" "$T/root" 2>/dev/null)
dcheck "the package ships files that load PEAR libraries (hangup.agi: Console/Getopt.php)" \
    'grep -q "/var/lib/asterisk/agi-bin/hangup.agi$" <<< "$pear_users"'
dcheck "Depends names php-pear when a shipped file loads a PEAR library" \
    '[ -z "$pear_users" ] || tr "," "\n" <<< "$dep" | grep -qE "^ *php-pear( |\$)"'

# contenido
modconf=$(cat "$T/root$inst/module.conf" 2>/dev/null)
dcheck "installer directory without version: menu.xml, module.conf, installer.php, db.info" \
    'has "$inst/menu.xml" && has "$inst/module.conf" && has "$inst/setup/installer.php" && has "$inst/setup/db/db.info"'
dcheck "installer directory: extensions_override and the SSO source installer.php copies" \
    'has "$inst/setup/extensions_override_tlania.conf" && has "$inst/setup/var/www/html/admin/tlania_tlaniapbx_auth.php"'
dcheck "module.conf: menu_remove=pbxconfig" 'grep -qx "menu_remove=pbxconfig" <<< "$modconf"'
dcheck "module.conf: menu_obsolete=endpoints_batch" 'grep -qx "menu_obsolete=endpoints_batch" <<< "$modconf"'
dcheck "module.conf: installer=always" 'grep -qx "installer=always" <<< "$modconf"'
dcheck "module.conf: db=setup/db" 'grep -qx "db=setup/db" <<< "$modconf"'
for m in asterisk_cli conference extensions_batch festival file_editor monitoring qr_batch recordings userlist voicemail; do
    dcheck "module $m under /var/www/html/modules" 'has /var/www/html/modules/$m/'
done
dcheck "nothing under /var/www/html/admin (owned by install_amp as asterisk)" '! awk "{print \$3}" "$T/list" | grep -q "^/var/www/html/admin"'
dcheck "AGI scripts in /var/lib/asterisk/agi-bin, 0755" '[ "$(mode /var/lib/asterisk/agi-bin/intervenir.agi)" = -rwxr-xr-x ] && [ "$(mode /var/lib/asterisk/agi-bin/hangup.agi)" = -rwxr-xr-x ]'
dcheck "UL-058 E-6: no third-party AGI script without a license shipped" \
    '! awk "{print \$3}" "$T/list" | grep -qE "^/var/lib/asterisk/agi-bin/(festival-script\.pl|festival-weather-script\.pl|weather\.agi|wakeconfirm\.agi|wakeup\.php|imap\.agi)$"'
dcheck "music on hold in /var/lib/asterisk/moh, 0644" '[ "$(mode /var/lib/asterisk/moh/little_tlania.wav)" = -rw-r--r-- ]'
dcheck "default MOH directory /var/lib/asterisk/moh is not empty (FX-98)" \
    'awk "{print \$3}" "$T/list" | grep -qE "^/var/lib/asterisk/moh/[^/]+\.wav$"'
for f in fpm-calm-river.wav fpm-sunshine.wav fpm-world-mix.wav; do
    dcheck "FreePlay Music track $f not shipped (licensed for Asterisk only, FX-98)" '! has /var/lib/asterisk/moh/$f'
done
dcheck "MOH names differ from tlania-asterisk-moh (opsound 2.03: macroform-*, manolo_camp-*, reno_project-*)" \
    '! awk "{print \$3}" "$T/list" | grep -qE "^/var/lib/asterisk/moh/(macroform|manolo_camp|reno_project)-"'
dcheck "privileged helper festival 0755" '[ "$(mode /usr/share/tlania/privileged/festival)" = -rwxr-xr-x ]'
dcheck "post-install-amp hook 50-pbx-sso 0755" '[ "$(mode /usr/share/tlania/post-install-amp.d/50-pbx-sso)" = -rwxr-xr-x ]'
dcheck "hook: the unversioned installer.php path replaced the placeholder at build" \
    'grep -qx "installer='"'"'$inst/setup/installer.php'"'"'" "$T/root/usr/share/tlania/post-install-amp.d/50-pbx-sso" && ! grep -q @PBX_INSTALLER@ "$T/root/usr/share/tlania/post-install-amp.d/50-pbx-sso"'
dcheck "cron job /etc/cron.daily/asterisk_cleanup 0755" '[ "$(mode /etc/cron.daily/asterisk_cleanup)" = -rwxr-xr-x ]'
dcheck "Apache conf in conf-available" 'has /etc/apache2/conf-available/wstunnel-asterisk.conf'
dcheck "festival.service in /usr/lib/systemd/system" 'has /usr/lib/systemd/system/festival.service'
dcheck "Tlania festival init file /etc/tlania/festival/tlania.scm" 'has /etc/tlania/festival/tlania.scm'
dcheck "/var/log/festival from tmpfiles.d (asterisk-owned at run time, R7)" 'grep -qE "^d /var/log/festival 0755 asterisk asterisk" "$T/root/usr/lib/tmpfiles.d/$P.conf"'
dcheck "conffiles: the Apache conf, the cron job and tlania.scm" \
    'grep -qx /etc/apache2/conf-available/wstunnel-asterisk.conf "$T/ctl/conffiles" && grep -qx /etc/cron.daily/asterisk_cleanup "$T/ctl/conffiles" && grep -qx /etc/tlania/festival/tlania.scm "$T/ctl/conffiles"'
dcheck "R6: the package ships no vsftpd file (vsftpd.conf belongs to vsftpd)" '! awk "{print \$3}" "$T/list" | grep -q vsftpd'
dcheck "R9: nothing under /usr/local, /tftpboot or /etc/init.d" '! awk "{print \$3}" "$T/list" | grep -qE "^/(usr/local|tftpboot|etc/init\.d)(/|$)"'
dcheck "R7: every file root:root in the archive" '! awk "\$2 != \"root/root\"" "$T/list" | grep -q .'
dcheck "no world-writable file" '! awk "\$1 ~ /^-.......w/" "$T/list" | grep -q .'
dcheck "PHP QR Code build tools left out (not used at run time)" '! awk "{print \$3}" "$T/list" | grep -q phpqrcode/tools'
dcheck "module PHP files and data are not executable" '! awk "\$1 ~ /^-..x/ { print \$3 }" "$T/list" | grep -qE "^/(var/www|usr/share/tlania/module_installer|etc/(apache2|tlania))/"'
dcheck "no triggers file (a module never declares interest, R5)" '[ ! -e "$T/ctl/triggers" ]'

# scripts de mantenedor
for s in preinst postinst prerm postrm; do
    [ -f "$T/ctl/$s" ] || continue
    dcheck "$s: shellcheck -s sh clean" 'shellcheck -s sh "$T/ctl/$s"'
    dcheck "$s: set -e" 'grep -qx "set -e" "$T/ctl/$s"'
    dcheck "$s: never runs the menu/DB tools (R5)" '! grep -qE "tlania-(menumerge|menuremove|dbprocess)|installer\.php" "$T/ctl/$s.code"'
    dcheck "$s: R6: never edits vsftpd.conf" '! grep -q vsftpd "$T/ctl/$s.code"'
    dcheck "$s: R8: no hand-written systemctl enable" '! grep -qE "systemctl (--[a-z-]+ )*enable" "$T/ctl/$s.code"'
done
dcheck "postinst: dialplan reload as asterisk, only when asterisk.service is active, non-fatal" \
    'grep -q "is-active --quiet asterisk.service" "$T/ctl/postinst" && grep -q "runuser -u asterisk -- /usr/sbin/asterisk -rx \"dialplan reload\"" "$T/ctl/postinst"'
dcheck "postinst: enables wstunnel-asterisk with apache2_invoke enconf" 'grep -q "apache2_invoke enconf wstunnel-asterisk" "$T/ctl/postinst"'
dcheck "prerm remove: disables wstunnel-asterisk" 'grep -q "apache2_invoke disconf wstunnel-asterisk" "$T/ctl/prerm"'
dcheck "festival.service: never enabled by the package (only re-enabled when it was enabled, from the Festival page)" \
    '[ "$(grep -c "deb-systemd-helper enable .festival.service" "$T/ctl/postinst")" = "$(grep -A2 "was-enabled .festival.service" "$T/ctl/postinst" | grep -c "deb-systemd-helper enable")" ]'
dcheck "festival.service: started only through deb-systemd-invoke (skips a disabled unit)" \
    '! grep -qE "systemctl (--[a-z-]+ )*(start|restart)" "$T/ctl/postinst.code"'
dcheck "festival.service: stopped on remove and purged by debhelper" \
    'grep -q "deb-systemd-invoke stop .*festival.service" "$T/ctl/prerm" && grep -q "deb-systemd-helper purge .*festival.service" "$T/ctl/postrm"'
dcheck "postrm purge files the purge request and activates the trigger" \
    'grep -q "$P.purge" "$T/ctl/postrm" && grep -q "dpkg-trigger --no-await /usr/share/tlania/module_installer" "$T/ctl/postrm"'
dcheck "postrm handles every case of \$1 (R4)" 'grep -qE "remove\|upgrade\|failed-upgrade\|abort-install\|abort-upgrade\|disappear\)" "$T/ctl/postrm"'
finish
