<?php
/* =====================================================================
 *  seo_lib.php — the page title, description and link preview for every
 *  public page, in English and Arabic.
 *  owSeo([...]) prints, inside <head>:
 *    <title>, description, canonical address, and the preview tags that
 *    WhatsApp, X, Facebook and LinkedIn read (og:*, twitter:*), so a shared
 *    link shows the picture, title and description.
 *  Keys: en, ar (titles), desc_en, desc_ar, image (an /uploads/... photo or
 *  empty for the ERTSSAM share picture), path (this page's address, e.g.
 *  'marketplace.php'), type (website / article / profile), noindex.
 *  Tables: none
 * ===================================================================== */
require_once __DIR__ . '/ow_paths.php';

/* the site address OW_SITE_URL is one setting in ow_paths.php */

/* A full https://ertssam.com/... address for our own files */
function owAbsUrl(string $path): string {
    if (preg_match('#^https?://#i', $path)) return $path;
    return OW_SITE_URL . '/' . ltrim($path, '/');
}

function owSeo(array $o): void {
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $en = trim((string) ($o['en'] ?? 'ERTSSAM'));
    $ar = trim((string) ($o['ar'] ?? 'ارتسام'));
    require_once __DIR__ . '/lang_lib.php';
    $isAr = owIsAr();   // the page language is decided on the server (lang_lib.php)
    $title = $isAr ? $ar . ' | ارتسام' : $en . ' | ERTSSAM';   // one language per page (owner, 5 Nov 2026)
    $dEn = trim((string) ($o['desc_en'] ?? ''));
    $dAr = trim((string) ($o['desc_ar'] ?? ''));
    $desc = trim($dEn . ' ' . $dAr);
    if (owIsAr() && $dAr !== '') $desc = trim($dAr . ' ' . $dEn);
    $path = (string) ($o['path'] ?? '');
    $url  = owAbsUrl($path);
    $img  = (string) ($o['image'] ?? '');
    if ($img === '' || !preg_match('#^(/?uploads/|https://)#', $img)) $img = 'assets/img/share.jpg?v=2';   // v=2: the new picture of 11 Dec 2026, so apps load it fresh
    $img  = owAbsUrl($img);
    $type = (string) ($o['type'] ?? 'website');
    echo '<title>' . $h($title) . "</title>\n";
    if ($desc !== '') echo '<meta name="description" content="' . $h(mb_substr($desc, 0, 300)) . "\">\n";
    if (!empty($o['noindex'])) echo "<meta name=\"robots\" content=\"noindex, follow\">\n";
    /* Arabic and English versions of the same page (owner, 13 Nov 2026): English is the plain address, Arabic the same
       address with lang=ar (lang_lib.php reads it). Each version names itself as its main (canonical) address */
    $urlAr = $url . (strpos($url, '?') === false ? '?' : '&') . 'lang=ar';
    echo '<link rel="canonical" href="' . $h($isAr ? $urlAr : $url) . "\">\n";
    if (empty($o['noindex'])) {
        echo '<link rel="alternate" hreflang="en" href="' . $h($url) . "\">\n";
        echo '<link rel="alternate" hreflang="ar" href="' . $h($urlAr) . "\">\n";
        echo '<link rel="alternate" hreflang="x-default" href="' . $h($url) . "\">\n";
    }
    echo '<meta property="og:site_name" content="ERTSSAM · ارتسام">' . "\n";
    echo '<meta property="og:type" content="' . $h($type) . "\">\n";
    echo '<meta property="og:title" content="' . $h($en . ' · ' . $ar) . "\">\n";
    if ($desc !== '') echo '<meta property="og:description" content="' . $h(mb_substr($dEn !== '' ? $dEn : $dAr, 0, 200)) . "\">\n";
    echo '<meta property="og:url" content="' . $h($url) . "\">\n";
    echo '<meta property="og:image" content="' . $h($img) . "\">\n";
    echo '<meta property="og:image:alt" content="' . $h($en . ' · ' . $ar) . "\">\n";
    echo $isAr ? "<meta property=\"og:locale\" content=\"ar_SA\">\n<meta property=\"og:locale:alternate\" content=\"en_US\">\n"
               : "<meta property=\"og:locale\" content=\"en_US\">\n<meta property=\"og:locale:alternate\" content=\"ar_SA\">\n";
    echo "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
    echo '<meta name="twitter:title" content="' . $h($en . ' · ' . $ar) . "\">\n";
    if ($desc !== '') echo '<meta name="twitter:description" content="' . $h(mb_substr($dEn !== '' ? $dEn : $dAr, 0, 200)) . "\">\n";
    echo '<meta name="twitter:image" content="' . $h($img) . "\">\n";
}
