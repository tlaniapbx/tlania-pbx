#!/usr/bin/env bash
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
# En una instalación nueva el %post de tlania-pbx se ejecuta antes de que install_amp de tlaniaPBX cree
# /var/www/html/admin, por lo que installer.php omite el archivo de inicio de sesión único. tlaniaPBX ejecuta los hooks
# de /usr/share/tlania/post-install-amp.d después de cada install_amp exitoso (su %posttrans
# y el diferido de tlania-firstboot); tlania-pbx entrega ahí 50-pbx-sso, que ejecuta
#   setsid -w runuser -u asterisk -- /usr/bin/php <module_installer>/setup/installer.php --sso-only
# (como lo hace el %post) e instala solo el archivo SSO, de forma idempotente.
# El punto de inyección del directorio admin (TLANIA_PBX_ADMIN_DIR) solo se respeta con TLANIA_SCRIPTLET_TEST=1.
# Ejecuta installer.php --sso-only y el hook contra stubs; cualquier usuario excepto root. También se comprueba el hook tal
# como está construido en el .deb de $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh).
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/.." && pwd)
installer=$repo/setup/installer.php
hook_src=$repo/setup/usr/share/tlania/post-install-amp.d/50-pbx-sso
sso_src=$repo/setup/var/www/html/admin/tlania_tlaniapbx_auth.php
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }

if [ "$(id -u)" = 0 ]; then echo "SKIP: installer.php refuses to run as root"; exit 0; fi

sso() { # [directorio admin] [argumentos extra...]: installer.php --sso-only con el punto de inyección de prueba
    local dir=$1; shift
    out=$(TLANIA_SCRIPTLET_TEST=1 TLANIA_PBX_ADMIN_DIR="$dir" php "$installer" --sso-only "$@" 2>&1)
    rc=$?
}

# --- installer.php --sso-only ---
mkdir -p "$tmp/admin"
sso "$tmp/admin"
[ "$rc" = 0 ] && ok "--sso-only exits 0" || bad "--sso-only rc $rc: $out"
cmp -s "$sso_src" "$tmp/admin/tlania_tlaniapbx_auth.php" && ok "--sso-only installs the SSO file" \
    || bad "SSO file not installed: $(ls -A "$tmp/admin")"
grep -qE 'trunk\.db|acl\.db|macros|extensions_override' <<< "$out" && bad "--sso-only ran other steps: $out" \
    || ok "--sso-only runs no other step"
[ "$(stat -c %a "$tmp/admin/tlania_tlaniapbx_auth.php" 2>/dev/null)" = 644 ] && ok "SSO file mode 0644" \
    || bad "mode $(stat -c %a "$tmp/admin/tlania_tlaniapbx_auth.php" 2>/dev/null)"
sso "$tmp/admin"
[ "$rc" = 0 ] && cmp -s "$sso_src" "$tmp/admin/tlania_tlaniapbx_auth.php" \
    && [ "$(ls -A "$tmp/admin")" = tlania_tlaniapbx_auth.php ] \
    && ok "second run: same file, no temporary file left (idempotent)" || bad "second run rc $rc: $(ls -A "$tmp/admin")"
sso "$tmp/missing"
[ "$rc" = 0 ] && [ ! -e "$tmp/missing" ] && grep -q "NOTICE: $tmp/missing not present" <<< "$out" \
    && ok "admin directory missing: notice, nothing created" || bad "missing dir rc $rc: $out"
sso "$tmp/admin" --bogus
[ "$rc" = 2 ] && grep -q 'usage' <<< "$out" && ok "unknown argument: usage, exit 2" || bad "unknown argument rc $rc: $out"
out=$(env -u TLANIA_SCRIPTLET_TEST TLANIA_PBX_ADMIN_DIR="$tmp/admin2" php "$installer" --sso-only 2>&1)
grep -q 'NOTICE: /var/www/html/admin not present' <<< "$out" || [ -d /var/www/html/admin ] \
    && [ ! -e "$tmp/admin2" ] && ok "TLANIA_PBX_ADMIN_DIR ignored without TLANIA_SCRIPTLET_TEST=1" \
    || bad "admin dir seam leaks: $out"

# --- el hook ---
[ -f "$hook_src" ] && ok "hook 50-pbx-sso exists" || bad "no $hook_src"
mkdir -p "$tmp/bin"
# stubs de setsid/runuser: registran argv y luego ejecutan el comando (como este usuario)
cat > "$tmp/bin/setsid" <<'EOF'
#!/bin/bash
printf 'setsid %s\n' "$*" >> "$CALLS"
[ "$1" = -w ] && shift
exec "$@"
EOF
cat > "$tmp/bin/runuser" <<'EOF'
#!/bin/bash
printf 'runuser %s\n' "$*" >> "$CALLS"
[ "$1" = -u ] && [ "$3" = -- ] && shift 3
# se usa el PHP de este equipo (no siempre está en /usr/bin/php)
[ "$1" = /usr/bin/php ] && shift && exec php "$@"
exec "$@"
EOF
chmod +x "$tmp/bin/"*
sed "s|@PBX_INSTALLER@|$installer|g" "$hook_src" > "$tmp/hook" 2>/dev/null; chmod +x "$tmp/hook"
hook() { # <admin dir>
    : > "$tmp/calls"
    out=$(CALLS="$tmp/calls" PATH="$tmp/bin:$PATH" TLANIA_SCRIPTLET_TEST=1 TLANIA_PBX_ADMIN_DIR="$1" \
        bash "$tmp/hook" 2>&1 < /dev/null)
    rc=$?
}
rm -rf "$tmp/admin"; mkdir -p "$tmp/admin"; hook "$tmp/admin"
[ "$rc" = 0 ] && ok "hook exits 0" || bad "hook rc $rc: $out"
grep -qxF "runuser -u asterisk -- /usr/bin/php $installer --sso-only" "$tmp/calls" \
    && grep -qxF "setsid -w runuser -u asterisk -- /usr/bin/php $installer --sso-only" "$tmp/calls" \
    && ok "hook: setsid -w runuser -u asterisk -- /usr/bin/php installer.php --sso-only" || bad "hook calls: $(cat "$tmp/calls")"
cmp -s "$sso_src" "$tmp/admin/tlania_tlaniapbx_auth.php" && ok "hook installs the SSO file" || bad "hook: SSO file missing"
hook "$tmp/admin"
[ "$rc" = 0 ] && cmp -s "$sso_src" "$tmp/admin/tlania_tlaniapbx_auth.php" && ok "hook run twice: idempotent" || bad "second hook rc $rc"
sed "s|@PBX_INSTALLER@|$tmp/none/installer.php|g" "$hook_src" > "$tmp/hook" 2>/dev/null
hook "$tmp/admin"
[ "$rc" != 0 ] && grep -q "$tmp/none/installer.php" <<< "$out" && ok "installer missing: hook fails and says so" \
    || bad "installer missing: rc $rc $out"

# --- el hook en el paquete construido ---
ver=$(dpkg-parsechangelog -l "$repo/debian/changelog" -S Version 2>/dev/null)
deb=${TLANIA_DEB_DIR:-}/tlania-pbx_${ver}_all.deb
if [ -n "${TLANIA_DEB_DIR:-}" ] && [ -f "$deb" ]; then
    list=$(dpkg-deb -c "$deb")
    built=$(dpkg-deb --fsys-tarfile "$deb" | tar -xO ./usr/share/tlania/post-install-amp.d/50-pbx-sso)
    grep -qx "installer='/usr/share/tlania/module_installer/tlania-pbx/setup/installer.php'" <<< "$built" \
        && ok "deb: the hook gets the unversioned installer.php path at build" || bad "deb: placeholder not substituted"
    grep -Eq '^-rwxr-xr-x root/root .* \./usr/share/tlania/post-install-amp\.d/50-pbx-sso$' <<< "$list" \
        && ok "deb: hook root:root 0755" || bad "deb: hook missing or not 0755"
    grep -Eq '^drwxr-xr-x root/root .* \./usr/share/tlania/post-install-amp\.d/$' <<< "$list" \
        && ok "deb: hook directory root:root 0755" || bad "deb: hook directory missing"
    grep -q '\./usr/share/tlania/module_installer/tlania-pbx/setup/var/www/html/admin/tlania_tlaniapbx_auth.php$' <<< "$list" \
        && ok "deb: SSO source in the installer directory" || bad "deb: SSO source missing"
else
    bad "built package tlania-pbx_${ver}_all.deb in TLANIA_DEB_DIR='${TLANIA_DEB_DIR:-}'"
fi

echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
