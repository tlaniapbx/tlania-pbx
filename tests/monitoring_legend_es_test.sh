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
#   entrega un arreglo vacío (no null) y la plantilla no trae una fila de relleno;
# - el botón «Delete» y su aviso «No row(s) selected» llegan traducidos (UI_LABELS);
# - «Filtro aplicado» muestra las fechas con el mes en español («04 dic 2026») y el nombre
#   del campo traducido («Origen = …») en lugar de «src»;
# - las filas de controles de DataTables (.row) no sobresalen del contenedor: con las columnas
#   «nopadding» el margen de -15px de Bootstrap recortaba la primera letra de «Mostrar».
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

# Bug 3: botón «Delete» y aviso sin selección
check "js: sin el texto fijo 'Delete' en el botón" "! has \"\$js\" \"\\+ *'Delete'\""
check "js: el botón usa uiLabels.del" "has \"\$js\" 'text: *.<i class=\"fa fa-eraser\"></i> .\+ *uiLabels\.del'"
check "js: el aviso sin selección usa uiLabels.noSelection" "has \"\$js\" 'alert\(uiLabels\.noSelection\)'"
check "plantilla: define uiLabels desde {\$UI_LABELS}" "has \"\$tpl\" 'var uiLabels *= *\{\\\$UI_LABELS\};'"
check "php: asigna UI_LABELS con _tr('Delete') y _tr('No row(s) selected')" \
  "has \"\$php\" 'assign\(\"UI_LABELS\", *json_encode\(array\(.del. *=> *_tr\(.Delete.\), *.noSelection. *=> *_tr\(.No row\(s\) selected.\)\)'"

# Bug 4 y 5: línea «Filtro aplicado»
check "php: la línea del filtro formatea las fechas con monitoringFilterDate()" \
  "has \"\$php\" 'monitoringFilterDate\(\\\$paramFilter\[.date_start.\]\)' && has \"\$php\" 'monitoringFilterDate\(\\\$paramFilter\[.date_end.\]\)'"
check "php: la línea del filtro muestra el nombre traducido del campo, no \$filter_field" \
  "has \"\$php\" 'htmlspecialchars\(\\\$nameFilterField, *ENT_QUOTES, *.UTF-8.\)\.\" = \"' && ! has \"\$php\" '\\\$filter_field\.\" = \"'"
if command -v php >/dev/null 2>&1; then
  out=$(php -r '
    $src = file_get_contents($argv[1]);
    if (!preg_match("/function monitoringFilterDate\\(.*?\\n}\\n/s", $src, $m)) { echo "sin monitoringFilterDate()"; exit; }
    include $argv[2]; $arrLang = $arrLangModule;
    function _tr($s) { global $arrLang; return isset($arrLang[$s]) ? $arrLang[$s] : $s; }
    eval($m[0]);
    $r = array();
    foreach (array("04 Dec 2026", "1 Jan 2026", "15 May 2026", " ", "<b>") as $d) $r[] = monitoringFilterDate($d);
    echo implode("|", $r);' "$PHP" "$ES" 2>&1)
  check "php: monitoringFilterDate() en español ($out)" "[ \"\$out\" = '04 dic 2026|01 ene 2026|15 may 2026||&lt;b&gt;' ]"
  out=$(php -r 'include $argv[1]; $k = array("Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec");
    $r = array(); foreach ($k as $m) $r[] = $arrLangModule[$m] ?? "?"; echo implode(",", $r), "|", $arrLangModule["No row(s) selected"] ?? "?";' "$ES" 2>&1)
  check "es.lang: meses abreviados y aviso sin selección ($out)" \
    "[ \"\$out\" = 'ene,feb,mar,abr,may,jun,jul,ago,sep,oct,nov,dic|No hay filas seleccionadas' ]"
fi

# Bug 6: las filas de controles no sobresalen del contenedor de DataTables
check "plantilla: #CDRreport_wrapper .row sin margen negativo" \
  "has \"\$tpl\" '#CDRreport_wrapper \.row *\{ *margin-left: *0;? *margin-right: *0;? *\}'"

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
