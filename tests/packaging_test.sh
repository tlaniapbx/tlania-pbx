#!/bin/bash
# Comprobaciones estáticas de empaquetado de tlania-pbx en EL10 (AlmaLinux 10, dnf, systemd).
# Uso: bash tests/packaging_test.sh   (desde cualquier lugar; termina con 1 ante cualquier FAIL)
set -u

REPO=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
# capa de pruebas docker: tlania-distro/docker, junto a este repositorio en el workspace
DOCKER_DIR=$(cd "$REPO/.." && pwd)/tlania-distro/docker
SPEC=$REPO/tlania-pbx.spec
INSTALLER=$REPO/setup/installer.php
FESTIVAL=$REPO/setup/usr/share/tlania/privileged/festival
UNIT=$REPO/setup/etc/systemd/system/festival.service
CRON=$REPO/setup/etc/cron.daily/asterisk_cleanup

fails=0
pass() { echo "PASS: $*"; }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
# check "descripción" comando...: PASS cuando el comando tiene éxito
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
# refute "descripción" comando...: PASS cuando el comando falla (patrón ausente)
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }

# Spec sin %changelog (el historial puede mencionar cosas eliminadas).
BODY=$(mktemp)
trap 'rm -f "$BODY"' EXIT
sed '/^%changelog/,$d' "$SPEC" > "$BODY"
# Solo la sección %files.
FILES=$(sed -n '/^%files/,/^%changelog/p' "$SPEC")

# --- spec: actualización desde el paquete con el nombre anterior (D5) ---
check "spec: Release 19" grep -Eq '^Release:[[:space:]]*19$' "$BODY"
check "spec: %changelog entry 5.0.0-19 (F1 SSO hook)" grep -Eq '^\* Sat Nov 21 2026 .* - 5\.0\.0-19$' "$SPEC"
check "spec: %changelog entry 5.0.0-18 (T6.11 licensing)" grep -Eq '^\* Sat Nov 21 2026 .* - 5\.0\.0-18$' "$SPEC"
check "spec: obsoletes the old package name up to this release" \
    grep -Eq '^Obsoletes:[[:space:]]*issabel-pbx[[:space:]]*<[[:space:]]*5\.0\.0-17$' "$BODY"
check "spec: provides the old package name" \
    grep -Eq '^Provides:[[:space:]]*issabel-pbx[[:space:]]*=[[:space:]]*%\{version\}-%\{release\}$' "$BODY"
check "spec: keeps Obsoletes elastix-pbx" grep -Eq '^Obsoletes:[[:space:]]*elastix-pbx$' "$BODY"
check "spec: %changelog entry for the rename" grep -Eq '^\* Sat Nov 21 2026 .* - 5\.0\.0-17$' "$SPEC"

# --- spec: dependencies ---
refute "spec: no file requires on /bin or /sbin paths" \
    grep -Eq '^(Requires|Requires\([a-z,]+\)):[[:space:]]*/(s?bin)/' "$BODY"
for pkg in festival picotts tlania-my_extension tlania-system; do
    refute "spec: $pkg is not a hard Requires" \
        grep -Eq "^Requires(\([a-z,]+\))?:[[:space:]]*$pkg([[:space:]]|$)" "$BODY"
done
# ni siquiera dependencias débiles: dnf trae sus builds de el8, cuya clave SHA1 EL10 rechaza
refute "spec: no dependency on the unported tlania-my_extension" grep -Eq '^(Requires|Recommends|Suggests)(\([a-z]+\))?:.*tlania-my_extension' "$BODY"
refute "spec: no dependency on the unported tlania-system" grep -Eq '^(Requires|Recommends|Suggests)(\([a-z]+\))?:.*tlania-system' "$BODY"
refute "spec: no hard Requires on perl modules" grep -Eq '^Requires:[[:space:]]*perl\(' "$BODY"
check "spec: perl deps of the AGIs are not auto-required" grep -q '__requires_exclude_from' "$BODY"
check "spec: requires util-linux (runuser, setsid)" grep -Eq '^Requires(\([a-z,]+\))?:[[:space:]]*util-linux' "$BODY"

# --- spec: SysV, servicio, chown, /tmp ---
refute "spec: no /etc/init.d" grep -q 'init\.d' "$BODY"
refute "spec: no chkconfig" grep -q 'chkconfig' "$BODY"
refute "spec: no 'service' command" grep -Eq '(^|[;&|`[:space:]])service[[:space:]]+[a-z]' "$BODY"
refute "spec: no chown -R" grep -Eq 'chown[[:space:]]+(-[a-zA-Z]*R|.*[[:space:]]-R)' "$BODY"
refute "spec: no chown user.group syntax" grep -Eq 'chown[[:space:]].*asterisk\.asterisk' "$BODY"
refute "spec: no /tmp/ paths" grep -q '/tmp/' "$BODY"
refute "spec: no sqlite3 CLI in scriptlets" grep -Eq '^[^#]*sqlite3[[:space:]]+\$' "$BODY"
check "spec: installer.php runs as asterisk without a shell" \
    grep -Eq 'setsid -w runuser -u asterisk -- /usr/bin/php [^ ]*/setup/installer\.php' "$BODY"
check "spec: uses systemctl" grep -q 'systemctl' "$BODY"

# --- spec: archivos muertos ---
refute "spec: no asterisk.reload" grep -q 'asterisk\.reload' "$BODY"
refute "spec: no migrationFilesMonitor" grep -q 'migrationFilesMonitor' "$BODY"
refute "spec: no sip_notify_custom" grep -q 'sip_notify_custom' "$BODY"
refute "spec: nothing installed under /bin" grep -Eq 'BUILD_ROOT/bin|buildroot}/bin' "$BODY"

# --- spec: %files ---
refute "%files: does not claim /var/www/html/*" grep -Eq '^(%\{_localstatedir\}|/var)/www/html/\*' <<<"$FILES"
refute "%files: does not claim /var/www/html/admin as a directory" \
    grep -Eq '^(%dir[[:space:]]+)?(%attr\([^)]*\)[[:space:]]+)?/var/www/html/admin/?$' <<<"$FILES"
refute "%files: nothing under /var/www/html/admin (rpm would create it root-owned)" grep -q '/var/www/html/admin' <<<"$FILES"
check "installer.php: installs the SSO file as asterisk" grep -q "installSSO(\$SetupDir, \$AdminDir)" "$REPO/setup/installer.php"
check "installer.php: the SSO file goes to /var/www/html/admin" grep -q "^\$AdminDir     = '/var/www/html/admin';" "$REPO/setup/installer.php"
refute "spec: the SSO source is not removed before setup/ goes to module_installer" grep -Eq '^rm -rf setup/var([[:space:]]|/www|$)' "$REPO/tlania-pbx.spec"
check "%files: lists festival.service" grep -q 'festival.service' <<<"$FILES"
refute "%files: no /var/lib/asterisk/* glob" grep -Eq '^/var/lib/asterisk/\*' <<<"$FILES"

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

# --- unidad systemd / cron ---
check "festival.service exists" test -f "$UNIT"
check "festival.service runs as asterisk" grep -q '^User=asterisk' "$UNIT"
check "cron cleanup runs as asterisk" grep -q 'runuser -u asterisk --' "$CRON"

# --- dead files ---
for f in setup/migrationFilesMonitor.php setup/migrationFilesMonitor2.php setup/bin/asterisk.reload \
         setup/etc/init.d/festival; do
    refute "removed: $f" test -e "$REPO/$f"
done
refute "removed: setup/etc/asterisk/sip_notify_custom_*.conf" compgen -G "$REPO/setup/etc/asterisk/sip_notify_custom*"

# --- capa de pruebas docker (tlania-distro/docker del workspace, junto al repositorio) ---
if [[ -d $DOCKER_DIR ]]; then
    check "docker: pbxmodule Dockerfile builds FROM the tlaniapbx image" \
        grep -Eq '^ARG BASE_IMAGE=[a-z0-9._-]+/tlaniapbx:alma10$' "$DOCKER_DIR/pbxmodule/Dockerfile"
    check "docker: Makefile has a pbxmodule target" grep -Eq '^pbxmodule:' "$DOCKER_DIR/Makefile"
else
    echo "SKIP: docker test layer ($DOCKER_DIR not present)"
fi

# --- herramientas RPM opcionales ---
if command -v rpmspec >/dev/null 2>&1; then
    check "rpmspec -P parses the spec" rpmspec -P "$SPEC"
else
    echo "SKIP: rpmspec not installed on this host"
fi

echo "----"
if [[ $fails -gt 0 ]]; then
    echo "$fails check(s) failed"
    exit 1
fi
echo "all checks passed"
