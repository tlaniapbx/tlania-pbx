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
# La gráfica de llamadas de PBX › Grabaciones (PBX-003) sigue el tema claro u oscuro de Tlania:
# - la plantilla no fija un fondo blanco para #myChart (rompía el tema oscuro);
# - el JS del módulo lee de document.documentElement las propiedades del tema
#   (--tl-text, --tl-border, --tl-surface) y con ellas pinta el fondo del lienzo,
#   el texto de ejes y leyenda, y la cuadrícula de Chart.js 4.
# Uso: bash tests/chart_theme_test.sh   (REPO=<otro checkout> para revisar otro árbol)
set -u
REPO=${REPO:-$(cd "$(dirname "$0")/.." && pwd)}
TPL="$REPO/modules/monitoring/themes/default/datatables.tpl"
JS="$REPO/modules/monitoring/themes/default/js/javascript.js"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

# Regla CSS de #myChart en una sola línea para buscar dentro de su bloque.
mychart_css=$(tr '\n' ' ' < "$TPL" | grep -o '#myChart *{[^}]*}' || true)
js=$(cat "$JS")

check "plantilla: #myChart sin background-color blanco" \
  '! printf "%s" "$mychart_css" | grep -Eiq "background(-color)? *: *(white|#fff(fff)?)\b"'
check "js: lee las propiedades del tema de document.documentElement" \
  'printf "%s" "$js" | grep -q "getComputedStyle(document.documentElement)"'
for prop in --tl-text --tl-border --tl-surface; do
  check "js: usa la propiedad $prop" 'printf "%s" "$js" | grep -q -- "'"'$prop'"'"'
done
check "js: color de las etiquetas de los ejes (ticks.color)" \
  'printf "%s" "$js" | grep -Eq "ticks: *\{[^}]*color: *theme\.text"'
check "js: color de la cuadrícula (grid.color)" \
  'printf "%s" "$js" | grep -Eq "grid: *\{ *color: *theme\.grid"'
check "js: color del texto de la leyenda (legend.labels.color)" \
  'printf "%s" "$js" | grep -Eq "labels: *\{ *color: *theme\.text"'
check "js: el lienzo se rellena con el fondo del tema antes de dibujar" \
  'printf "%s" "$js" | grep -Eq "fillStyle *= *theme\.surface"'

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
