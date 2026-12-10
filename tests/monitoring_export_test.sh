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
# PBX › Grabaciones (menu=monitoring), falla T5-04: al exportar a CSV, hoja de cálculo o PDF
# la columna «Mensaje» traía el texto de la interfaz («...Escuchar DescargarNo se encuentra la
# grabación»). Los tres botones comparten exportOptions.format.body: esa celda exporta el nombre
# del archivo de la grabación (atributo title del aviso) o una cadena vacía, y las demás columnas
# pasan por el mismo Buttons.stripData() que DataTables usa por omisión.
# Uso: bash tests/monitoring_export_test.sh   (REPO=<otro checkout> para revisar otro árbol)
set -u
REPO=${REPO:-$(cd "$(dirname "$0")/.." && pwd)}
MOD="$REPO/modules/monitoring"
JS="$MOD/themes/default/js/javascript.js"
PHP="$MOD/index.php"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

js=$(tr '\n' ' ' < "$JS")
has() { printf '%s' "$1" | grep -Eq -- "$2"; }
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

for b in csvHtml5 excelHtml5 pdfHtml5; do
  check "js: $b usa recordingExportOptions" \
    "has \"\$js\" \"extend: *'$b', *exportOptions: *recordingExportOptions\""
done
check "js: recordingExportOptions exporta las columnas visibles con format.body" \
  "has \"\$js\" 'var recordingExportOptions *= *\{ *columns: *.:visible., *format: *\{ *body: *recordingExportBody *\} *\}'"
check "js: no reemplaza format.header (el encabezado sale como texto con stripData)" \
  "! has \"\$js\" 'format: *\{[^}]*header'"
if grep -Fq "<span class=\"recording-missing\" title=\"'.\$esc_recfile.'\"" "$PHP"; then
  pass "php: el aviso de grabación ausente lleva el nombre del archivo en title"
else
  fail "php: el aviso de grabación ausente lleva el nombre del archivo en title"
fi

if command -v node >/dev/null 2>&1; then
  out=$(node - "$JS" <<'NODE' 2>&1
const fs = require('fs');
const src = fs.readFileSync(process.argv[2], 'utf8');
const m = src.match(/var recordingExportStrip = [\s\S]*?\nfunction recordingExportBody\([\s\S]*?\n}\n/);
if (!m) { console.log('sin recordingExportBody()'); process.exit(0); }
// stripData de Buttons 1.7.0 con la configuración por omisión (sin textarea para entidades)
const ents = { '&amp;': '&', '&quot;': '"', '&lt;': '<', '&gt;': '>', '&nbsp;': ' ' };
const $ = { fn: { dataTable: { Buttons: { stripData: function (a, b) {
  if (typeof a !== 'string') return a;
  if (b.stripHtml) a = a.replace(/<[^>]*>/g, '');
  if (b.trim) a = a.replace(/^\s+|\s+$/g, '');
  if (b.stripNewlines) a = a.replace(/\n/g, ' ');
  if (b.decodeEntities) a = a.replace(/&[a-z]+;/g, e => ents[e] || e);
  return a;
} } } } };
const body = new Function('$', m[0] + '; return recordingExportBody;')($);
const cell = '<span class="recording-check" data-recording-id="1796882480.190">' +
  '<span class="recording-pending">...</span>' +
  '<span class="recording-actions" style="display:none"><a title="/var/spool/asterisk/monitor/2026/12/09/exten-7105-7101-a&amp;b.wav" href="#">Escuchar</a>&nbsp;' +
  '<a title="x" href="#">Descargar</a></span>' +
  '<span class="recording-missing" title="/var/spool/asterisk/monitor/2026/12/09/exten-7105-7101-a&amp;b.wav" style="display:none;color:red"><b>No se encuentra la grabación</b></span></span>';
const r = [
  body(cell, 0, 7),
  body('', 0, 7),
  body("<label title='12 seconds' style='color:green'>00:00:12</label>", 0, 5),
  body("<font color='gray'>desconocido</font>", 0, 3),
  body('1796882480.190', 0, 0),
  body(42, 0, 1),
];
console.log(JSON.stringify(r));
NODE
)
  want='["/var/spool/asterisk/monitor/2026/12/09/exten-7105-7101-a&b.wav","","00:00:12","desconocido","1796882480.190",42]'
  check "node: celdas exportadas ($out)" "[ \"\$out\" = '$want' ]"
else
  echo "SKIP: node no está instalado; se omite la comprobación de recordingExportBody()"
fi

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
