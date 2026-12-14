<?php
/* =====================================================================
 *  sitemap.php — the list of public pages for Google and other search
 *  engines, made fresh on every visit. Served as /sitemap.xml
 *  (.htaccess) and named in robots.txt.
 *  Includes: the main pages, the 3 article lists, published articles,
 *  every artwork visitors can see (artwork.php?id=N) and every approved
 *  artist's public profile. Never drafts, hidden or suspended accounts.
 *  Tables read: artworks, users, articles, photo_consents, article_images
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/article_lib.php';
require_once __DIR__ . '/seo_lib.php';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
header('X-Robots-Tag: noindex');

$urls = [];
$add = function (string $path, ?string $when = null, string $freq = 'weekly', string $prio = '0.6') use (&$urls) {
    $urls[] = ['loc' => erAbsUrl($path), 'when' => $when ? gmdate('Y-m-d', strtotime($when)) : null, 'freq' => $freq, 'prio' => $prio];
};
foreach ([['', 'daily', '1.0'], ['marketplace.php', 'daily', '0.9'], ['explore.php', 'monthly', '0.8'],
          ['art_map.php', 'weekly', '0.6'], ['articles_list.php?type=event', 'weekly', '0.6'],
          ['articles_list.php?type=art_education', 'monthly', '0.5'], ['support.php', 'monthly', '0.4'], ['verify', 'monthly', '0.4'], ['register_artist.php', 'monthly', '0.5'],
          ['register_collector.php', 'monthly', '0.4'], ['privacy.php', 'yearly', '0.2'], ['terms.php', 'yearly', '0.2']] as [$p, $f, $pr]) {
    $add($p, null, $f, $pr);
}
/* the About page, in English and Arabic (owner, 15 Nov 2026) */
$add('register.php', null, 'monthly', '0.5');          // the Join page with its 4 cards (owner, 12 Dec 2026)
$add('register_museum.php', null, 'monthly', '0.4');   // Join as a museum (always open)
$add('about.php', null, 'yearly', '0.3');
/* Auctions only while the admin has the page switched on (gallery_lib.php erAuctionsPageOn) */
/* the Art Map's region pages and every public place's own page (owner, 13 Nov 2026) */
try {
    require_once __DIR__ . '/artmap_lib.php';
    $mapDir = erMapDirectory();
    foreach (array_unique(array_column($mapDir, 'region')) as $rg) $add('art-map/' . $rg, null, 'weekly', '0.6');
    foreach ($mapDir as $r) $add($r['url'], $r['updated_at'] ?? null, 'monthly', '0.6');
} catch (Throwable $e) {}
try { require_once __DIR__ . '/gallery_lib.php'; if (erAuctionsPageOn()) $add('auctions', null, 'weekly', '0.7'); } catch (Throwable $e) {}
/* Community and Gifts only while switched on (hidden for now, 6 Nov 2026) */
try { if (erCommunityPageOn()) $add('community.php', null, 'daily', '0.6'); if (erGiftsPageOn()) $add('gifts.php', null, 'weekly', '0.7'); if (erCommissionsPageOn()) $add('commission.php', null, 'monthly', '0.6'); if (erSpotlightsOn()) $add('articles_list.php?type=artist_spotlight', null, 'weekly', '0.6'); } catch (Throwable $e) {}
$db = getDB();
try {
    $upd = erHasColumn('artworks', 'updated_at') ? 'a.updated_at' : 'a.created_at';
    $st = $db->query("SELECT a.id, $upd AS changed FROM artworks a JOIN users u ON u.id = a.artist_id
                      WHERE a.is_approved = 1 AND a.status IN ('available','auction') AND u.is_banned = 0" . erNotDraftSql('a') . erNoTestSql('u.id') . " ORDER BY a.id DESC LIMIT 5000");
    foreach ($st as $r) $add('artwork.php?id=' . (int) $r['id'], $r['changed'], 'weekly', '0.8');
    $st = $db->query("SELECT u.id, MAX($upd) AS changed FROM users u JOIN artworks a ON a.artist_id = u.id
                      WHERE u.role = 'artist' AND u.is_approved = 1 AND u.is_banned = 0 AND a.is_approved = 1" . erNotDraftSql('a') . erNoTestSql('u.id') . " GROUP BY u.id LIMIT 5000");
    foreach ($st as $r) $add('artist_dashboard.php?id=' . (int) $r['id'], $r['changed'], 'weekly', '0.7');
} catch (Throwable $e) { error_log('sitemap artworks: ' . $e->getMessage()); }
try {
    if (erArticlesReady()) {
        $st = $db->query('SELECT a.slug, a.updated_at FROM articles a WHERE ' . erArticlePublicSql('a') . ' ORDER BY a.id DESC LIMIT 5000');
        foreach ($st as $r) $add('article.php?slug=' . rawurlencode((string) $r['slug']), $r['updated_at'], 'monthly', '0.6');
    }
} catch (Throwable $e) { error_log('sitemap articles: ' . $e->getMessage()); }

try {   // the Art Institutes page and the course pages (booking_lib.php): only while "Art Institutes and course booking" is switched on (owner, 14 / 15 Nov 2026)
    require_once __DIR__ . '/booking_lib.php';
    if (erBookingsReady() && erCoursesOn()) {
        $add('institutes.php', null, 'weekly', '0.6');
        $add('register_institute.php', null, 'monthly', '0.4');   // Join as an art institute: public only while this switch is on (owner, 12 Dec 2026)
        $st = getDB()->query("SELECT c.id, c.updated_at FROM courses c JOIN institutes i ON i.id = c.institute_id
                              WHERE c.bookable = 1 AND c.status = 'approved' AND c.is_active = 1 AND i.is_active = 1 AND (c.end_date IS NULL OR c.end_date >= CURDATE())" . erNoTestInstSql('i.id') . " ORDER BY c.id");
        foreach ($st as $r) $add('course.php?id=' . (int) $r['id'], $r['updated_at'], 'weekly', '0.6');
    }
} catch (Throwable $e) { error_log('sitemap courses: ' . $e->getMessage()); }

try {   // curated collections (made by the admin); never commissions: they are not artworks
    require_once __DIR__ . '/gallery_lib.php';
    foreach (erCollections() as $c) $add('marketplace.php?col=' . rawurlencode((string) $c['slug']), $c['updated_at'] ?? null, 'weekly', '0.6');
} catch (Throwable $e) { error_log('sitemap collections: ' . $e->getMessage()); }

/* Every page in both languages (Google readiness check, 15 Dec 2026): English is the plain address and Arabic the same
   address with lang=ar, exactly as each page names itself (seo_lib.php erSeo); each entry lists both versions */
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
$x = fn(string $s) => htmlspecialchars($s, ENT_XML1, 'UTF-8');
foreach ($urls as $u) {
    $en = $u['loc']; $ar = $en . (strpos($en, '?') === false ? '?' : '&') . 'lang=ar';
    $alt = '<xhtml:link rel="alternate" hreflang="en" href="' . $x($en) . '"/><xhtml:link rel="alternate" hreflang="ar" href="' . $x($ar) . '"/><xhtml:link rel="alternate" hreflang="x-default" href="' . $x($en) . '"/>';
    foreach ([$en, $ar] as $loc) {
        echo '  <url><loc>' . $x($loc) . '</loc>' . $alt
           . ($u['when'] ? '<lastmod>' . $u['when'] . '</lastmod>' : '')
           . '<changefreq>' . $u['freq'] . '</changefreq><priority>' . $u['prio'] . "</priority></url>\n";
    }
}
echo "</urlset>\n";
