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
# PBX › Grabaciones (menu=monitoring), falla R2-04: con grabación «siempre» en 7101, la llamada
# interna 7101→7103 salía con Tipo «Entrante». El dialplan de tlaniaPBX (sub-record-check) nombra
# los archivos <modo>-<destino>-<origen>-<fecha>-<hora>-<uniqueid>: out- (ruta saliente), exten-
# (extensión, búsqueda o voceo), rg- (grupo de timbrado), q- (cola), force- (grabación forzada) y
# conf- (conferencia). exten- y force- no distinguen el sentido; el CDR sí: la ruta entrante llena
# «did». Con did la grabación es «Entrante»; sin did es «Interna». conf- es «Conferencia».
# Los prefijos antiguos (O, o, g, r, q y el resto) conservan su tipo.
# Uso: bash tests/monitoring_rectype_test.sh   (REPO=<otro checkout> para revisar otro árbol)
set -u
REPO=${REPO:-$(cd "$(dirname "$0")/.." && pwd)}
MOD="$REPO/modules/monitoring"
PHP="$MOD/index.php"
ES="$MOD/lang/es.lang"
fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }

if ! command -v php >/dev/null 2>&1; then
  echo "SKIP: php no está instalado; se omite formatCallRecordingTuple()"
  exit 0
fi

out=$(php -r '
  $src = file_get_contents($argv[1]);
  if (!preg_match("/function formatCallRecordingTuple\\(.*?\\n}\\n/s", $src, $m)) { echo "sin formatCallRecordingTuple()"; exit; }
  include $argv[2]; $arrLang = $arrLangModule;
  function _tr($s) { global $arrLang; return isset($arrLang[$s]) ? $arrLang[$s] : $s; }
  function SecToHHMMSS($s) { return (string)$s; }
  eval($m[0]);
  $base = "/var/spool/asterisk/monitor/2026/12/10/";
  $cases = array(
    array("exten-7103-7101-20261210-101500-1796882480.190.wav", ""),
    array("exten-7101-5551234-20261210-101500-1796882480.191.wav", "5550000"),
    array($base."exten-7103-7101-20261210-101500-1796882480.192.wav", ""),
    array("force-5550000-5551234-20261210-101500-1796882480.193.wav", "5550000"),
    array("force-7103-7101-20261210-101500-1796882480.194.wav", ""),
    array("out-5551234-7101-20261210-101500-1796882480.195.wav", ""),
    array("rg-7600-7101-20261210-101500-1796882480.196.wav", ""),
    array("q-7700-7101-20261210-101500-1796882480.197.wav", "5550000"),
    array("conf-7800-7800-20261210-101500-1796882480.198.wav", ""),
    array("OUT7101-20101210-101500-1291990000.1.wav", ""),
    array("g7600-20101210-101500-1291990000.2.wav", ""),
    array("20101210-101500-1291990000.3.wav", ""),
    array("deleted", ""),
  );
  $r = array();
  foreach ($cases as $c) {
    $t = formatCallRecordingTuple(array("calldate" => "2026-12-10 10:15:00", "src" => "7101", "dst" => "7103",
      "duration" => 12, "recordingfile" => $c[0], "did" => $c[1]));
    $r[] = $t[5];
  }
  // un CDR sin la columna did (esquema antiguo) no rompe la página
  $t = formatCallRecordingTuple(array("calldate" => "2026-12-10 10:15:00", "duration" => 1,
    "recordingfile" => "exten-7103-7101-20261210-101500-1.2.wav"));
  $r[] = $t[5];
  echo implode("|", $r);' "$PHP" "$ES" 2>&1)
want='Interna|Entrante|Interna|Entrante|Interna|Saliente|Grupo|Cola|Conferencia|Saliente|Grupo|Entrante|Eliminado|Interna'
if [ "$out" = "$want" ]; then
  pass "php: tipo de grabación por prefijo y did ($out)"
else
  fail "php: tipo de grabación por prefijo y did -- obtenido: $out -- esperado: $want"
fi

if [ "$fails" -ne 0 ]; then
  echo "$fails comprobación(es) fallida(s)"
  exit 1
fi
echo "Todas las comprobaciones pasaron"
