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
js=$(tr '\n' ' ' < "$JS")
# has PATTERN: el código (unido en una línea) contiene la expresión regular extendida
has() { printf '%s' "$js" | grep -Eq -- "$1"; }
# count PATTERN: cuántas veces aparece la expresión en el código unido
count() { printf '%s' "$js" | grep -Eo -- "$1" | wc -l; }

if printf '%s' "$mychart_css" | grep -Eiq 'background(-color)? *: *(white|#fff(fff)?)\b'; then
  fail "plantilla: #myChart sin background-color blanco"
else
  pass "plantilla: #myChart sin background-color blanco"
fi
has 'getComputedStyle\(document\.documentElement\)' && pass "js: lee las propiedades del tema" || fail "js: lee las propiedades del tema"
for prop in --tl-text --tl-border --tl-surface; do
  has "token\(['\"]$prop['\"]" && pass "js: usa la propiedad $prop" || fail "js: usa la propiedad $prop"
done
# los dos ejes, x e y, toman el color de las etiquetas y de la cuadrícula
[ "$(count 'ticks: *\{[^}]*color: *theme\.text')" -ge 2 ] && pass "js: etiquetas de los ejes x e y con el color del tema" || fail "js: etiquetas de los ejes x e y con el color del tema"
[ "$(count 'grid: *\{ *color: *theme\.grid')" -ge 2 ] && pass "js: cuadrícula de los ejes x e y con el color del tema" || fail "js: cuadrícula de los ejes x e y con el color del tema"
has 'labels: *\{ *color: *theme\.text' && pass "js: texto de la leyenda con el color del tema" || fail "js: texto de la leyenda con el color del tema"
# el fondo se lee en cada dibujo y el cambio claro/oscuro sin recargar vuelve a aplicar los colores
has 'fillStyle *= *chartThemeColors\(\)\.surface' && pass "js: el fondo del lienzo se lee del tema en cada dibujo" || fail "js: el fondo del lienzo se lee del tema en cada dibujo"
has "attributeFilter: *\[ *['\"]data-tlania-theme['\"]" && pass "js: observa el cambio de tema claro/oscuro" || fail "js: observa el cambio de tema claro/oscuro"

# Con Node instalado se ejecutan chartThemeColors y applyChartTheme del archivo real.
if command -v node >/dev/null 2>&1; then
  if out=$(node - "$JS" 2>&1 <<'NODE'
const fs = require('fs'), vm = require('vm');
const src = fs.readFileSync(process.argv[2], 'utf8');
function grab(name) {
  const start = src.indexOf('function ' + name + '(');
  if (start < 0) throw new Error(name + ' not found');
  const end = src.indexOf('\n}\n', start);
  return src.slice(start, end + 2);
}
let props = {};
const ctx = { document: { documentElement: {} }, getComputedStyle: () => ({ getPropertyValue: (n) => props[n] || '' }) };
vm.createContext(ctx);
vm.runInContext(grab('chartThemeColors') + grab('applyChartTheme'), ctx);
const eq = (a, b, what) => { if (JSON.stringify(a) !== JSON.stringify(b)) throw new Error(what + ': ' + JSON.stringify(a)); };
eq(vm.runInContext('chartThemeColors()', ctx), { text: '#666666', grid: 'rgba(0, 0, 0, 0.1)', surface: '#ffffff' }, 'fallback without theme properties');
props = { '--tl-text': ' #eeeeee', '--tl-border': '#334455', '--tl-surface': '#102030' };
eq(vm.runInContext('chartThemeColors()', ctx), { text: '#eeeeee', grid: '#334455', surface: '#102030' }, 'theme properties');
const axis = () => ({ ticks: {}, grid: {}, border: {} });
const chart = { options: { scales: { x: axis(), y: axis() }, plugins: { legend: { labels: {} } } }, updated: 0, update() { this.updated++; } };
ctx.chart = chart;
vm.runInContext('applyChartTheme(chart)', ctx);
for (const a of ['x', 'y']) eq([chart.options.scales[a].ticks.color, chart.options.scales[a].grid.color, chart.options.scales[a].border.color], ['#eeeeee', '#334455', '#334455'], 'axis ' + a);
eq(chart.options.plugins.legend.labels.color, '#eeeeee', 'legend');
eq(chart.updated, 1, 'chart.update calls');
NODE
); then
    pass "node: colores por omisión, colores del tema y applyChartTheme en los dos ejes"
  else
    fail "node: colores por omisión, colores del tema y applyChartTheme en los dos ejes"; echo "$out"
  fi
else
  echo "SKIP: node no está instalado (no se ejecutan chartThemeColors ni applyChartTheme)"
fi

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
