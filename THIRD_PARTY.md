# Third-party components

Code written by others and bundled (vendored) in this repository. Each component keeps its own
license; the license file or header named here is the authority. Versions and licenses are read
from the files themselves; "not stated" means the bundled file does not say it.

| Component | Version | License | Path |
|---|---|---|---|
| PHP QR Code (Dominik Dzienia, 2010, after libqrencode by Kentaro Fukuchi, 2006-2009, LGPL-2.1) | 1.1.4 | LGPL-3.0-or-later (file headers: "version 3 of the License, or any later version"; `modules/qr_batch/libs/phpqrcode/LICENSE`) | `modules/qr_batch/libs/phpqrcode/` |
| bootstrap-select (SnapAppointments) | 1.13.18 | MIT (header) | `modules/qr_batch/themes/default/js/bootstrap-select.js`, `modules/qr_batch/themes/default/css/bootstrap-select.css` |
| DataTables (with extensions) | 1.10.24 (Issabel patch) | MIT (header, `datatables.net/license`). Embedded: JSZip 2.5.0 (Stuart Knightley, "MIT or GPLv3", no GPL version stated), FileSaver.js 1.3.3 (Eli Grey, MIT), pako (MIT per the file; the third-party inventory also lists Zlib) | `modules/monitoring/themes/default/js/3_datatables.min.js`, `modules/monitoring/themes/default/css/1_datatables.min.css` |
| pdfmake | 0.1.36 | MIT (header) | `modules/monitoring/themes/default/js/1_pdfmake.min.js` |
| pdfmake virtual file system (Roboto fonts, Google) | Roboto 2.0011 (2014) | Apache-2.0 (font name table; `vfs_fonts.LICENSE.txt` next to it) | `modules/monitoring/themes/default/js/2_vfs_fonts.js` |
| mark.js (Julian Motz) | 8.9.1 | MIT (header) | `modules/monitoring/themes/default/js/4_jquery.mark.min.js` |
| datatables.mark.js (Julian Motz) | 2.0.0 | MIT (header) | `modules/monitoring/themes/default/js/5_datatables.mark.js` |
| jsPDF (James Hall, yWorks GmbH and others named in the header) | 2.3.1 | MIT (header); embeds a block "Copyright (c) 2008, Adobe Systems Incorporated" under a BSD-3-Clause text (`8_jspdf.min.js:311`) | `modules/monitoring/themes/default/js/8_jspdf.min.js` |
| AmplitudeJS (521 Dimensions) | 5.3.1 | MIT (upstream `LICENSE` of tag v5.3.1; `amplitude.LICENSE.txt` next to it) | `modules/monitoring/themes/default/js/amplitude.min.js` |

## Notes for review

- **Upstream licenses confirmed (T6.11):** AmplitudeJS 5.3.1 is MIT (upstream `LICENSE` at tag v5.3.1) and the Roboto fonts inside `2_vfs_fonts.js` say "Licensed under the Apache License, Version 2.0" in their name table. The upstream license texts ship next to the files.
- **Apache-2.0 obligations (legal review flag):** the Roboto data is Apache-2.0 (`LICENSES/Apache-2.0.txt`; `vfs_fonts.LICENSE.txt` next to the file). Apache-2.0 section 4(d) requires keeping the NOTICE text of a component that ships one; no separate NOTICE file ships with the Roboto data here, and one added later must be kept. Compatibility with the GPL-2.0-only files of this repository is open and flagged for legal review (`compatibility-issues.csv`).
- **Grants of unspecified GPL version (flagged for legal review):** JSZip 2.5.0 (embedded in DataTables) is offered as "MIT or GPLv3"; its notice names no GPL version (NOASSERTION on the version). Nothing was relicensed. No PHP-3.0 file is bundled in this repository (checked: PHP-3.0 PEAR files are in `tlaniaPBX`).

## Files without license information

- `modules/qr_batch/libs/phpqrcode/cache/` (400 generated `.dat` and `.png` files tracked in git): library cache data, license NOASSERTION; mapped to `LicenseRef-Tlania-Unresolved` in `REUSE.toml`.
- `setup/asterisk/moh/*.wav` (3 music-on-hold tracks): authorship per git log is Nicolas Gudino (2017), no composer or license is recorded; NOASSERTION.
- Roboto fonts (Apache-2.0) are bundled in a repository whose own files are `GPL-2.0-only`; the compatibility decision is open (see `tlania-distro/reports/license-audit/compatibility-issues.csv`).

## Cross-check

Every `LICENSE*` and `COPYING*` file of the repository, except the root `LICENSE`, maps to an
entry above: `modules/qr_batch/libs/phpqrcode/LICENSE` is PHP QR Code; `amplitude.LICENSE.txt` and
`vfs_fonts.LICENSE.txt` in `modules/monitoring/themes/default/js/` are AmplitudeJS and the Roboto fonts.
