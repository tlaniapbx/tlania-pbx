%define modname pbx
Summary: Tlania PBX Module
Name:    tlania-pbx
Version: 5.0.0
Release: 19
License: GPL-2.0-only AND GPL-3.0-or-later
Group:   Applications/System
Source0: tlania-%{modname}-%{version}.tar.gz
BuildArch: noarch

%{!?_unitdir: %global _unitdir /usr/lib/systemd/system}

# Los AGI usan módulos Perl opcionales (Asterisk::AGI, Mail::IMAPClient,
# MIME::Parser, Date::Manip, Data::UUID) que EL10 no distribuye: no convertirlos
# en requisitos obligatorios. Se listan abajo como dependencias débiles.
%global __requires_exclude_from ^/var/lib/asterisk/agi-bin/.*$

# %%post: tlania-menumerge, tlania-dbprocess; installer.php como asterisk
Requires(post): tlania-framework >= 5.0.0-11
Requires(post): coreutils
Requires(post): sed
Requires(post): util-linux
Requires(post): php-cli
Requires(post): php-pdo
Requires(post): systemd
Requires(preun): systemd
Requires(postun): systemd
Requires: tlania-framework >= 5.0.0-11
Requires: tlaniaPBX >= 2.12.0
Requires: vsftpd
Requires: php-cli
Requires: php-pdo

# commands: mv chown
Requires: coreutils
# commands: sed
Requires: sed
# commands: grep
Requires: grep
# commands: killall
Requires: psmisc
# commands: sqlite3
Requires: sqlite
# commands: pidof
Requires: procps-ng
# commands: runuser, setsid
Requires: util-linux

# Aún no portado a EL10.
# tlania-my_extension y tlania-system aún no están portados a EL10: como dependencias
# débiles dnf traía sus builds el8, cuya clave firmada con SHA1 EL10 rechaza

# Text to speech: no hay paquete festival/picotts para EL10 ni EPEL 10. La
# página de Festival y los AGI de TTS se degradan sin problema sin ellos.
Suggests: festival >= 1.95
Suggests: picotts

# AGI en Perl (wakeup, weather, imap, scripts de festival)
Recommends: perl-interpreter
Recommends: perl(Net::FTP)
Recommends: perl(Digest::MD5)
Suggests: perl(Asterisk::AGI)
Suggests: perl(Date::Manip)
Suggests: perl(Data::UUID)
Suggests: perl(Mail::IMAPClient)
Suggests: perl(MIME::Parser)

Obsoletes: elastix-pbx
# D5: actualización desde el paquete con el nombre anterior
Obsoletes: issabel-pbx < 5.0.0-17
Provides: issabel-pbx = %{version}-%{release}

%description
Tlania PBX Module

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Archivos provistos por todos los módulos de Tlania
mkdir -p %{buildroot}/var/www/html/
mv modules/ %{buildroot}/var/www/html/

# AGI de Asterisk y música en espera
install -d %{buildroot}/var/lib/asterisk/agi-bin %{buildroot}/var/lib/asterisk/moh
install -m 0755 setup/asterisk/agi-bin/* %{buildroot}/var/lib/asterisk/agi-bin/
install -m 0644 setup/asterisk/moh/*     %{buildroot}/var/lib/asterisk/moh/
rm -rf setup/asterisk

# cron, httpd y la unidad systemd de festival (deshabilitada por defecto; la
# página de Festival la habilita mediante el helper privilegiado)
install -D -m 0755 setup/etc/cron.daily/asterisk_cleanup %{buildroot}/etc/cron.daily/asterisk_cleanup
mkdir -p %{buildroot}/etc
mv setup/etc/httpd %{buildroot}/etc/
install -D -m 0644 setup/etc/systemd/system/festival.service %{buildroot}%{_unitdir}/festival.service
install -d -m 0755 %{buildroot}/var/log/festival
rm -rf setup/etc/cron.daily setup/etc/systemd

# Single sign-on desde el login de Tlania hacia tlaniaPBX (/admin pertenece a tlaniaPBX)
# el archivo SSO de /var/www/html/admin no va en el payload: rpm crearía
# /admin root:root antes de install_amp de tlaniaPBX (que corre como asterisk)
# lo llene; installer.php lo copia desde module_installer como asterisk, por lo que
# setup/var/www/html/admin se queda en setup/ (movido a module_installer más abajo)

# Helpers privilegiados (se ejecutan como root mediante tlania-helper)
install -d %{buildroot}/usr/share/tlania/privileged/
install -m 0755 setup/usr/share/tlania/privileged/* %{buildroot}/usr/share/tlania/privileged/
# Hook que tlaniaPBX ejecuta como root tras cada install_amp correcto: instala el archivo SSO
# (installer.php --sso-only), que el %%post omite si /var/www/html/admin aún no existe (F1)
install -d -m 0755 %{buildroot}/usr/share/tlania/post-install-amp.d
sed 's|@PBX_INSTALLER@|/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/setup/installer.php|' \
    setup/usr/share/tlania/post-install-amp.d/50-pbx-sso > 50-pbx-sso.built
install -m 0755 50-pbx-sso.built %{buildroot}/usr/share/tlania/post-install-amp.d/50-pbx-sso
rm -rf setup/usr

# La siguiente carpeta debe contener todos los datos que requiere el instalador,
# que no pueden ser manejados por RPM.
install -d %{buildroot}/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/
mv setup/ menu.xml %{buildroot}/usr/share/tlania/module_installer/%{name}-%{version}-%{release}/

%pre
mkdir -p /usr/share/tlania/module_installer/%{name}-%{version}-%{release}/
touch /usr/share/tlania/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
if [ $1 -eq 2 ]; then
    rpm -q --queryformat='%%{VERSION}-%%{RELEASE}' %{name} > /usr/share/tlania/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
fi

%post
pathModule="/usr/share/tlania/module_installer/%{name}-%{version}-%{release}"
preversion=$(cat "$pathModule/preversion_%{modname}.info" 2>/dev/null)
rm -f "$pathModule/preversion_%{modname}.info"

# Agregar el módulo a los menús de Tlania.
tlania-menumerge "$pathModule/menu.xml"

if [ $1 -eq 1 ]; then #install
    tlania-dbprocess "install" "$pathModule/setup/db"
elif [ $1 -eq 2 ]; then #update
    tlania-dbprocess "update" "$pathModule/setup/db" "$preversion"
fi

# esquema de trunk.db, permiso de Operator en el Operator Panel y el
# include de extensions_override. Todo archivo que toca pertenece a asterisk, por lo
# que se ejecuta como asterisk, sin shell, en su propia sesión.
if ! setsid -w runuser -u asterisk -- /usr/bin/php "$pathModule/setup/installer.php" ; then
    echo "WARNING: $pathModule/setup/installer.php reported errors" >&2
fi

# Cargar el nuevo extensions_override_tlania.conf.
if systemctl is-active --quiet asterisk.service ; then
    setsid -w runuser -u asterisk -- /usr/sbin/asterisk -rx 'dialplan reload' >/dev/null 2>&1 || :
fi

# Corregir la configuración de vsftpd dejada por paquetes antiguos de Elastix.
if [ -e /etc/vsftpd.user_list ] && [ -f /etc/vsftpd/vsftpd.conf ] ; then
    echo "   NOTICE: fixing up vsftpd configuration..."
    sed --in-place "s,^userlist_deny=NO,#userlist_deny=NO," /etc/vsftpd/vsftpd.conf
fi

# Eliminar el antiguo elemento de menú endpoints_batch
tlania-menuremove endpoints_batch

systemctl daemon-reload >/dev/null 2>&1 || :

%preun
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm; delete
  systemctl --no-reload disable --now festival.service >/dev/null 2>&1 || :

  pathModule="/usr/share/tlania/module_installer/%{name}-%{version}-%{release}"
  echo "Delete System menus"
  tlania-menuremove "pbxconfig"

  echo "Dump and delete %{name} databases"
  tlania-dbprocess "delete" "$pathModule/setup/db"
fi

%postun
systemctl daemon-reload >/dev/null 2>&1 || :

%files
%defattr(-, root, root, -)
/var/www/html/modules/*
/var/lib/asterisk/agi-bin/*
%attr(0644, asterisk, asterisk) /var/lib/asterisk/moh/*
%dir %attr(0755, asterisk, asterisk) /var/log/festival
/usr/share/tlania/module_installer/*
%attr(0755, root, root) /usr/share/tlania/privileged/*
%dir %attr(0755, root, root) /usr/share/tlania/post-install-amp.d
%attr(0755, root, root) /usr/share/tlania/post-install-amp.d/50-pbx-sso
%{_unitdir}/festival.service
%config(noreplace) %attr(0644, root, root) /etc/httpd/conf.d/*
%attr(0755, root, root) /etc/cron.daily/asterisk_cleanup

%changelog
* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-19
- Fresh installs get the web single sign-on file admin/tlania_tlaniapbx_auth.php: new hook
  /usr/share/tlania/post-install-amp.d/50-pbx-sso, run by tlaniaPBX after every successful
  install_amp, installs it as asterisk (installer.php --sso-only). The %%post skips the file
  while /var/www/html/admin does not exist yet; part of Tlania 0.1.0 alpha.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-18
- monitoring: upstream license texts of AmplitudeJS (MIT) and the pdfmake Roboto fonts
  (Apache-2.0) ship next to the vendored copies; THIRD_PARTY.md has no license left
  "not stated" (T6.11).

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-17
- Renamed from issabel-pbx; part of Tlania 0.1.0 alpha.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-16
- License tag in SPDX form (GPL-2.0-only AND GPL-3.0-or-later), matching the license texts and source headers.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-15
- Recordings: a name ending in a newline is refused (anchored /D).
- wakeup.agi: debug log off by default (it grew on every call).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-14
- Extensions batch: re-importing an existing PJSIP device keeps the stored
  value of every setting the CSV does not carry (they fell back to the
  defaults, losing what was set in the GUI).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-13
- issabelPBX direct access disabled: without an Issabel session,
  /admin/config.php redirects to the Issabel login (the standalone
  issabelPBX login still worked).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-12
- qr_batch: close the IP <select> (it opened a nested select).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-11
- extensions_batch: the iax UPDATE compares the id as text (MariaDB strict
  mode refused a numeric id once the table held IAX trunk rows).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-10
- extensions_batch: the CSV download quotes cells with quotes or commas
  (RFC 4180), so it uploads back unchanged.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-9
- jQuery 3: monitoring DataTables Responsive modal close binds with .on("click")
  (no jquery-migrate warning).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-8
- jQuery 3: festival switch replaces jquery.ibutton; monitoring charts use
  the framework Chart.js 4.6.1 and English DataTables strings; qr_batch
  bootstrap-select 1.13.18; module JS ported to jQuery 3.
- Requires issabel-framework >= 5.0.0-11 (jQuery 3.7.1, jQuery UI 1.14.2).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-7
- monitoring: the grid escapes uniqueid, source and destination (stored XSS
  through caller ID).
- extensions_batch: IAX2 rows start at flag 2 (issabelPBX skips flags = 1,
  so the first keyword was lost) and re-imports repair old rows; Delete All
  removes the deleted mailboxes from voicemail.conf.

* Sun Nov 15 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-6
- EL10 packaging: package requires instead of /bin and /sbin paths; festival
  and picotts as Suggests, issabel-my_extension and issabel-system as
  Recommends; Perl AGI modules as weak dependencies.
- festival is a systemd unit (festival.service, disabled by default) instead
  of a SysV script; the privileged helper uses systemctl with argv only.
- Remove /bin/asterisk.reload, migrationFilesMonitor*.php and the chan_sip
  sip_notify_custom_issabel.conf.
- installer.php runs as the asterisk user from %%post, uses PDO instead of
  the sqlite3 CLI, runs no shell commands and no longer migrates legacy
  chan_sip trunks (it reports them for manual PJSIP setup).
- %%post: no temporary files, no recursive chown of /var/www/html or
  /etc/asterisk; %%files lists only the files of this package.
