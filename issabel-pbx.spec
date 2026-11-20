%define modname pbx
Summary: Issabel PBX Module
Name:    issabel-pbx
Version: 5.0.0
Release: 15
License: GPL
Group:   Applications/System
Source0: issabel-%{modname}-%{version}.tar.gz
BuildArch: noarch

%{!?_unitdir: %global _unitdir /usr/lib/systemd/system}

# The AGIs use optional Perl modules (Asterisk::AGI, Mail::IMAPClient,
# MIME::Parser, Date::Manip, Data::UUID) that EL10 does not ship: do not turn
# them into hard requirements. They are listed below as weak dependencies.
%global __requires_exclude_from ^/var/lib/asterisk/agi-bin/.*$

# %%post: issabel-menumerge, issabel-dbprocess; installer.php as asterisk
Requires(post): issabel-framework >= 5.0.0-11
Requires(post): coreutils
Requires(post): sed
Requires(post): util-linux
Requires(post): php-cli
Requires(post): php-pdo
Requires(post): systemd
Requires(preun): systemd
Requires(postun): systemd
Requires: issabel-framework >= 5.0.0-11
Requires: issabelPBX >= 2.12.0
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

# Not ported to EL10 yet.
# issabel-my_extension and issabel-system are not ported to EL10 yet: as weak
# dependencies dnf pulled their el8 builds, whose SHA1-signed key EL10 rejects

# Text to speech: no festival/picotts package for EL10 nor EPEL 10. The
# Festival page and the TTS AGIs degrade gracefully without them.
Suggests: festival >= 1.95
Suggests: picotts

# Perl AGIs (wakeup, weather, imap, festival scripts)
Recommends: perl-interpreter
Recommends: perl(Net::FTP)
Recommends: perl(Digest::MD5)
Suggests: perl(Asterisk::AGI)
Suggests: perl(Date::Manip)
Suggests: perl(Data::UUID)
Suggests: perl(Mail::IMAPClient)
Suggests: perl(MIME::Parser)

Obsoletes: elastix-pbx

%description
Issabel PBX Module

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Files provided by all Issabel modules
mkdir -p %{buildroot}/var/www/html/
mv modules/ %{buildroot}/var/www/html/

# Asterisk AGIs and music on hold
install -d %{buildroot}/var/lib/asterisk/agi-bin %{buildroot}/var/lib/asterisk/moh
install -m 0755 setup/asterisk/agi-bin/* %{buildroot}/var/lib/asterisk/agi-bin/
install -m 0644 setup/asterisk/moh/*     %{buildroot}/var/lib/asterisk/moh/
rm -rf setup/asterisk

# cron, httpd and the festival systemd unit (disabled by default; the
# Festival page enables it through the privileged helper)
install -D -m 0755 setup/etc/cron.daily/asterisk_cleanup %{buildroot}/etc/cron.daily/asterisk_cleanup
mkdir -p %{buildroot}/etc
mv setup/etc/httpd %{buildroot}/etc/
install -D -m 0644 setup/etc/systemd/system/festival.service %{buildroot}%{_unitdir}/festival.service
install -d -m 0755 %{buildroot}/var/log/festival
rm -rf setup/etc/cron.daily setup/etc/systemd

# Single sign-on from the Issabel login into issabelPBX (/admin belongs to issabelPBX)
# the SSO file for /var/www/html/admin is not in the payload: rpm would create
# /admin root:root before issabelPBX's install_amp (running as asterisk)
# fills it; installer.php copies it from module_installer as asterisk, so
# setup/var/www/html/admin stays in setup/ (moved to module_installer below)

# Privileged helpers (run as root through issabel-helper)
install -d %{buildroot}/usr/share/issabel/privileged/
install -m 0755 setup/usr/share/issabel/privileged/* %{buildroot}/usr/share/issabel/privileged/
rm -rf setup/usr

# The following folder should contain all the data that is required by the installer,
# that cannot be handled by RPM.
install -d %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv setup/ menu.xml %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/

%pre
mkdir -p /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
touch /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
if [ $1 -eq 2 ]; then
    rpm -q --queryformat='%%{VERSION}-%%{RELEASE}' %{name} > /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
fi

%post
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
preversion=$(cat "$pathModule/preversion_%{modname}.info" 2>/dev/null)
rm -f "$pathModule/preversion_%{modname}.info"

# Add module to Issabel menus.
issabel-menumerge "$pathModule/menu.xml"

if [ $1 -eq 1 ]; then #install
    issabel-dbprocess "install" "$pathModule/setup/db"
elif [ $1 -eq 2 ]; then #update
    issabel-dbprocess "update" "$pathModule/setup/db" "$preversion"
fi

# trunk.db schema, Operator permission on the Operator Panel and the
# extensions_override include. Every file it touches belongs to asterisk, so
# it runs as asterisk, without a shell, in its own session.
if ! setsid -w runuser -u asterisk -- /usr/bin/php "$pathModule/setup/installer.php" ; then
    echo "WARNING: $pathModule/setup/installer.php reported errors" >&2
fi

# Load the new extensions_override_issabel.conf.
if systemctl is-active --quiet asterisk.service ; then
    setsid -w runuser -u asterisk -- /usr/sbin/asterisk -rx 'dialplan reload' >/dev/null 2>&1 || :
fi

# Fix up the vsftpd configuration left behind by old Elastix packages.
if [ -e /etc/vsftpd.user_list ] && [ -f /etc/vsftpd/vsftpd.conf ] ; then
    echo "   NOTICE: fixing up vsftpd configuration..."
    sed --in-place "s,^userlist_deny=NO,#userlist_deny=NO," /etc/vsftpd/vsftpd.conf
fi

# Remove old endpoints_batch menu item
issabel-menuremove endpoints_batch

systemctl daemon-reload >/dev/null 2>&1 || :

%preun
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm; delete
  systemctl --no-reload disable --now festival.service >/dev/null 2>&1 || :

  pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
  echo "Delete System menus"
  issabel-menuremove "pbxconfig"

  echo "Dump and delete %{name} databases"
  issabel-dbprocess "delete" "$pathModule/setup/db"
fi

%postun
systemctl daemon-reload >/dev/null 2>&1 || :

%files
%defattr(-, root, root, -)
/var/www/html/modules/*
/var/lib/asterisk/agi-bin/*
%attr(0644, asterisk, asterisk) /var/lib/asterisk/moh/*
%dir %attr(0755, asterisk, asterisk) /var/log/festival
/usr/share/issabel/module_installer/*
%attr(0755, root, root) /usr/share/issabel/privileged/*
%{_unitdir}/festival.service
%config(noreplace) %attr(0644, root, root) /etc/httpd/conf.d/*
%attr(0755, root, root) /etc/cron.daily/asterisk_cleanup

%changelog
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
