<?php
/* =====================================================================
 *  lang_lib.php — the page language is decided ON THE SERVER (5 Nov 2026)
 *
 *  Before, every page was sent in English and the browser switched it to
 *  Arabic a moment later (a flash of English). Now the server reads the
 *  visitor's saved choice before sending anything:
 *    1. ?lang=ar / ?lang=en in the address (email links, shared links) —
 *       this also becomes the saved choice
 *    2. the cookie "er_lang" (ar / en), written by the language button
 *    3. otherwise English
 *  and sends the page in that language: <html lang dir>, Arabic title, the
 *  menu words and every data-en / data-ar text already in Arabic.
 *
 *    erLang()                 'ar' or 'en'
 *    erIsAr()                 true for Arabic
 *    erHtmlAttrs($jsText)     prints lang="…" dir="…" inside <html …>; for
 *                             Arabic it also turns on the server translation
 *                             of this page (erLangFilter). $jsText = true on
 *                             the older pages whose words are filled in by
 *                             their own script: an Arabic visitor sees the
 *                             page only once that script has run (a few
 *                             hundredths of a second), never English first
 *    erLangUrl($url, $lang)   adds lang=ar to a link (emails)
 *  The browser side (cookie, Back button, early loading) is in theme_head.php.
 * ===================================================================== */

/* The menu words that carry an id instead of data-en / data-ar (nav.php) */
if (!defined('ER_LANG_IDS')) define('ER_LANG_IDS', [
    'nav-community-label' => 'المجتمع', 'nav-marketplace-label' => 'المعرض',
    'nav-explore-label' => 'الأساليب الفنية', 'nav-support-label' => 'الدعم',
    'dd-sp1' => 'تواصل معنا', 'dd-sp2' => 'كيف يعمل الموقع', 'dd-sp3' => 'شروط الاستخدام',
    'n-login-t' => 'تسجيل الدخول', 'n-reg-t' => 'انضم مجانا', 'lb' => 'E',
]);

if (!function_exists('erLang')) {

function erLang(): string {
    static $l = null;
    if ($l !== null) return $l;
    $q = $_GET['lang'] ?? null;
    if ($q === 'ar' || $q === 'en') { $l = $q; erLangRemember($l); return $l; }
    $c = $_COOKIE['er_lang'] ?? '';
    $l = ($c === 'ar' || $c === 'en') ? $c : 'en';
    return $l;
}

function erIsAr(): bool { return erLang() === 'ar'; }

/* Saves the choice for a year (only this site, sent with every page) */
function erLangRemember(string $l): void {
    if (($_COOKIE['er_lang'] ?? '') === $l) return;
    $_COOKIE['er_lang'] = $l;
    if (headers_sent()) return;
    setcookie('er_lang', $l, ['expires' => time() + 31536000, 'path' => '/',
        'secure' => (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off'), 'samesite' => 'Lax']);
}

function erLangUrl(string $url, ?string $lang = null): string {
    $lang = $lang ?? erLang();
    if ($lang !== 'ar' || preg_match('/[?&]lang=/', $url)) return $url;
    $hash = '';
    if (($p = strpos($url, '#')) !== false) { $hash = substr($url, $p); $url = substr($url, 0, $p); }
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'lang=ar' . $hash;
}

function erHtmlAttrs(bool $jsText = false): void {
    $ar = erIsAr();
    echo 'lang="' . ($ar ? 'ar' : 'en') . '" dir="' . ($ar ? 'rtl' : 'ltr') . '"';
    if ($ar && $jsText) { echo ' class="er-wait"'; $GLOBALS['ER_WAIT'] = true; }
    if (!empty($GLOBALS['ER_LANG_FILTER'])) return;   // both languages: one language per page (erLangOne)
    $GLOBALS['ER_LANG_FILTER'] = ob_get_level() + 1;
    ob_start('erLangFilter');
    /* shut the buffer before any "after the page" work (theme_head.php) ends the request */
    register_shutdown_function(function () {
        $lvl = (int) ($GLOBALS['ER_LANG_FILTER'] ?? 0);
        while ($lvl > 0 && ob_get_level() >= $lvl) ob_end_flush();
    });
}


/* Arabic pages only: the page is translated before it leaves the server */
/* "Portrait of a person · بورتريه لشخص" → only the part in the page language.
   Texts without both languages, or without the " · " join, stay as they are. */
function erLangPick(string $text, bool $ar): string {
    $raw = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    if (!preg_match('/\p{Arabic}/u', $raw) || !preg_match('/[A-Za-z]{2}/', $raw) || !preg_match('/\s·\s/u', $raw)) return $text;
    $wrap = preg_match('/^\s*—.*—\s*$/u', $raw);
    $parts = array_map(fn($x) => trim($x, " \t—"), preg_split('/\s+·\s+/u', $raw));
    $isAr = fn($x) => (bool) preg_match('/\p{Arabic}/u', $x);
    $isEn = fn($x) => (bool) preg_match('/[A-Za-z]{2}/', $x);
    $keep = array_values(array_filter($parts, fn($x) => $x !== '' && ($ar ? $isAr($x) || !$isEn($x) : !$isAr($x))));
    if (!$keep) return $text;
    $out = implode(' · ', $keep);
    if ($wrap) $out = '— ' . $out . ' —';
    return htmlspecialchars($out, ENT_QUOTES, 'UTF-8');
}

/* Both languages: dropdown options, placeholders, list labels and hover / screen-reader
   labels that carry both languages show only the page language (picture alt texts keep both) */
function erLangOne(string $html, bool $ar): string {
    $html = preg_replace_callback('#(<option\b[^>]*>)([^<]*)(</option>)#u', fn($m) => $m[1] . erLangPick($m[2], $ar) . $m[3], $html);
    $html = preg_replace_callback('#(\s(?:placeholder|label|aria-label|title)=")([^"]*)(")#u', fn($m) => $m[1] . erLangPick($m[2], $ar) . $m[3], $html);
    if (!$ar) {   // English pages: an English title
        if (preg_match('/^[^>]*\bdata-title-en="([^"]*)"/', $html, $m) && $m[1] !== '') {
            $tt = $m[1]; $html = preg_replace_callback('#<title>[^<]*</title>#', fn() => '<title>' . $tt . '</title>', $html, 1);
        } elseif (preg_match('#<title>([^<]*)</title>#u', $html, $t) && preg_match('/\p{Arabic}/u', $t[1])) {
            $parts = preg_split('/\s+[·|]\s+/u', html_entity_decode($t[1], ENT_QUOTES, 'UTF-8'));
            $en = array_values(array_filter($parts, fn($x) => !preg_match('/\p{Arabic}/u', $x)));
            if ($en) {
                if (!preg_grep('/ERTSSAM/', $en)) $en[] = 'ERTSSAM';
                $html = str_replace($t[0], '<title>' . htmlspecialchars(implode(' · ', $en), ENT_QUOTES, 'UTF-8') . '</title>', $html);
            }
        }
    }
    return $html;
}

function erLangFilter(string $html): string {
    if ($html === '') return $html;
    if (!erIsAr()) return erLangOne($html, false);
    // the title: the Arabic one the page already carries (data-title-ar on <html>)
    if (preg_match('/^[^>]*\bdata-title-ar="([^"]*)"/', $html, $m) && $m[1] !== '') {
        $html = preg_replace('#<title>[^<]*</title>#', '<title>' . str_replace(['\\', '$'], ['\\\\', '\\$'], $m[1]) . '</title>', $html, 1);
    }
    // titles written in both languages ("Gifts · هدايا · ERTSSAM"): only the Arabic parts stay
    elseif (preg_match('#<title>([^<]*)</title>#u', $html, $t) && preg_match('/\p{Arabic}/u', $t[1]) && preg_match('/[A-Za-z]{3,}/', $t[1])) {
        $parts = preg_split('/\s+[·|]\s+/u', html_entity_decode($t[1], ENT_QUOTES, 'UTF-8'));
        /* a part with Arabic stays even when it also has a Latin name in it ("Lina H.، فنان في ارتسام"); before 15 Dec 2026
           such a part was dropped, so Arabic artist pages were all titled only «ارتسام» (Google readiness check) */
        $arParts = array_values(array_filter($parts, fn($x) => preg_match('/\p{Arabic}/u', $x)));
        if ($arParts) {
            if (!preg_grep('/ارتسام/u', $arParts)) $arParts[] = 'ارتسام';
            $html = str_replace($t[0], '<title>' . htmlspecialchars(implode(' · ', $arParts), ENT_QUOTES, 'UTF-8') . '</title>', $html);
        }
    }
    // the wait class needs its rule before the body is drawn
    if (!empty($GLOBALS['ER_WAIT']) && strpos($html, '<head>') !== false) {
        /* No blank frame between pages (6 Nov 2026): the page is shown the moment its own words
           script has run (the small script at the very end, not later), and Chrome / Android are
           told not to draw the page at all before that point (blocking="render"), so the screen
           goes straight from the old page to the finished new one */
        $html = preg_replace('/<head>/', '<head><link rel="expect" href="#er-ready" blocking="render"><style>html.er-wait body{visibility:hidden;animation:erShow 0s 1.5s forwards}@keyframes erShow{to{visibility:visible}}</style>', $html, 1);
        $end = strrpos($html, '</body>');
        if ($end !== false) $html = substr($html, 0, $end) . '<script id="er-ready">document.documentElement.classList.remove(\'er-wait\')</script>' . substr($html, $end);
    }
    // every plain text with data-ar="…": the Arabic text goes in its place
    $html = preg_replace_callback('#(<([a-zA-Z][a-zA-Z0-9]*)\b[^>]*?\sdata-ar="([^"]*)"[^>]*>)([^<]*)(</\2>)#',
        function ($m) { return trim($m[4]) === '' && $m[3] === '' ? $m[0] : $m[1] . $m[3] . $m[5]; }, $html);
    // the menu words with their own id
    $html = preg_replace_callback('#(<(span|button|a)\b[^>]*?\sid="(' . implode('|', array_map('preg_quote', array_keys(ER_LANG_IDS))) . ')"[^>]*>)([^<]*)(</\2>)#',
        function ($m) { return $m[1] . ER_LANG_IDS[$m[3]] . $m[5]; }, $html);
    return erLangOne($html, true);
}

}
