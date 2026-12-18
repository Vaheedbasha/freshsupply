# TCPDF (bundled for FreshSupply invoices)

This folder holds a trimmed copy of **TCPDF 6.6.2** by Nicola Asuni (Tecnick.com LTD), copied unchanged from a
local phpMyAdmin install (`vendor/tecnickcom/tcpdf`). It is used only by `includes/invoice.php` to build the PDF
invoice customers can download.

* License: GNU Lesser General Public License v3 or later. The full text is in `LICENSE.TXT` in this folder.
  The library files are not modified, so they can be replaced by a newer TCPDF release at any time.
* Kept: `tcpdf.php`, `tcpdf_autoconfig.php`, `config/`, `include/` (without barcodes) and the fonts the invoice uses
  (`helvetica`, `dejavusans`, `dejavusansb`). Everything else in TCPDF (other fonts, examples, barcodes, tools) was left out.
* The DejaVu fonts are free to redistribute (Bitstream Vera / DejaVu licence). They cover Latin letters and the rupee sign.
  Other scripts (Hindi, Telugu) are not in these fonts, so the invoice leaves such characters out.
