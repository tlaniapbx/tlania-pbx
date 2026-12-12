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
# Texto a voz del menú PBX: Festival se retiró por completo y la entrada «Text to Speech» (Herramientas)
# abre la página Mensajes de voz sintetizada (ttsprompts) de la configuración de tlaniaPBX, cuyo motor
# por omisión es Piper. Se comprueba:
# - menu.xml: sin la entrada festival; text_to_speech bajo tools, enmarcada hacia ttsprompts, solo administradores;
# - module.conf: menu_obsolete retira festival (fila de menu.db y recurso de acl.db) en cada aplicación;
# - el repositorio ya no entrega el módulo, el helper privilegiado, festival.service ni tlania.scm;
# - debian/: nada instala ni arranca Festival; la actualización detiene y olvida la unidad vieja y
#   retira el conffile tlania.scm; control recomienda ttsprompts y ya no sugiere festival ni pico.
# Uso: bash tests/tts_menu_test.sh
set -u

REPO=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
fails=0; passes=0
pass() { echo "PASS: $*"; passes=$((passes + 1)); }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }

# atributo de un menuitem de menu.xml ('' cuando no existe)
item() {
    php -r '$x = simplexml_load_file($argv[1]);
        foreach ($x->menulist->menuitem as $m) if ((string)$m["menuid"] === $argv[2]) {
            if ($argv[3] === "groups") { $g = array(); foreach ($m->permissions->group as $p) $g[] = (string)$p["name"]; echo implode(",", $g); }
            else echo (string)$m[$argv[3]];
        }' "$REPO/menu.xml" "$1" "$2"
}

# --- menú ---
refute "menu.xml: no festival entry" grep -q 'menuid="festival"' "$REPO/menu.xml"
check "menu.xml: text_to_speech entry" test -n "$(item text_to_speech menuid)"
check "menu.xml: text_to_speech is labelled \"Text to Speech\"" test "$(item text_to_speech desc)" = "Text to Speech"
check "menu.xml: text_to_speech sits under Tools" test "$(item text_to_speech parent)" = tools
check "menu.xml: text_to_speech keeps the place of Festival (order 84)" test "$(item text_to_speech order)" = 84
check "menu.xml: text_to_speech is a framed tlaniaPBX page, not a module" test "$(item text_to_speech module)" = no
check "menu.xml: text_to_speech opens the Synthesized Voice Messages page (ttsprompts)" \
    test "$(item text_to_speech link)" = "/admin/config.php?display=ttsprompts"
check "menu.xml: text_to_speech only for administrators" test "$(item text_to_speech groups)" = administrator

# --- retiro de la entrada vieja en la actualización ---
obsolete=$(sed -n 's/^menu_obsolete=//p' "$REPO/module.conf" | tr ',' ' ')
check "module.conf: menu_obsolete removes festival on every apply" grep -qw festival <<< "$obsolete"
check "module.conf: menu_obsolete still removes endpoints_batch" grep -qw endpoints_batch <<< "$obsolete"

# --- archivos de Festival retirados ---
for f in modules/festival setup/usr/share/tlania/privileged/festival setup/etc/systemd/system/festival.service \
         setup/etc/tlania/festival tests/festival_helper_test.php; do
    refute "removed: $f" test -e "$REPO/$f"
done

# --- empaquetado ---
for f in debian/rules debian/tlania-pbx.install debian/tlania-pbx.tmpfiles; do
    refute "$f: nothing installs or starts Festival" grep -qi festival "$REPO/$f"
done
check "maintscript: rm_conffile of the old /etc/tlania/festival/tlania.scm" \
    grep -qE '^rm_conffile /etc/tlania/festival/tlania\.scm [0-9]' "$REPO/debian/tlania-pbx.maintscript"
check "preinst upgrade: stops the old festival.service while its unit still exists" \
    grep -q 'deb-systemd-invoke stop festival.service' "$REPO/debian/tlania-pbx.preinst"
check "postinst configure: forgets the old festival.service (deb-systemd-helper purge)" \
    grep -q 'deb-systemd-helper purge festival.service' "$REPO/debian/tlania-pbx.postinst"
check "postinst: the cleanup only runs when no festival.service unit exists any more" \
    grep -q '! -e /usr/lib/systemd/system/festival.service' "$REPO/debian/tlania-pbx.postinst"
check "postinst: after the debhelper section, removes the emptied /etc/tlania/festival (rmdir only)" \
    sh -c 'sed -n "/^#DEBHELPER#/,\$p" "$1" | grep -q "rmdir /etc/tlania/festival"' sh "$REPO/debian/tlania-pbx.postinst"
ctl=$(sed -n '/^Package: tlania-pbx/,$p' "$REPO/debian/control")
refute "control: Festival and pico are no longer suggested nor described" grep -qiE 'festival|pico' <<< "$ctl"
check "control: recommends the Synthesized Voice Messages module (target of the menu entry)" \
    grep -q 'tlaniapbx-module-ttsprompts' <<< "$(sed -n '/^Recommends:/,/^[A-Z]/p' <<< "$ctl")"
check "control: the description names Piper" grep -q 'Piper' <<< "$ctl"

echo "tests: pass=$passes fail=$fails"
[ "$fails" -eq 0 ]
