# Copyright - tlania-pbx

Este documento no constituye asesoría legal ni una certificación de cumplimiento legal. Los datos
provienen de las cabeceras de los archivos, de `NOTICE`, de `THIRD_PARTY.md` y del historial de git;
los valores desconocidos se escriben `NOASSERTION`.

Tlania PBX es un proyecto independiente de código abierto basado en Issabel 5. Los avisos de
copyright originales se conservan sin cambios en cada archivo (el origen de este repositorio está
descrito en `docs/legal/PROVENANCE.md`). El titular del crédito de Tlania es Evert Daniel Romero
Garrido <tlaniapbx@gmail.com>; se registra solo para modificaciones propias verificadas o para
archivos originales, nunca para código de origen externo (*upstream*).

## Titulares por componente

| Componente | Titulares | Base |
|---|---|---|
| Código original heredado | PaloSanto Solutions S.A. (Elastix), desde 2006; Issabel Foundation and contributors, desde 2017; los autores individuales nombrados en las cabeceras de los archivos | «Copyright (c) 2006 Palosanto Solutions S. A.» en las cabeceras heredadas; líneas por archivo como «Copyright (c) 2017 Issabel Foundation»; los avisos de cada autor se conservan sin cambios |
| Modificaciones de Tlania y archivos escritos por primera vez por Tlania | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | Se indica por archivo como «2026 Evert Daniel Romero Garrido»; nunca reemplaza a un titular original |
| Archivos escritos solo por el autor de Tlania, sin aviso de licencia (57 archivos) | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | La línea de copyright está en `REUSE.toml` y la licencia es `LicenseRef-Tlania-Unresolved` |
| Archivos con autoría heredada o mixta y sin aviso (147 archivos, sobre todo `.hlp`, `.tpl`, `.sql`, scripts e imágenes) | NOASSERTION | Sin aviso por archivo |

## Original y trabajo de Tlania

- Los avisos por archivo y `NOTICE` son los que prevalecen; este documento solo los resume. Política: `docs/legal/COPYRIGHT-POLICY.md` en tlania-distro.
- Los titulares originales se conservan y nunca se reemplazan.

| Dónde está la información | Archivos |
|---|---|
| Etiquetas SPDX en la cabecera del archivo | 24 |
| `REUSE.toml`, texto de encabezado heredado de Elastix/Issabel («General Public License (GPL) Version 2», `GPL-2.0-only`) | 120 |
| `REUSE.toml`, otros grupos (de terceros, sin determinar) | véase `REUSE.toml` |

- Los avisos de copyright, los autores, los titulares y los avisos de licencia originales se conservan sin cambios; no se quitó ni se reemplazó ninguno.
- El crédito de Tlania se añade solo para modificaciones verificadas o archivos originales, nunca para código heredado.
- El texto de la cabecera de cada archivo determina su licencia; las etiquetas de `LICENSE`, `NOTICE`, `README.md` y `debian/copyright` no la sustituyen.
- Los componentes de terceros conservan sus propios titulares y licencias (ver `THIRD_PARTY.md`).

## Componentes de terceros incluidos

Detalles, versiones y licencias: `THIRD_PARTY.md`.

- PHP QR Code (`modules/qr_batch/libs/phpqrcode/`): Dominik Dzienia (2010), basado en libqrencode de Kentaro Fukuchi (2006-2009); LGPL-3.0-or-later (cabeceras de los archivos: «version 3 of the License, or any later version»; `LICENSE` del componente). Los datos de caché generados en `cache/` son NOASSERTION.
- bootstrap-select (SnapAppointments, LLC, 2012-2020), MIT.
- DataTables bundle (SpryMedia Ltd, 2008-2021; incluye JSZip, de Stuart Knightley 2009-2014, y FileSaver, de Eli Grey), pdfmake (colaboradores de pdfmake), mark.js y datatables.mark.js (Julian Motz, 2014-2017), jsPDF (James Hall, 2010-2020, yWorks GmbH y otros colaboradores nombrados en la cabecera del archivo; incrusta un bloque BSD-3-Clause de Adobe Systems Incorporated, 2008), AmplitudeJS (521 Dimensions): MIT, salvo lo que indique `THIRD_PARTY.md`.
- Fuentes Roboto dentro de `2_vfs_fonts.js` (Google Inc., 2014), Apache-2.0.

## Archivos sin licencia determinada

Los archivos sin cabecera de licencia se asignan en `REUSE.toml` a `LicenseRef-Tlania-Unresolved`:
la licencia no está determinada y ese marcador no concede ninguna licencia. El registro de casos
pendientes está en `reports/license-audit/unresolved-licenses.csv`, en el repositorio
[tlania-distro](https://github.com/tlaniapbx/tlania-distro).

El logotipo y el arte de `docs/images/` no tienen licencia ni autor documentados: el titular
declarado es Evert Daniel Romero Garrido y la licencia no está determinada.

La distribución Tlania deriva de Issabel (Issabel Foundation and contributors), que a su vez deriva
de Elastix (PaloSanto Solutions S.A.); issabelPBX deriva de FreePBX 2.x. El linaje se conserva en
`NOTICE`. El nombre y el logotipo de Tlania, como marca, no están licenciados por la concesión de
derechos de autor.

## Medios

Los iconos de los módulos y las capturas de la ayuda (arte heredado de Issabel/Elastix), los tres archivos WAV de música en espera de `setup/asterisk/moh/` y la caché de phpqrcode no tienen ninguna declaración de licencia: NOASSERTION. Según el registro de git, la autoría de la música en espera es de Nicolas Gudino (2017); no se registra ningún compositor ni licencia. Véase `tlania-distro/docs/legal/MEDIA-LICENSE-COMPLIANCE.md`.
