#!/usr/bin/env bash
# F1: on a fresh install the %post of tlania-pbx runs before install_amp of tlaniaPBX created
# /var/www/html/admin, so installer.php skips the single sign-on file. tlaniaPBX runs the hooks
# of /usr/share/tlania/post-install-amp.d after every successful install_amp (its %posttrans
# and the deferred one of tlania-firstboot); tlania-pbx ships 50-pbx-sso there, which runs
#   setsid -w runuser -u asterisk -- /usr/bin/php <module_installer>/setup/installer.php --sso-only
# (as the %post does) and installs only the SSO file, idempotently.
# The admin directory seam (TLANIA_PBX_ADMIN_DIR) is honoured only with TLANIA_SCRIPTLET_TEST=1.
# Runs installer.php --sso-only and the hook against stubs; any user except root.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/.." && pwd)
installer=$repo/setup/installer.php
hook_src=$repo/setup/usr/share/tlania/post-install-amp.d/50-pbx-sso
spec=$repo/tlania-pbx.spec
sso_src=$repo/setup/var/www/html/admin/tlania_tlaniapbx_auth.php
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS $*"; }
bad() { fail=$((fail+1)); echo "FAIL $*"; }

if [ "$(id -u)" = 0 ]; then echo "SKIP: installer.php refuses to run as root"; exit 0; fi

sso() { # [admin dir] [extra args...]: installer.php --sso-only with the test seam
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

# --- the hook ---
[ -f "$hook_src" ] && ok "hook 50-pbx-sso exists" || bad "no $hook_src"
mkdir -p "$tmp/bin"
# setsid/runuser stubs: record argv, then run the command (as this user)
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
# the PHP of this host (not always /usr/bin/php)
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

# --- spec ---
body=$(sed '/^%changelog/,$d' "$spec")
files=$(sed -n '/^%files/,/^%changelog/p' "$spec")
grep -q "@PBX_INSTALLER@" <<< "$body" && grep -q '/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/setup/installer.php' <<< "$body" \
    && ok "spec: the hook gets the versioned installer.php path at build" || bad "spec: placeholder not substituted"
grep -Eq 'install (-D )?-m 0?755 .*post-install-amp\.d/50-pbx-sso' <<< "$body" && ok "spec: hook installed mode 0755" \
    || bad "spec: hook not installed 0755"
grep -Eq '^%attr\(0755, ?root, ?root\) /usr/share/tlania/post-install-amp\.d/50-pbx-sso$' <<< "$files" \
    && ok "%files: hook root:root 0755" || bad "%files: hook missing"
grep -Eq '^%dir %attr\(0755, ?root, ?root\) /usr/share/tlania/post-install-amp\.d$' <<< "$files" \
    && ok "%files: hook directory root:root 0755" || bad "%files: hook directory missing"

echo "pass=$pass fail=$fail"
[ "$fail" = 0 ]
