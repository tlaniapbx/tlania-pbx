# Componentes de terceros

Código escrito por otros e incluido (vendorizado) en este repositorio. Cada componente conserva su
propia licencia; la autoridad es el archivo de licencia o la cabecera que se nombra aquí. Las
versiones y las licencias se leen de los propios archivos; «not stated» significa que el archivo
incluido no la declara.

| Componente | Versión | Licencia | Path |
|---|---|---|---|
| PHP QR Code (Dominik Dzienia, 2010, basado en libqrencode de Kentaro Fukuchi, 2006-2009, LGPL-2.1) | 1.1.4 | LGPL-3.0-or-later (cabeceras de los archivos: «version 3 of the License, or any later version»; `modules/qr_batch/libs/phpqrcode/LICENSE`) | `modules/qr_batch/libs/phpqrcode/` |
| bootstrap-select (SnapAppointments) | 1.13.18 | MIT (cabecera) | `modules/qr_batch/themes/default/js/bootstrap-select.js`, `modules/qr_batch/themes/default/css/bootstrap-select.css` |
| DataTables (con extensiones) | 1.10.24 (parche de Issabel) | MIT (cabecera, `datatables.net/license`). Incrustados: JSZip 2.5.0 (Stuart Knightley, «MIT or GPLv3», sin versión de la GPL indicada), FileSaver.js 1.3.3 (Eli Grey, MIT), pako (MIT según el archivo; el inventario de terceros también lista Zlib) | `modules/monitoring/themes/default/js/3_datatables.min.js`, `modules/monitoring/themes/default/css/1_datatables.min.css` |
| pdfmake | 0.1.36 | MIT (cabecera) | `modules/monitoring/themes/default/js/1_pdfmake.min.js` |
| sistema de archivos virtual de pdfmake (fuentes Roboto, Google) | Roboto 2.0011 (2014) | Apache-2.0 (tabla de nombres de la fuente; `vfs_fonts.LICENSE.txt` junto al archivo) | `modules/monitoring/themes/default/js/2_vfs_fonts.js` |
| mark.js (Julian Motz) | 8.9.1 | MIT (cabecera) | `modules/monitoring/themes/default/js/4_jquery.mark.min.js` |
| datatables.mark.js (Julian Motz) | 2.0.0 | MIT (cabecera) | `modules/monitoring/themes/default/js/5_datatables.mark.js` |
| Complemento de ordenamiento time-elapsed-dhms de DataTables (caochenghua) | commit 7c6bfd5 de DataTables/Plugins (idéntico byte a byte) | MIT (`License.txt` de github.com/DataTables/Plugins, SpryMedia Limited) | `modules/monitoring/themes/default/js/7_time-elapsed-dhms.js` |
| Traducciones de DataTables (br, ca, cn, da, de, es, fa, fr, it, ja, ru, sr) | `i18n/*.lang` de DataTables/Plugins, 2012-2020 (idénticas byte a byte salvo el comentario de cabecera, que JSON no admite) | MIT (`License.txt` de DataTables/Plugins); los traductores que nombra cada cabecera figuran en `REUSE.toml`. | `modules/monitoring/lang/datatables.*.json` |
| Traducción ucraniana de DataTables | `i18n/uk.json` de DataTables/Plugins, commit 7d5b0c7 (2023-02-03), idéntica byte a byte (reemplazo de la decisión E-8) | MIT (`License.txt` de DataTables/Plugins, SpryMedia Limited) | `modules/monitoring/lang/datatables.uk.json` |
| jsPDF (James Hall, yWorks GmbH y otros nombrados en la cabecera) | 2.3.1 | MIT (cabecera); incrusta un bloque «Copyright (c) 2008, Adobe Systems Incorporated» con texto BSD-3-Clause (`8_jspdf.min.js:311`) | `modules/monitoring/themes/default/js/8_jspdf.min.js` |
| Música en espera de Kevin MacLeod (incompetech.com): «Dream Catcher», «Backed Vibes Clean» y «Clean Soul» | Archivos de Wikimedia Commons ([Dream Catcher](https://commons.wikimedia.org/wiki/File:Kevin_MacLeod_-_Dream_Catcher_(cc-by)_(incompetech).ogg), [Backed Vibes Clean](https://commons.wikimedia.org/wiki/File:Kevin_MacLeod_-_Backed_Vibes_Clean.ogg), [Clean Soul](https://commons.wikimedia.org/wiki/File:Kevin_MacLeod_-_Clean_Soul.ogg)), convertidos a WAV PCM de 16 bits, mono, 8000 Hz | CC-BY-3.0 (licencia de la página de cada archivo; `LICENSES/CC-BY-3.0.txt`) | `setup/asterisk/moh/do_tlania_dream_of_electric_sheep.wav` («Dream Catcher»), `setup/asterisk/moh/la_terminal.wav` («Backed Vibes Clean»), `setup/asterisk/moh/little_tlania.wav` («Clean Soul») |
| AmplitudeJS (521 Dimensions) | 5.3.1 | MIT (`LICENSE` original de la etiqueta v5.3.1; `amplitude.LICENSE.txt` junto al archivo) | `modules/monitoring/themes/default/js/amplitude.min.js` |

## Notas

- **Licencias originales confirmadas:** AmplitudeJS 5.3.1 es MIT (`LICENSE` original de la etiqueta v5.3.1) y las fuentes Roboto dentro de `2_vfs_fonts.js` dicen «Licensed under the Apache License, Version 2.0» en su tabla de nombres. Los textos de las licencias originales se incluyen junto a los archivos.
- **Obligaciones de Apache-2.0 (señalado para revisión legal):** los datos de la fuente Roboto son Apache-2.0 (`LICENSES/Apache-2.0.txt`; `vfs_fonts.LICENSE.txt` junto al archivo). La sección 4(d) de Apache-2.0 exige conservar el texto NOTICE de un componente que lo incluya; con los datos de Roboto no se distribuye ningún archivo NOTICE y, si se añade uno, debe conservarse. La compatibilidad con los archivos GPL-2.0-only de este repositorio está abierta y señalada para revisión legal (`compatibility-issues.csv`).
- **Concesiones con versión de GPL no especificada (señaladas para revisión legal):** JSZip 2.5.0 (incrustado en DataTables) se ofrece como «MIT or GPLv3»; su aviso no nombra una versión de la GPL (NOASSERTION sobre la versión). No se relicenció nada. En este repositorio no se incluye ningún archivo PHP-3.0 (verificado: los archivos PEAR con licencia PHP-3.0 están en `tlaniaPBX`).

## Archivos sin información de licencia

- Resuelto (UL-058): `modules/qr_batch/libs/phpqrcode/cache/` (400 archivos `.dat` y `.png` generados) y los demás archivos sin etiqueta de la biblioteca (`CHANGELOG`, `INSTALL`, `VERSION`, `qrconfig.php`, `tools/`) forman parte de la distribución de PHP QR Code 1.1.4 (el origen incluye la caché en `lib/full/cache`); el README de la biblioteca concede la LGPL «version 3 of the License, or any later version» (Copyright (C) 2010 Dominik Dzienia). `REUSE.toml` los asigna a `LGPL-3.0-or-later`.

- Resuelto (UL-058, decisión E-5): las 3 pistas de música en espera de `setup/asterisk/moh/`, sin compositor ni licencia, se reemplazaron por música de Kevin MacLeod con licencia CC BY 3.0 (tabla de arriba). Atribución: «Dream Catcher», «Backed Vibes Clean» y «Clean Soul», Kevin MacLeod (incompetech.com), con licencia Creative Commons: By Attribution 3.0, https://creativecommons.org/licenses/by/3.0/.
- Resuelto (UL-058, decisión E-6): se retiraron los scripts AGI de terceros sin licencia (`festival-script.pl`, `festival-weather-script.pl`, `weather.agi`, `wakeconfirm.agi`, `wakeup.php`, `imap.agi`); ningún plan de marcado los usaba.
- Las fuentes Roboto (Apache-2.0) están incluidas en un repositorio cuyos archivos propios son `GPL-2.0-only`; la decisión de compatibilidad está abierta (véase `tlania-distro/reports/license-audit/compatibility-issues.csv`).

## Verificación cruzada

Cada archivo `LICENSE*` y `COPYING*` del repositorio, salvo el `LICENSE` de la raíz, corresponde a una
entrada de arriba: `modules/qr_batch/libs/phpqrcode/LICENSE` es PHP QR Code; `amplitude.LICENSE.txt` y
`vfs_fonts.LICENSE.txt` en `modules/monitoring/themes/default/js/` son AmplitudeJS y las fuentes Roboto.
