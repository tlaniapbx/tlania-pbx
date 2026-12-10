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
# PBX › Grabaciones (menu=monitoring), falla A7C-04: al seleccionar filas, el pie de la tabla
# decía «1 row selected» (texto por omisión de la extensión Select de DataTables, que no está en
# lang/datatables.<idioma>.json). Ahora los textos de selección salen de lang/<idioma>.lang con
# _tr(), como los demás textos de la barra (uiLabels): «1 fila seleccionada», «3 filas
# seleccionadas» y nada con 0 filas.
# Uso: bash tests/monitoring_select_info_es_test.sh   (REPO=<otro checkout> para revisar otro árbol)
set -u
REPO=${REPO:-$(cd "$(dirname "$0")/.." && pwd)}
MOD="$REPO/modules/monitoring"
JS="$MOD/themes/default/js/javascript.js"
PHP="$MOD/index.php"
TPL="$MOD/themes/default/datatables.tpl"
ES="$MOD/lang/es.lang"
EN="$MOD/lang/en.lang"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

js=$(tr '\n' ' ' < "$JS")
php=$(tr '\n' ' ' < "$PHP")
tpl=$(tr '\n' ' ' < "$TPL")
has() { printf '%s' "$1" | grep -Eq -- "$2"; }
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

check "js: el objeto language de DataTables toma select.rows de selectLabels" \
  "has \"\$js\" '\"language\": *\{ *\"url\": *\"/modules/\"\+module\+\"/lang/datatables\.\"\+lang\+\"\.json\", *select: *\{ *rows: *selectLabels *\} *\}'"
check "js: se conserva el archivo lang/datatables.<idioma>.json para los demás textos" \
  "has \"\$js\" '\"url\": *\"/modules/\"\+module\+\"/lang/datatables\.\"\+lang\+\"\.json\"'"
check "plantilla: define selectLabels desde {\$SELECT_LABELS}" "has \"\$tpl\" 'var selectLabels *= *\{\\\$SELECT_LABELS\};'"
check "plantilla: se conserva uiLabels" "has \"\$tpl\" 'var uiLabels *= *\{\\\$UI_LABELS\};'"
check "php: asigna SELECT_LABELS con las claves _, 0 y 1 traducidas con _tr()" \
  "has \"\$php\" 'assign\(\"SELECT_LABELS\", *json_encode\(array\(._. *=> *_tr\(.%d rows selected.\), *.0. *=> *.., *.1. *=> *_tr\(.1 row selected.\)\)'"

if command -v php >/dev/null 2>&1; then
  labels_for() {
    php -r 'include $argv[1]; $t = $arrLangModule;
      echo json_encode(array("_" => $t["%d rows selected"] ?? "?", "0" => "", "1" => $t["1 row selected"] ?? "?"), JSON_UNESCAPED_UNICODE);' "$1"
  }
  es_labels=$(labels_for "$ES")
  en_labels=$(labels_for "$EN")
  check "es.lang: textos de selección en español ($es_labels)" \
    "[ \"\$es_labels\" = '{\"_\":\"%d filas seleccionadas\",\"0\":\"\",\"1\":\"1 fila seleccionada\"}' ]"
  check "en.lang: textos de selección en inglés ($en_labels)" \
    "[ \"\$en_labels\" = '{\"_\":\"%d rows selected\",\"0\":\"\",\"1\":\"1 row selected\"}' ]"
else
  echo "SKIP: php no está instalado; se usan las cadenas esperadas de es.lang"
  es_labels='{"_":"%d filas seleccionadas","0":"","1":"1 fila seleccionada"}'
fi

if command -v node >/dev/null 2>&1; then
  # Misma regla que api.i18n() de DataTables 1.10 (3_datatables.min.js): toma la clave del
  # número de filas y, si no existe, «_»; después cambia %d por el número.
  out=$(node - "$es_labels" <<'NODE' 2>&1
const rows = JSON.parse(process.argv[2]);
const i18n = (n) => (rows[n] !== undefined ? rows[n] : rows._).replace('%d', n);
console.log([i18n(0), i18n(1), i18n(3)].join('|'));
NODE
)
  check "node: pie con 0, 1 y 3 filas seleccionadas ($out)" "[ \"\$out\" = '|1 fila seleccionada|3 filas seleccionadas' ]"
else
  echo "SKIP: node no está instalado; se omite la comprobación del texto con el número de filas"
fi

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
