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
# PBX › Grabaciones (menu=monitoring) en español:
# - la leyenda de la gráfica no muestra «ALL» ni «Deleted» en inglés: index.php pasa a la
#   plantilla las etiquetas traducidas con _tr() y el JS las usa (también para contar las
#   grabaciones eliminadas, cuya celda «Tipo» ya llega traducida);
# - con la tabla vacía, el pie de DataTables dice «0 al 0 de un total de 0»: index.php
#   entrega un arreglo vacío (no null) y la plantilla no trae una fila de relleno.
# Uso: bash tests/monitoring_legend_es_test.sh   (REPO=<otro checkout> para revisar otro árbol)
set -u
REPO=${REPO:-$(cd "$(dirname "$0")/.." && pwd)}
MOD="$REPO/modules/monitoring"
PHP="$MOD/index.php"
TPL="$MOD/themes/default/datatables.tpl"
JS="$MOD/themes/default/js/javascript.js"
ES="$MOD/lang/es.lang"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

js=$(tr '\n' ' ' < "$JS")
php=$(tr '\n' ' ' < "$PHP")
tpl=$(tr '\n' ' ' < "$TPL")
has() { printf '%s' "$1" | grep -Eq -- "$2"; }

# Bug 1: etiquetas de la leyenda
check "js: sin la etiqueta fija \"ALL\"" "! has \"\$js\" '[\"'\"'\"']ALL[\"'\"'\"']'"
check "js: sin la etiqueta fija \"Deleted\"" "! has \"\$js\" '[\"'\"'\"']Deleted[\"'\"'\"']'"
check "js: la serie total usa chartLabels.all" "has \"\$js\" 'descrip\.push\(chartLabels\.all\)'"
check "js: la serie de eliminadas usa chartLabels.deleted" "has \"\$js\" 'label: *chartLabels\.deleted'"
check "js: cuenta las eliminadas con la etiqueta traducida" "has \"\$js\" 'data *== *chartLabels\.deleted'"
check "plantilla: define chartLabels desde {\$CHART_LABELS}" "has \"\$tpl\" 'var chartLabels *= *\{\\\$CHART_LABELS\};'"
check "php: asigna CHART_LABELS con _tr('All') y _tr('Deleted')" \
  "has \"\$php\" 'assign\(\"CHART_LABELS\", *json_encode\(array\(.all. *=> *_tr\(.All.\), *.deleted. *=> *_tr\(.Deleted.\)\)'"

# es.lang traduce las dos claves (se carga el catálogo real)
if command -v php >/dev/null 2>&1; then
  out=$(php -r 'include $argv[1]; echo ($arrLangModule["All"] ?? ""), "|", ($arrLangModule["Deleted"] ?? "");' "$ES" 2>&1)
  check "es.lang: All => Todos y Deleted => Eliminado ($out)" "[ \"\$out\" = 'Todos|Eliminado' ]"
else
  echo "SKIP: php no está instalado (no se carga es.lang)"
fi

# Bug 2: tabla vacía
check "php: \$arrData empieza como arreglo vacío, no null" "has \"\$php\" '\\\$arrData *= *array\(\);' && ! has \"\$php\" '\\\$arrData *= *null;'"
check "plantilla: <tbody> sin fila de relleno" "has \"\$tpl\" '<tbody> *</tbody>'"

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
