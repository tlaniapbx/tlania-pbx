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
# anotación que coincide gana). Comprobación previa: .gitignore sigue bajo LicenseRef-Tlania-Unresolved.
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
if resolved(".gitignore") == "LicenseRef-Tlania-Unresolved":
    print("PASS: .gitignore keeps the LicenseRef-Tlania-Unresolved placeholder")
else:
    fails += 1; print("FAIL: .gitignore lost the placeholder")
sys.exit(1 if fails else 0)
PY
