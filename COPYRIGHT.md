# Copyright

Not legal advice. This file records copyright holders per component; the per-file notices and `NOTICE` are authoritative. Policy: `tlania-distro/docs/legal/COPYRIGHT-POLICY.md`.

## Original holders (preserved, never replaced)

- PaloSanto Solutions S.A. (Elastix), 2006 onwards: "Copyright (c) 2006 Palosanto Solutions S. A." in inherited file headers.
- Issabel Foundation and contributors, 2017 onwards: per-file lines such as "Copyright (c) 2017 Issabel Foundation".
- Individual authors named in file headers keep their notices verbatim.

## Tlania modifications

- Evert Daniel Romero Garrido <tlaniapbx@gmail.com> holds copyright in the Tlania modifications and in files first written by Tlania, stated per file as "2026 Evert Daniel Romero Garrido". This never replaces an original holder.
- Where git history shows a file was written only by the Tlania author and carries no license notice (`57` files), the copyright line is recorded in `REUSE.toml` and the license is `LicenseRef-Tlania-Unresolved`.
- Files with inherited or mixed authorship and no notice (`147` files, mostly `.hlp`, `.tpl`, `.sql`, scripts, images) are recorded with `NOASSERTION` as holder.

## Where the information lives

| Source | Files |
|---|---|
| SPDX tags in the file header | 24 |
| `REUSE.toml`, inherited Elastix/Issabel header text ("General Public License (GPL) Version 2", `GPL-2.0-only`) | 120 |
| `REUSE.toml`, other groups (vendored, unresolved) | see `REUSE.toml` |

## Third-party components

- PHP QR Code (`modules/qr_batch/libs/phpqrcode/`): Dominik Dzienia (2010), based on libqrencode by Kentaro Fukuchi (2006-2009); LGPL-3.0-or-later (file headers: "version 3 of the License, or any later version"; component `LICENSE`). Generated cache data under `cache/` is NOASSERTION.
- bootstrap-select (SnapAppointments, LLC, 2012-2020), MIT.
- DataTables bundle (SpryMedia Ltd, 2008-2021; includes JSZip, Stuart Knightley 2009-2014, and FileSaver, Eli Grey), pdfmake (pdfmake contributors), mark.js and datatables.mark.js (Julian Motz, 2014-2017), jsPDF (James Hall, 2010-2020, yWorks GmbH and other contributors named in the file header; embeds an Adobe Systems Incorporated 2008 BSD-3-Clause block), AmplitudeJS (521 Dimensions), MIT unless stated in `THIRD_PARTY.md`.
- Roboto fonts inside `2_vfs_fonts.js` (Google Inc., 2014), Apache-2.0.

Details, versions and licenses: `THIRD_PARTY.md`.

## Media

Module icons and help screenshots (inherited Issabel/Elastix art), the three music-on-hold WAV files in `setup/asterisk/moh/` and the phpqrcode cache have no license statement: NOASSERTION. Music-on-hold authorship per git log is Nicolas Gudino (2017); no composer or license is recorded. See `tlania-distro/docs/legal/MEDIA-LICENSE-COMPLIANCE.md`.
