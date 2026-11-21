# Third-party components

Code written by others and bundled (vendored) in this repository. Each component keeps its own
license; the license file or header named here is the authority. Versions and licenses are read
from the files themselves; "not stated" means the bundled file does not say it.

| Component | Version | License | Path |
|---|---|---|---|
| PHP QR Code (Dominik Dzienia, after libqrencode by Kentaro Fukuchi) | 1.1.4 | LGPL-3.0 (`modules/qr_batch/libs/phpqrcode/LICENSE`) | `modules/qr_batch/libs/phpqrcode/` |
| bootstrap-select (SnapAppointments) | 1.13.18 | MIT (header) | `modules/qr_batch/themes/default/js/bootstrap-select.js`, `modules/qr_batch/themes/default/css/bootstrap-select.css` |
| DataTables (with extensions) | 1.10.24 (Issabel patch) | MIT (header) | `modules/monitoring/themes/default/js/3_datatables.min.js`, `modules/monitoring/themes/default/css/1_datatables.min.css` |
| pdfmake | 0.1.36 | MIT (header) | `modules/monitoring/themes/default/js/1_pdfmake.min.js` |
| pdfmake virtual file system (Roboto fonts, Google) | Roboto 2.0011 (2014) | Apache-2.0 (font name table; `vfs_fonts.LICENSE.txt` next to it) | `modules/monitoring/themes/default/js/2_vfs_fonts.js` |
| mark.js (Julian Motz) | 8.9.1 | MIT (header) | `modules/monitoring/themes/default/js/4_jquery.mark.min.js` |
| datatables.mark.js (Julian Motz) | 2.0.0 | MIT (header) | `modules/monitoring/themes/default/js/5_datatables.mark.js` |
| jsPDF (James Hall) | 2.3.1 | MIT (header) | `modules/monitoring/themes/default/js/8_jspdf.min.js` |
| AmplitudeJS (521 Dimensions) | 5.3.1 | MIT (upstream `LICENSE` of tag v5.3.1; `amplitude.LICENSE.txt` next to it) | `modules/monitoring/themes/default/js/amplitude.min.js` |
| Nerd Vittles Weather (Ward Mundy) | not stated | GPL (header) | `setup/asterisk/agi-bin/nv-weather.php` |

## Notes for review

- **Upstream licenses confirmed (T6.11):** AmplitudeJS 5.3.1 is MIT (upstream `LICENSE` at tag v5.3.1) and the Roboto fonts inside `2_vfs_fonts.js` say "Licensed under the Apache License, Version 2.0" in their name table. The upstream license texts ship next to the files.

## Cross-check

Every `LICENSE*` and `COPYING*` file of the repository, except the root `LICENSE`, maps to an
entry above: `modules/qr_batch/libs/phpqrcode/LICENSE` is PHP QR Code; `amplitude.LICENSE.txt` and
`vfs_fonts.LICENSE.txt` in `modules/monitoring/themes/default/js/` are AmplitudeJS and the Roboto fonts.
