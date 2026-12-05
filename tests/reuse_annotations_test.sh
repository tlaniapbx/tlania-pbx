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
# UL-058: la biblioteca incluida PHP QR Code 1.1.4 (modules/qr_batch/libs/phpqrcode) declara en su README
# «This library is free software ... GNU Lesser General Public License ... either version 3 of the License, or
# any later version» (Copyright (C) 2010 Dominik Dzienia). Sus archivos sin etiqueta SPDX propia (la caché
# cache/ que el origen distribuye en lib/full/cache, CHANGELOG, INSTALL, VERSION, qrconfig.php, tools/) deben
# resolverse a LGPL-3.0-or-later con la semántica de REUSE.toml (`*` no cruza `/`, `**` sí; la última
# anotación que coincide gana).
cd "$(dirname "$0")/.." || exit 1
command -v python3 >/dev/null || { echo "SKIP: python3 not found"; exit 0; }

python3 -I - <<'PY'
import os, re, subprocess, sys
try:
    import tomllib
except ImportError:
    print("SKIP: python3 without tomllib"); sys.exit(0)

TAG = "SPDX-" + "License-Identifier:"
LIB = "modules/qr_batch/libs/phpqrcode/"
files = subprocess.run(["git", "ls-files", "-z", "--", LIB], capture_output=True, check=True).stdout.decode().split("\0")
files = [f for f in files if f and os.path.isfile(f)]
anns = tomllib.load(open("REUSE.toml", "rb")).get("annotations", [])

def glob_re(g):
    out, i = "", 0
    while i < len(g):
        if g.startswith("**", i): out += ".*"; i += 2
        elif g[i] == "*": out += "[^/]*"; i += 1
        elif g[i] == "\\" and i + 1 < len(g): out += re.escape(g[i + 1]); i += 2
        else: out += re.escape(g[i]); i += 1
    return re.compile(out + r"\Z")

rules = []
for a in anns:
    paths = a["path"] if isinstance(a["path"], list) else [a["path"]]
    rules.append(([glob_re(p) for p in paths], a.get("SPDX-License-Identifier")))

def resolved(f):
    lic = None
    for rxs, l in rules:
        if any(rx.match(f) for rx in rxs): lic = l
    return lic

def tagged(f):
    with open(f, "rb") as fh:
        return TAG.encode() in fh.read(4000)

# REUSE no evalúa los textos de licencia (LICENSE, COPYING)
untagged = [f for f in files if not tagged(f) and os.path.basename(f) not in ("LICENSE", "COPYING")]
bad = [f for f in untagged if resolved(f) != "LGPL-3.0-or-later"]
fails = 0
if untagged and not bad:
    print(f"PASS: {len(untagged)} untagged PHP QR Code files resolve to LGPL-3.0-or-later")
else:
    fails += 1
    print(f"FAIL: {len(bad)} of {len(untagged)} untagged PHP QR Code files do not resolve to LGPL-3.0-or-later")
    for f in bad[:10]: print(f"  {f}: {resolved(f)}")
sys.exit(1 if fails else 0)
PY
rc=$?

# UL-058: decisiones del propietario del 2026-12-04 (registro: tlania-distro docs/legal/LICENSE-POLICY.md,
# sección 6). Se resuelve la anotación que REUSE.toml aplica a cada archivo sin etiqueta SPDX propia con la
# semántica de REUSE (`*` no cruza `/`, `**` sí; la última anotación que coincide gana) y se comprueba:
#   1. solo los archivos de REMAINING siguen bajo el marcador LicenseRef-Tlania-Unresolved (cada uno con su motivo);
#   2. D-D: el arte de marca de docs/images es CC-BY-SA-4.0 con el titular de Tlania;
#   3. D-A/D-C (repositorios con la concesión del README del origen): toda anotación con el titular del origen
#      («... Foundation and contributors») es GPL-2.0-or-later;
#   4. D-B: los archivos del empaquetado Debian llevan la licencia del repositorio y el titular de Tlania (solo donde
#      D-B se aplicó a debian/);
#   5. cada identificador de REUSE.toml tiene su texto en LICENSES/.
python3 -I - <<'PY'
import os, re, subprocess, sys
try:
    import tomllib
except ImportError:
    print("SKIP: python3 without tomllib"); sys.exit(0)

REPO_LICENSE = "GPL-2.0-or-later"  # vacío: D-B no se aplicó a debian/ en este repositorio
UPSTREAM_GRANT = True  # el README del origen concede «GPLv2 or Later» (D-A/D-C)
MARKER = "LicenseRef-Tlania-Unresolved"
TAG = "SPDX-" + "License-Identifier:"
UPSTREAM = "Is" + "sabel Foundation and contributors"  # el nombre se arma para no escribirlo literalmente
TLANIA = "Evert Daniel Romero Garrido <tlaniapbx@gmail.com>"
# archivos que siguen sin licencia decidible y el motivo
REMAINING = {
    "modules/monitoring/lang/datatables.br.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.ca.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.cn.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.da.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.de.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.es.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.fa.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.fr.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.it.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.ja.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.ru.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.sr.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/lang/datatables.uk.json": "tercero: traducciones de DataTables (SpryMedia y colaboradores)",
    "modules/monitoring/themes/default/css/audioplayer.css": "tercero: CSS de ejemplo de AmplitudeJS (521dimensions)",
    "modules/monitoring/themes/default/js/7_time-elapsed-dhms.js": "tercero: complemento de ordenamiento de DataTables («Created by caochenghua»)",
    "setup/asterisk/agi-bin/festival-script.pl": "origen dudoso: script AGI comunitario de Festival sin aviso",
    "setup/asterisk/agi-bin/festival-weather-script.pl": "origen dudoso: script AGI comunitario de clima sin aviso",
    "setup/asterisk/agi-bin/imap.agi": "tercero: aviso propio «(c) Copyright 2005, theKid Enterprises, LLC» sin licencia",
    "setup/asterisk/agi-bin/wakeconfirm.agi": "tercero: «YAWA - Yet another wakeup agi», script comunitario sin aviso",
    "setup/asterisk/agi-bin/wakeup.php": "tercero: script de despertador comunitario («Version 2.0 2008-Jun-25») sin aviso",
    "setup/asterisk/agi-bin/weather.agi": "origen dudoso: script AGI comunitario de clima sin aviso",
    "setup/asterisk/moh/do_tlania_dream_of_electric_sheep.wav": "audio: música en espera sin crédito ni licencia (R-014); no se asigna sin evidencia del autor",
    "setup/asterisk/moh/la_terminal.wav": "audio: música en espera sin crédito ni licencia (R-014); no se asigna sin evidencia del autor",
    "setup/asterisk/moh/little_tlania.wav": "audio: música en espera sin crédito ni licencia (R-014); no se asigna sin evidencia del autor",
    "setup/etc/vsftpd.conf": "tercero: traducción del archivo de ejemplo de vsftpd (Chris Evans)",
}

files = subprocess.run(["git", "ls-files", "-z"], capture_output=True, check=True).stdout.decode().split("\0")
files = [f for f in files if f and os.path.isfile(f) and not os.path.islink(f)]
anns = tomllib.load(open("REUSE.toml", "rb")).get("annotations", [])

def glob_re(g):
    out, i = "", 0
    while i < len(g):
        if g.startswith("**", i): out += ".*"; i += 2
        elif g[i] == "*": out += "[^/]*"; i += 1
        elif g[i] == "\\" and i + 1 < len(g): out += re.escape(g[i + 1]); i += 2
        else: out += re.escape(g[i]); i += 1
    return re.compile(out + r"\Z")

rules = []
for a in anns:
    paths = a["path"] if isinstance(a["path"], list) else [a["path"]]
    cr = a.get("SPDX-FileCopyrightText", [])
    rules.append(([glob_re(p) for p in paths], a.get("SPDX-License-Identifier"), cr if isinstance(cr, list) else [cr]))

def resolved(f):
    lic, cr = None, []
    for rxs, l, c in rules:
        if any(rx.match(f) for rx in rxs): lic, cr = l, c
    return lic, cr

def own_tag(f):
    if os.path.exists(f + ".license"): return True
    with open(f, "rb") as fh:
        return TAG.encode() in fh.read(8000)

IGNORED = re.compile(r"(^|/)(LICEN[CS]E|COPYING)([-.][^/]*)?$|^LICENSES/|\.license$|^REUSE\.toml$")
fails = 0
def check(name, ok, detail=()):
    global fails
    print(("PASS: " if ok else "FAIL: ") + name)
    for d in list(detail)[:15]: print("  " + d)
    if not ok: fails += 1

untagged = [f for f in files if not IGNORED.search(f) and os.path.getsize(f) and not own_tag(f)]
marker = sorted(f for f in untagged if resolved(f)[0] == MARKER)
extra = [f for f in marker if f not in REMAINING]
gone = [f for f in REMAINING if f not in marker]
check(f"only the {len(REMAINING)} listed files keep the {MARKER} placeholder ({len(marker)} found)",
      not extra and not gone, [f"unexpected: {f}" for f in extra] + [f"no longer a placeholder: {f}" for f in gone])

art = [f for f in untagged if re.fullmatch(r"docs/images/[^/]+\.webp", f)]
bad = [f for f in art if resolved(f)[0] != "CC-BY-SA-4.0" or not any(TLANIA in c for c in resolved(f)[1])]
check(f"D-D: {len(art)} brand art files in docs/images resolve to CC-BY-SA-4.0 held by Tlania", not bad,
      [f"{f}: {resolved(f)}" for f in bad])

if UPSTREAM_GRANT:
    bad = [str(l) for rxs, l, c in rules if any(UPSTREAM in x for x in c) and l != "GPL-2.0-or-later"]
    check("D-A/D-C: every annotation held by the upstream foundation is GPL-2.0-or-later", not bad, bad)

if REPO_LICENSE:
    deb = [f for f in untagged if f.startswith("debian/") and f not in REMAINING]
    bad = [f for f in deb if resolved(f)[0] != REPO_LICENSE or not any(TLANIA in c for c in resolved(f)[1])]
    check(f"D-B: {len(deb)} Debian packaging files resolve to {REPO_LICENSE} held by Tlania", deb and not bad,
          [f"{f}: {resolved(f)}" for f in bad])

ids = set()
for rxs, l, c in rules:
    if l: ids |= set(re.findall(r"[A-Za-z0-9.+-]+(?:-[A-Za-z0-9.+-]+)*", l)) - {"AND", "OR", "WITH"}
texts = {f[:-len(".txt")] for f in os.listdir("LICENSES") if f.endswith(".txt")} if os.path.isdir("LICENSES") else set()
check("every identifier in REUSE.toml has its text in LICENSES/", not (ids - texts), sorted(ids - texts))

if fails:
    print(f"FAIL: {fails} check(s)"); sys.exit(1)
print("PASS: REUSE.toml applies the UL-058 owner decisions")
PY
exit $(( rc || $? ))
