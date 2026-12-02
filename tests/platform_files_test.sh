#!/bin/sh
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
# shellcheck disable=SC2015  # pass/fail never fail
# Archivos de tlania-pbx que se ubican donde indica la capa de plataforma.
# - el archivo de Apache del proxy websocket de Asterisk vive en dir.apache_conf (Debian:
#   conf-available, habilitado por el empaquetado con a2enconf), sin dejar ningún archivo bajo /etc/httpd;
# - la configuración de vsftpd vive en file.vsftpd_conf (Debian: /etc/vsftpd.conf) con los
#   ajustes que tenía bajo /etc/vsftpd/ en EL; cómo se instala junto al conffile de Debian es
#   trabajo de empaquetado, no de tiempo de ejecución;
# - el helper de festival maneja festival.service, la unidad que entrega este repositorio (el paquete
#   festival de Debian no entrega unidad ni script de inicio);
# - cuando apache2 está instalado, el archivo de Apache se analiza por sí solo (con y sin
#   mod_proxy_wstunnel cargado: la guarda IfModule lo mantiene inerte sin el módulo).
# Los datos de plataforma provienen del clon hermano ../tlania-config_helpers (obligatorio).
# Usage: sh tests/platform_files_test.sh
top=$(cd "$(dirname "$0")/.." && pwd)
layer=$(dirname "$top")/tlania-config_helpers/platform
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1${2:+ ($2)}"; fails=$((fails + 1)); }
finish() {
    echo
    [ $fails -eq 0 ] && echo "all checks passed" || { echo "$fails check(s) failed"; exit 1; }
    exit 0
}

if [ ! -f "$layer/platform.sh" ] || [ ! -f "$layer/platform.d/debian13.conf" ]; then
    fail "platform layer found in the sibling checkout ../tlania-config_helpers" \
        "missing $layer: clone tlania-config_helpers next to tlania-pbx (branch debian13)"
    finish
fi
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
# una copia propiedad de quien ejecuta la prueba: como root la capa rechaza un archivo que root no posee
cp "$layer/platform.d/debian13.conf" "$tmp/debian13.conf"
chmod 644 "$tmp/debian13.conf"
TLANIA_PLATFORM_FILE=$tmp/debian13.conf
export TLANIA_PLATFORM_FILE
# shellcheck source=/dev/null
. "$layer/platform.sh"
get() { platform_get "$1" || { fail "platform key $1"; echo "__missing_$1__"; }; }

# --- Apache: el archivo del proxy websocket en dir.apache_conf ---
WS=$top/setup$(get dir.apache_conf)/wstunnel-asterisk.conf
[ -f "$WS" ] && pass "wstunnel-asterisk.conf in dir.apache_conf (${WS#"$top"/})" \
    || fail "wstunnel-asterisk.conf in dir.apache_conf" "${WS#"$top"/} missing"
[ ! -e "$top/setup/etc/httpd" ] && pass "no file left under setup/etc/httpd" \
    || fail "no file left under setup/etc/httpd"
if [ -f "$WS" ]; then
    grep -qx '<IfModule proxy_wstunnel_module>' "$WS" && grep -qx '</IfModule>' "$WS" \
        && pass "wstunnel: guarded by IfModule proxy_wstunnel_module" \
        || fail "wstunnel: guarded by IfModule proxy_wstunnel_module"
    grep -qx 'ProxyPass "/asterisk/ws" "wss://localhost:8089/asterisk/ws"' "$WS" \
        && pass "wstunnel: /asterisk/ws proxied to the Asterisk TLS websocket on 8089" \
        || fail "wstunnel: /asterisk/ws proxied to the Asterisk TLS websocket on 8089"
    grep -qx 'SSLProxyEngine On' "$WS" && pass "wstunnel: SSLProxyEngine On (wss backend)" \
        || fail "wstunnel: SSLProxyEngine On (wss backend)"
    grep -Eq '^[[:space:]]*(User|Group)[[:space:]]' "$WS" && fail "wstunnel: no User/Group directive" \
        || pass "wstunnel: no User/Group directive"
fi

# --- vsftpd: file.vsftpd_conf ---
VS=$top/setup$(get file.vsftpd_conf)
[ -f "$VS" ] && pass "vsftpd configuration at file.vsftpd_conf (${VS#"$top"/})" \
    || fail "vsftpd configuration at file.vsftpd_conf" "${VS#"$top"/} missing"
[ ! -e "$top/setup/etc/vsftpd" ] && pass "no EL directory setup/etc/vsftpd/" \
    || fail "no EL directory setup/etc/vsftpd/"
if [ -f "$VS" ]; then
    # los ajustes que tenía el archivo de EL (el comportamiento persistido del servicio FTP no cambia)
    for kv in anonymous_enable=NO local_enable=YES write_enable=YES local_umask=022 \
        dirmessage_enable=YES xferlog_enable=YES connect_from_port_20=YES xferlog_std_format=YES \
        pam_service_name=vsftpd userlist_enable=YES userlist_deny=NO listen=YES \
        tcp_wrappers=YES chroot_local_user=yes; do
        grep -qx "$kv" "$VS" && pass "vsftpd: $kv" || fail "vsftpd: $kv"
    done
    n=$(grep -Evc '^[[:space:]]*(#|$)' "$VS")
    [ "$n" = 14 ] && pass "vsftpd: no other active setting" || fail "vsftpd: no other active setting" "$n active lines"
    grep -q '/etc/vsftpd/' "$VS" && fail "vsftpd: no EL path /etc/vsftpd/" || pass "vsftpd: no EL path /etc/vsftpd/"
fi
# la lista de usuarios permanece donde vsftpd la busca de forma predeterminada en Debian (userlist_file)
[ -f "$top/setup/etc/vsftpd.user_list" ] && pass "vsftpd.user_list kept at /etc/vsftpd.user_list" \
    || fail "vsftpd.user_list kept at /etc/vsftpd.user_list"

# --- festival: el helper maneja la unidad que entrega este repositorio ---
FEST=$top/setup/usr/share/tlania/privileged/festival
UNIT=$top/setup/etc/systemd/system/festival.service
grep -Fqx "const FESTIVAL_UNIT = 'festival.service';" "$FEST" \
    && pass "festival helper: drives festival.service" || fail "festival helper: drives festival.service"
grep -Fqx "const SYSTEMCTL = '/usr/bin/systemctl';" "$FEST" \
    && pass "festival helper: through /usr/bin/systemctl" || fail "festival helper: through /usr/bin/systemctl"
[ -f "$UNIT" ] && pass "festival.service shipped by tlania-pbx" || fail "festival.service shipped by tlania-pbx"
grep -Eq 'unit\.festival' "$layer/platform.d/debian13.conf" \
    && fail "festival unit is Tlania's own, not a platform key" \
    || pass "festival unit is Tlania's own, not a platform key"

# --- análisis de Apache de forma aislada (solo donde apache2 está instalado, p. ej. tlania/base:deb13) ---
APACHE2=/usr/sbin/apache2
MODS=/usr/lib/apache2/modules
if [ -x "$APACHE2" ] && [ -d "$MODS" ] && [ -f "$WS" ]; then
    parse() { # $1: extra LoadModule lines
        cat >"$tmp/httpd.conf" <<EOF
ServerName localhost
PidFile $tmp/apache.pid
ErrorLog $tmp/error.log
Mutex file:$tmp default
LoadModule mpm_event_module $MODS/mod_mpm_event.so
LoadModule authz_core_module $MODS/mod_authz_core.so
$1
Include $WS
EOF
        "$APACHE2" -t -f "$tmp/httpd.conf" >"$tmp/out" 2>&1
    }
    if parse "LoadModule ssl_module $MODS/mod_ssl.so
LoadModule proxy_module $MODS/mod_proxy.so
LoadModule proxy_wstunnel_module $MODS/mod_proxy_wstunnel.so"; then
        pass "apache2 -t: wstunnel-asterisk.conf with ssl, proxy, proxy_wstunnel"
    else
        fail "apache2 -t: wstunnel-asterisk.conf with ssl, proxy, proxy_wstunnel" "$(cat "$tmp/out")"
    fi
    if parse ""; then
        pass "apache2 -t: wstunnel-asterisk.conf inert without proxy_wstunnel"
    else
        fail "apache2 -t: wstunnel-asterisk.conf inert without proxy_wstunnel" "$(cat "$tmp/out")"
    fi
else
    echo "SKIP: apache2 -t (no $APACHE2 here; runs in tlania/base:deb13)"
fi

finish
