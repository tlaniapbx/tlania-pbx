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
# PBX › Grabaciones (menu=monitoring), notas de T5 («Grabaciones: eliminar»): la confirmación de
# «Eliminar» no decía cuántas grabaciones se iban a borrar. El botón ya actúa solo sobre las filas
# seleccionadas (clic en la fila; botones «seleccionar página» y «quitar selección») y sin selección
# ya se niega con «No hay filas seleccionadas». Ahora la confirmación dice el número:
# «¿Está usted seguro de querer borrar 1 grabación?» / «... borrar 3 grabaciones?».
# Uso: bash tests/monitoring_delete_confirm_test.sh   (REPO=<otro checkout> para revisar otro árbol)
set -u
REPO=${REPO:-$(cd "$(dirname "$0")/.." && pwd)}
MOD="$REPO/modules/monitoring"
JS="$MOD/themes/default/js/javascript.js"
PHP="$MOD/index.php"
TPL="$MOD/themes/default/datatables.tpl"
ES="$MOD/lang/es.lang"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

js=$(tr '\n' ' ' < "$JS")
php=$(tr '\n' ' ' < "$PHP")
tpl=$(tr '\n' ' ' < "$TPL")
has() { printf '%s' "$1" | grep -Eq -- "$2"; }
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

check "js: sin selección se niega con uiLabels.noSelection antes de confirmar" \
  "has \"\$js\" 'if \(data\.length < 1\) \{ *alert\(uiLabels\.noSelection\); *return true; *\} *if \(!confirm\(recordingDeleteConfirm\(data\.length\)\)\)'"
check "js: la confirmación ya no usa el texto fijo DELMSG" "! has \"\$js\" 'confirm\(DELMSG\)'"
check "plantilla: define deleteLabels desde {\$DELETE_LABELS}" "has \"\$tpl\" 'var deleteLabels *= *\{\\\$DELETE_LABELS\};'"
check "php: asigna DELETE_LABELS con las claves en inglés de 1 y %d grabaciones" \
  "has \"\$php\" 'assign\(\"DELETE_LABELS\", *json_encode\(array\(.one. *=> *_tr\(.Are you sure you wish to delete 1 recording\?.\), *.many. *=> *_tr\(.Are you sure you wish to delete %d recordings\?.\)\)'"

if command -v php >/dev/null 2>&1; then
  labels=$(php -r 'include $argv[1];
    echo json_encode(array("one" => $arrLangModule["Are you sure you wish to delete 1 recording?"] ?? "?", "many" => $arrLangModule["Are you sure you wish to delete %d recordings?"] ?? "?"), JSON_UNESCAPED_UNICODE);' "$ES" 2>&1)
else
  echo "SKIP: php no está instalado; se usan las cadenas esperadas de es.lang"
  labels='{"one":"¿Está usted seguro de querer borrar 1 grabación?","many":"¿Está usted seguro de querer borrar %d grabaciones?"}'
fi

if command -v node >/dev/null 2>&1; then
  out=$(node - "$JS" "$labels" <<'NODE' 2>&1
const fs = require('fs');
const src = fs.readFileSync(process.argv[2], 'utf8');
const m = src.match(/\nfunction recordingDeleteConfirm\([\s\S]*?\n}\n/);
if (!m) { console.log('sin recordingDeleteConfirm()'); process.exit(0); }
const f = new Function('deleteLabels', m[0] + '; return recordingDeleteConfirm;')(JSON.parse(process.argv[3]));
console.log([f(1), f(3), f(100)].join('|'));
NODE
)
  want='¿Está usted seguro de querer borrar 1 grabación?|¿Está usted seguro de querer borrar 3 grabaciones?|¿Está usted seguro de querer borrar 100 grabaciones?'
  check "node: texto de confirmación con el número ($out)" "[ \"\$out\" = '$want' ]"
else
  echo "SKIP: node no está instalado; se omite la comprobación de recordingDeleteConfirm()"
fi

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
