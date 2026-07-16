<?php
/**
 * InvoiceFlow - PDF Font Registration
 * File: InvoiceFlow/includes/pdf_fonts.php
 *
 * Registers 'Inter' (the same typeface used everywhere on the web side)
 * with Dompdf's font system so generated PDFs match instead of falling
 * back to a core PDF font. Source TTFs live in assets/fonts/inter/
 * (SIL OFL licensed); Dompdf's own subsetted/cached copies are written to
 * storage/dompdf_fonts/ on first use and reused after that — registerFont()
 * is idempotent (it early-returns once the cache entry already matches).
 *
 * Weights registered: 400 (normal), 500, 600, 700 (bold) — covers every
 * weight the invoice type scale uses plus existing bold/emphasis contexts.
 * Glyph coverage was checked against every currency symbol this app emits
 * (see includes/currency_helper.php's getCurrencySymbolMap()) — Inter
 * covers all of them except Bangladeshi Taka, Khmer Riel, Afghan Afghani,
 * Yemeni/Iranian Rial, and Armenian Dram, which need script-specific fonts
 * not bundled here; those currencies fall back to a plain "CODE " prefix
 * instead of risking a missing-glyph box in the PDF.
 */

if (!function_exists('registerPdfFonts')) {

    function registerPdfFonts(\Dompdf\Options $options): void {
        $fontDir = __DIR__ . '/../storage/dompdf_fonts';
        $options->setFontDir($fontDir);
        $options->setFontCache($fontDir);
        // Dompdf refuses to load local files outside its configured chroot
        // (path-traversal guard) — without this, registerFont() below fails
        // silently with "Permission denied ... Options::chroot".
        $options->setChroot(realpath(__DIR__ . '/..'));

        $dompdf = new \Dompdf\Dompdf($options);
        $metrics = $dompdf->getFontMetrics();

        $weights = [
            'normal' => 'Inter-Regular.ttf',
            '500'    => 'Inter-Medium.ttf',
            '600'    => 'Inter-SemiBold.ttf',
            'bold'   => 'Inter-Bold.ttf',
        ];

        foreach ($weights as $weight => $file) {
            $metrics->registerFont(
                ['family' => 'Inter', 'weight' => $weight, 'style' => 'normal'],
                'file://' . realpath(__DIR__ . '/../assets/fonts/inter/' . $file)
            );
        }
    }

}
