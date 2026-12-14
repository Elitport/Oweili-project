<?php
require_once __DIR__ . '/studio_lib.php';   // the studio photo behind the page
/* =====================================================================
 *  art_map.php: Art Map («خريطة الفن», owner, 12 Nov 2026). Replaces Art
 *  Institutes in the top menu (same place); institutes.php and training.php
 *  send old links here (Institutes tab).
 *  Tabs: All (the default since 12 Nov 2026, owner: museums, galleries and
 *  institutes together), Museums, Art Galleries and Institutes (published places from
 *  the art_places table; the Institutes tab also shows the older institutes
 *  directory unchanged: cards, courses and the hidden "Upcoming Workshops").
 *  A filter by the 13 regions (?region=riyadh …; old ?city= links still work).
 *  Each place shows, when they exist: a free-licence photo with its credit (or
 *  a neat placeholder), name, city, short text, address, phone, official
 *  website, Instagram and Google Maps. Sources and confidence: admin only.
 *  Tables: art_places, institutes, courses
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; erPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/article_lib.php';
require_once __DIR__ . '/artmap_lib.php';

$tab = (string) ($_GET['tab'] ?? 'all');
if (!in_array($tab, ['all', 'museums', 'galleries', 'institutes'], true)) $tab = 'all';   // "All" opens by default (owner, 12 Nov 2026)
$region = (string) ($_GET['region'] ?? '');
if ($region === '' && isset($_GET['city'])) $region = erMapRegionKey((string) $_GET['city']) ?: ['abha' => 'asir', 'alula' => 'madinah', 'jeddah' => 'makkah'][(string) $_GET['city']] ?? '';   // links from before the regions
if (!isset(ER_MAP_REGIONS[$region])) $region = '';
$city = $region;   // the filter value, kept under its old name below
$kind = ['galleries' => 'gallery', 'institutes' => 'institute'][$tab] ?? 'museum';

$places = []; $institutes = []; $courses = [];
try { $places = $tab === 'all' ? erArtPlacesAllPublished($region) : erArtPlacesPublished($kind, $region); } catch (Throwable $e) { $places = []; }
if ($tab === 'institutes' || $tab === 'all') {
    try {
        $db = getDB();
        $activeCourse = 'c.is_active = 1 AND (c.end_date IS NULL OR c.end_date >= CURDATE()) AND ' . erBookableCourseSql();   // bookable courses only when approved and switched on (14 Nov 2026)
        $institutes = $db->query("SELECT i.id, i.name_en, i.name_ar, i.city_en, i.city_ar, i.description_en, i.description_ar,
                       i.logo_path, i.contact_email, i.contact_phone, i.website_url," . (erHasColumn('institutes', 'lat') ? ' i.lat, i.lng,' : '') . "
                       (SELECT COUNT(*) FROM courses c WHERE c.institute_id = i.id AND $activeCourse) AS course_count
                FROM institutes i WHERE i.is_active = 1 AND " . erSignupInstSql('i.') . " ORDER BY course_count DESC, i.name_en")->fetchAll();
        if ($city !== '') $institutes = array_values(array_filter($institutes, fn($i) => erMapRegionKey((string) ($i['city_en'] ?: $i['city_ar'])) === $city));
        $ids = array_map('intval', array_column($institutes, 'id'));
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $db->prepare("SELECT c.* FROM courses c WHERE c.institute_id IN ($in) AND $activeCourse
                                ORDER BY (c.start_date IS NULL), c.start_date, c.id");
            $st->execute($ids);
            foreach ($st->fetchAll() as $c) $courses[(int) $c['institute_id']][] = $c;
        }
    } catch (Throwable $e) {
        $institutes = $courses = [];   // tables not created yet: the friendly empty message is shown
    }
}

/* Contact link for "Register Interest": email first, then phone, then website (as on the old Art Institutes page) */
function instContact(array $i, string $courseTitle): string {
    $mail = trim((string) $i['contact_email']);
    if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        return 'mailto:' . $mail . '?subject=' . rawurlencode('Course interest via ERTSSAM: ' . $courseTitle);
    }
    $tel = preg_replace('/[^0-9+]/', '', (string) $i['contact_phone']);
    if (strlen($tel) >= 7) return 'tel:' . $tel;
    $web = trim((string) $i['website_url']);
    if (preg_match('#^https?://#i', $web) && filter_var($web, FILTER_VALIDATE_URL)) return $web;
    return '';
}
/* Search by place name or city (owner, 13 Nov 2026): ?q=…, in English or Arabic, kept with the tabs and the region */
$sq = trim(preg_replace('/\s+/u', ' ', mb_substr((string) ($_GET['q'] ?? ''), 0, 60)));
/* "Free entry only" (owner, 27 Nov 2026): museums and galleries the team marked free; not on the Institutes tab */
$free = !empty($_GET['free']) && $tab !== 'institutes' && erEntryReady();
if ($free) { $places = array_values(array_filter($places, fn($p) => erPlaceEntry($p) === 'free')); $institutes = []; }
if ($sq !== '') {
    $fold = fn(string $t): string => mb_strtolower(strtr($t, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', '-' => ' ', '’' => "'"]));
    $want = $fold($sq);
    $hit  = fn(array $r, array $cols): bool => (bool) array_filter($cols, fn($c) => $fold((string) ($r[$c] ?? '')) !== '' && mb_strpos($fold((string) ($r[$c] ?? '')), $want) !== false);
    $places     = array_values(array_filter($places, fn($p) => $hit($p, ['name_en', 'name_ar', 'city_en', 'city_ar'])));
    $institutes = array_values(array_filter($institutes, fn($i) => $hit($i, ['name_en', 'name_ar', 'city_en', 'city_ar'])));
}
/* the demo free museum (owner, 27 Nov 2026): demo_lib.php, never in the database, the sitemap or the map pins */
require_once __DIR__ . '/demo_lib.php';
if (erDemoOn() && in_array($tab, ['all', 'museums'], true) && ($region === '' || $region === 'riyadh')) {
    $dp = erDemoPlace();
    if ($sq === '' || array_filter(['name_en', 'name_ar', 'city_en', 'city_ar'], fn($k) => mb_stripos((string) $dp[$k], $sq) !== false)) array_unshift($places, $dp);
}
$q = fn(string $t, string $c, ?string $s = null, ?bool $fr = null) => 'art_map.php' . (($qs = http_build_query(array_filter(['tab' => $t === 'all' ? '' : $t, 'region' => $c, 'q' => $s ?? $sq, 'free' => ($fr ?? $free) && $t !== 'institutes' ? '1' : '']))) !== '' ? '?' . $qs : '');
$PIN = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>';
$n = count($institutes) + count($places);
/* the All tab: museums and galleries first, then the institutes (the older list, then the newer places) */
$placesFirst = $tab === 'all' ? array_values(array_filter($places, fn($p) => $p['kind'] !== 'institute')) : [];
$placesLast  = $tab === 'all' ? array_values(array_filter($places, fn($p) => $p['kind'] === 'institute')) : $places;
/* the All tab shows a place once: an older-list institute with the same name as a museum or gallery is left out there
   (Hayy Jameel shows as a gallery; it stays on the Institutes tab; owner, 12 Nov 2026) */
if ($tab === 'all' && $institutes) {
    $mapBase = fn(string $s) => mb_strtolower(trim(preg_replace('/\s*\(.*\)\s*$/u', '', $s)));
    $seen = array_flip(array_map(fn($p) => $mapBase((string) $p['name_en']), $placesFirst));
    $institutes = array_values(array_filter($institutes, fn($i) => !isset($seen[$mapBase((string) $i['name_en'])])));
    $n = count($institutes) + count($places);
}
/* places with a real photo first, in every tab, then the others in their usual order (owner, 13 Nov 2026) */
$hasPhoto = fn(array $p) => erPlacePhotoBase($p) !== '';
$placesPhoto = array_values(array_filter($tab === 'all' ? array_merge($placesFirst, $placesLast) : $places, $hasPhoto));
$placesFirst = array_values(array_filter($placesFirst, fn($p) => !$hasPhoto($p)));
$placesLast  = array_values(array_filter($placesLast, fn($p) => !$hasPhoto($p)));
$places      = array_merge($placesPhoto, array_values(array_filter($places, fn($p) => !$hasPhoto($p))));
/* The map's pins (owner, 14 Nov 2026): every place shown in the cards below that has saved coordinates */
require_once __DIR__ . '/lang_lib.php';
$mapPins = [];
$mapPin = function (array $r, string $src) use (&$mapPins): void {
    $la = $r['lat'] ?? null; $lo = $r['lng'] ?? null;
    if ($la === null || $lo === null || $la === '' || $lo === '' || (float) $la == 0.0) return;
    $u = erMapPlaceUrl($src, (int) $r['id']);
    $mapPins[] = ['lat' => round((float) $la, 6), 'lng' => round((float) $lo, 6),
                  'name' => erIsAr() ? (string) ($r['name_ar'] ?: $r['name_en']) : (string) $r['name_en'],
                  'city' => erIsAr() ? (string) ($r['city_ar'] ?: $r['city_en']) : (string) $r['city_en'],
                  'url' => $u !== '' ? erBase() . $u : ''];
};
foreach ($places as $p) $mapPin($p, 'p');
foreach ($institutes as $i) $mapPin($i, 'i');
/* One place card (art_places row): photo or placeholder, name, city, kind, text, address, phone, buttons. Empty fields are left out */
$placeCard = function (array $p) use ($PIN): string {
    $K = ER_MAP_KINDS[$p['kind']] ?? ER_MAP_KINDS['museum'];
    $nEn = (string) $p['name_en']; $nAr = (string) ($p['name_ar'] ?: $nEn);
    $cEn = (string) $p['city_en']; $cAr = (string) ($p['city_ar'] ?: $cEn);
    $ph = erPlacePhotoBase($p);
    $h = '<article class="card i-card m-card' . ($ph === '' ? ' m-nophoto' : '') . ' reveal">';
    if ($ph !== '') {
        $h .= '<figure class="m-photo">' . erPlacePicture($ph, $nEn . ' · ' . $nAr)
            . ((string) $p['photo_credit'] !== '' ? '<figcaption>' . erBi('Photo: ', 'الصورة: ') . ((string) $p['photo_page'] !== '' && erMapUrl((string) $p['photo_page']) !== '' ? '<a href="' . e((string) $p['photo_page']) . '" target="_blank" rel="noopener nofollow">' . erPhotoCreditBi((string) $p['photo_credit']) . '</a>' : erPhotoCreditBi((string) $p['photo_credit'])) . '</figcaption>' : '') . '</figure>';
    } else {
        /* no real photo: a compact soft band in the region's own tint, with an outline icon of the kind and the city (owner, 13 Nov 2026) */
        $rg = isset(ER_MAP_REGIONS[(string) $p['region']]) ? (string) $p['region'] : 'none';
        $h .= '<div class="m-band r-' . e($rg) . '"><svg viewBox="0 0 24 24" aria-hidden="true">' . erMapKindIcon((string) $p['kind']) . '</svg>'
            . ($cEn !== '' ? '<span>' . erBi($cEn, $cAr) . '</span>' : '') . '</div>';
    }
    $url = !empty($p['demo']) ? '' : erMapPlaceUrl('p', (int) $p['id']);   // the place's own page (owner, 13 Nov 2026); the demo place has none
    $h .= '<div><h2 class="i-name">' . ($url !== '' ? '<a class="m-name" href="' . e(erBase() . $url) . '">' . erBi($nEn, $nAr) . '</a>' : erBi($nEn, $nAr)) . '</h2>' . ($cEn !== '' ? '<div class="i-city">' . $PIN . erBi($cEn, $cAr) . '</div>' : '') . '</div>';
    $isDemo = !empty($p['demo']);
    $h .= '<div class="m-tagrow"><span class="m-kind">' . erBi($K[2], $K[3]) . '</span>' . (erPlaceEntry($p) === 'free' ? erFreeBadge() : '') . ($isDemo ? erDemoBadge() : '') . '</div>';
    if (trim((string) $p['desc_en']) !== '' || trim((string) $p['desc_ar']) !== '') $h .= '<p class="i-desc">' . erBi((string) ($p['desc_en'] ?: $p['desc_ar']), (string) ($p['desc_ar'] ?: $p['desc_en'])) . '</p>';
    $info = '';
    if (trim((string) $p['address']) !== '') $info .= '<li><span class="m-lbl">' . erBi('Address', 'العنوان') . '</span> <bdi>' . erBi((string) $p['address'], erPlaceAddressAr($p)) . '</bdi></li>';
    if (($tel = erTelHref((string) $p['phone'])) !== '') $info .= '<li><span class="m-lbl">' . erBi('Phone', 'الهاتف') . '</span> <a href="' . e($tel) . '" dir="ltr">' . e((string) $p['phone']) . '</a></li>';
    if ($info !== '') $h .= '<ul class="m-info">' . $info . '</ul>';
    if ($isDemo) return $h . '</article>';   // the demo place: no buttons, no tickets, no "Is this your place?"
    $h .= erMapActs(erMapUrl((string) $p['website']), erMapsLink($nEn, $cEn, (string) $p['maps_url']), $nEn, erInstaUrl((string) $p['instagram']), $p['kind'] === 'institute' ? erInstCoursesUrl('p', (int) $p['id']) : '');
    if (is_file(__DIR__ . '/booking_lib.php')) { require_once __DIR__ . '/booking_lib.php'; $tb = erTicketButton($p); if ($tb !== '') $h .= '<div class="m-acts">' . $tb . '</div>'; }   // museums: Buy ticket / Official tickets, only once switched on (14 Nov 2026)
    $h .= erMapClaimLink('p=' . (int) $p['id'], true);
    return $h . '</article>';
};
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?> data-title-en="Art Map · ERTSSAM" data-title-ar="وجهات الفن · ارتسام">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => 'Art Map', 'ar' => 'وجهات الفن', 'desc_en' => 'Museums, art galleries and art institutes across Saudi Arabia, in one place', 'desc_ar' => 'المتاحف والمعارض الفنية والمعاهد الفنية في السعودية، في مكان واحد', 'path' => 'art_map.php']); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/nav.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/discover.css') ?>">
<script>document.documentElement.classList.add('js')</script><script defer src="<?= erAsset('assets/js/discover.js') ?>"></script>
<?php if ($mapPins): /* the free OpenStreetMap map (owner, 14 Nov 2026) */ ?><link rel="stylesheet" href="<?= erAsset('assets/vendor/leaflet/leaflet.css') ?>"><script defer src="<?= erAsset('assets/vendor/leaflet/leaflet.js') ?>"></script><script defer src="<?= erAsset('assets/js/art_map_pins.js') ?>"></script><?php endif; ?>
<style>
/* Art Map — layout only; type, colors, buttons and cards come from ertssam.css */
.m-tabs{display:flex;flex-wrap:wrap;justify-content:center;gap:var(--space-xs);margin:0 0 var(--space-md);}
.m-tab{display:inline-flex;align-items:center;min-height:44px;padding:0 20px;border-radius:var(--radius-pill);border:1px solid var(--studio-glass-edge);
  background:var(--studio-glass);-webkit-backdrop-filter:blur(10px);backdrop-filter:blur(10px);color:var(--color-dark);font-size:14px;font-weight:700;text-decoration:none;
  transition:background var(--ease),color var(--ease),border-color var(--ease);}
.m-tab:hover{border-color:var(--color-primary);}
.m-tab[aria-current="page"]{background:var(--color-dark);border-color:var(--color-dark);color:var(--color-on-dark);}
.m-tab:focus-visible{outline:2px solid var(--color-accent);outline-offset:2px;}
.filter{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:var(--space-sm);width:fit-content;max-width:100%;margin:0 auto var(--space-lg);padding:10px 16px;
  border-radius:var(--radius-card);background:var(--studio-glass);-webkit-backdrop-filter:blur(14px);backdrop-filter:blur(14px);border:1px solid var(--studio-glass-edge);}
.filter label{font-size:var(--fs-label);font-weight:700;color:var(--color-dark);}
.filter select{min-width:240px;width:auto;cursor:pointer;}
/* tabs and the Region filter on one row (owner, 12 Nov 2026); on phones as short as possible */
.m-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:var(--space-xs) var(--space-sm);margin:0 auto var(--space-lg);}
.m-bar .m-tabs,.m-bar .filter{margin:0;}
.m-bar .filter{padding:4px 6px 4px 14px;gap:var(--space-xs);flex-wrap:nowrap;}
[dir="rtl"] .m-bar .filter{padding:4px 14px 4px 6px;}
.m-bar .filter select{min-width:190px;min-height:36px;height:36px;padding-top:0;padding-bottom:0;}
/* search a place or city, in the same frosted filter (owner, 13 Nov 2026) */
.m-search{position:relative;display:inline-flex;align-items:center;}
.m-bar .sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;}
.m-bar .filter .m-search input{width:210px;min-height:36px;height:36px;padding:0 40px 0 14px;}
[dir="rtl"] .m-bar .filter .m-search input{padding:0 14px 0 40px;}
.m-search button{position:absolute;inset-inline-end:2px;top:50%;transform:translateY(-50%);width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;border:0;background:none;color:var(--color-dark);cursor:pointer;border-radius:var(--radius-pill);}
.m-search button:hover{color:var(--color-primary-dark);}
.m-search button:focus-visible{outline:2px solid var(--color-accent);outline-offset:1px;}
.m-search svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;}
.result-count{text-align:center;font-size:var(--fs-caption);color:var(--color-dark);width:fit-content;margin:calc(-1 * var(--space-sm)) auto var(--space-md);padding:6px 16px;border-radius:var(--radius-card);background:var(--studio-glass);}
.i-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:var(--space-md);align-items:start;}
.i-card{display:flex;flex-direction:column;gap:var(--space-sm);}
.i-top{display:flex;gap:var(--space-sm);align-items:center;}
.i-logo{width:64px;height:64px;flex-shrink:0;border-radius:var(--radius-card);overflow:hidden;background:var(--color-surface);border:1px solid var(--color-border);display:flex;align-items:center;justify-content:center;}
.i-logo img{width:100%;height:100%;object-fit:contain;}
.i-logo svg{width:30px;height:30px;stroke:var(--color-institute);fill:none;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round;}
.i-logo.none{background:rgba(var(--rgb-neutral),0.07);border-color:rgba(var(--rgb-neutral),0.18);}
.i-name{font-size:var(--fs-subtitle);line-height:1.35;margin:0;}
.i-city{display:flex;align-items:center;gap:4px;font-size:var(--fs-caption);color:var(--color-body);margin-top:2px;}
.i-city svg{width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;}
.i-desc{margin:0;}
.i-count{align-self:flex-start;padding:2px 10px;border-radius:var(--radius-pill);font-size:var(--fs-min);font-weight:700;color:var(--color-accent-dark);background:rgba(var(--rgb-accent),0.08);border:1px solid rgba(var(--rgb-accent),0.2);}
.m-tagrow{display:flex;flex-wrap:wrap;align-items:center;gap:6px;}   /* the kind, the "Free entry" and Demo badges (owner, 27 Nov 2026) */
.m-free{display:inline-flex;align-items:center;gap:6px;font-size:var(--fs-caption);font-weight:700;color:var(--color-dark);cursor:pointer;white-space:nowrap;min-height:36px;}
.m-free input{width:18px;height:18px;margin:0;accent-color:var(--color-accent);}
.m-kind{align-self:flex-start;padding:2px 10px;border-radius:var(--radius-pill);font-size:var(--fs-min);font-weight:700;color:var(--color-dark);background:var(--color-tint-pink);border:1px solid rgba(var(--rgb-primary),0.35);}
.m-acts{display:flex;flex-wrap:wrap;gap:var(--space-xs);margin-top:auto;}
.m-acts .btn{gap:6px;flex:1 1 auto;justify-content:center;}
.m-acts svg{width:15px;height:15px;stroke:currentColor;fill:none;stroke-width:2;}
.m-card{height:100%;}
.m-photo{margin:calc(-1 * var(--space-md)) calc(-1 * var(--space-md)) 0;border-radius:var(--radius-card) var(--radius-card) 0 0;overflow:hidden;background:var(--color-surface);}
.m-photo img{display:block;width:100%;aspect-ratio:16/10;height:auto;object-fit:cover;}
.m-photo figcaption{font-size:12px;line-height:1.4;color:var(--color-body);padding:6px var(--space-md) 0;}
.m-photo figcaption a{color:inherit;}
.m-grp .m-photo figcaption{min-height:calc(6px + 2.8em);}   /* one- and two-line credits keep the names in a row level (owner, 13 Nov 2026) */
/* places without a real photo: a compact band in a soft tint of their region (13 tints, one per region; owner, 13 Nov 2026) */
.m-band{--rh:350;--rs:45%;display:flex;align-items:center;gap:10px;min-height:56px;margin:calc(-1 * var(--space-md)) calc(-1 * var(--space-md)) 0;padding:10px var(--space-md);
  border-radius:var(--radius-card) var(--radius-card) 0 0;background:linear-gradient(120deg,hsl(var(--rh) var(--rs) 91%),hsl(calc(var(--rh) + 18) var(--rs) 95%));
  border-bottom:1px solid hsl(var(--rh) var(--rs) 84%);color:var(--color-dark);font-size:var(--fs-caption);font-weight:700;}
.m-band svg{width:26px;height:26px;flex-shrink:0;stroke:currentColor;fill:none;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round;opacity:.8;}
html.dark-mode .m-band{background:linear-gradient(120deg,hsl(var(--rh) 28% 22%),hsl(calc(var(--rh) + 18) 24% 18%));border-bottom-color:hsl(var(--rh) 24% 30%);}
.m-band.r-riyadh{--rh:356;}.m-band.r-makkah{--rh:218;--rs:32%;}.m-band.r-eastern{--rh:205;--rs:28%;}.m-band.r-madinah{--rh:32;--rs:42%;}
.m-band.r-qassim{--rh:265;--rs:22%;}.m-band.r-hail{--rh:150;--rs:20%;}.m-band.r-tabuk{--rh:330;--rs:32%;}.m-band.r-jouf{--rh:45;--rs:24%;}
.m-band.r-northern{--rh:195;--rs:34%;}.m-band.r-asir{--rh:15;--rs:52%;}.m-band.r-jazan{--rh:175;--rs:28%;}.m-band.r-najran{--rh:5;--rs:30%;}
.m-band.r-baha{--rh:95;--rs:18%;}.m-band.r-none{--rh:210;--rs:12%;}
.m-name{color:inherit;text-decoration:none;}
.m-name:hover,.m-name:focus-visible{text-decoration:underline;text-underline-offset:3px;}
.m-claim{align-self:flex-start;font-size:var(--fs-caption);color:var(--color-body);text-decoration:underline;text-underline-offset:3px;padding:4px 0;}
.m-claim:hover{color:var(--color-dark);}
.m-info{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:4px;font-size:var(--fs-caption);color:var(--color-body);}
.m-info a{color:var(--color-dark);}
.m-lbl{font-weight:700;color:var(--color-dark);}
details.i-courses{border-top:1px solid var(--color-border);padding-top:var(--space-sm);}
details.i-courses > summary{list-style:none;user-select:none;}
details.i-courses > summary::-webkit-details-marker{display:none;}
details.i-courses > summary svg{width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2.4;transition:transform var(--ease);}
details.i-courses[open] > summary svg{transform:rotate(180deg);}
.when-open{display:none;}
details[open] .when-open{display:inline;}
details[open] .when-closed{display:none;}
.c-list{display:flex;flex-direction:column;gap:var(--space-xs);margin-top:var(--space-sm);}
.c-item{padding:var(--space-sm);border-radius:12px;background:var(--color-surface);border:1px solid var(--color-border);}
.c-item:nth-child(even){background:var(--color-surface-2);}
.c-title{font-size:var(--fs-body);font-weight:700;color:var(--color-dark);line-height:1.4;}
.c-meta{display:flex;flex-wrap:wrap;gap:4px var(--space-sm);margin:6px 0 var(--space-sm);font-size:var(--fs-caption);color:var(--color-body);}
.c-meta b{color:var(--color-dark);}
.c-none{margin-top:var(--space-sm);}
.ws{margin:0 0 var(--space-2xl);}
.ws-head{text-align:center;margin:0 auto var(--space-lg);max-width:640px;}
.ws-head h2{font-size:var(--fs-section);margin:0 0 var(--space-xs);}
.ws-head p{margin:0;color:var(--color-body);}
.ws-grid{align-items:stretch;}
.ws-card{height:100%;}
.ws-icon{background:var(--color-tint-pink);border-color:rgba(var(--rgb-primary),0.3);}
.ws-icon svg{stroke:var(--color-dark);}
.ws-tag{font-size:var(--fs-min);font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:var(--color-body);}
[dir="rtl"] .ws-tag{letter-spacing:0;font-size:13px;}
.ws-soon{align-self:flex-start;padding:2px 10px;border-radius:var(--radius-pill);font-size:var(--fs-min);font-weight:700;color:var(--color-dark);background:var(--color-tint-pink);border:1px solid rgba(var(--rgb-primary),0.35);}
.ws-card .btn{margin-top:auto;align-self:flex-start;}
.m-grid{align-items:stretch;}
/* even rows: every card in a row has the same height, buttons at the bottom, a short last row in the middle (owner, 13 Nov 2026) */
.m-grp{display:flex;flex-wrap:wrap;justify-content:center;align-items:stretch;}
.m-grp + .m-grp{margin-top:var(--space-md);}
.m-old > .i-card > .i-top{align-items:flex-start;}   /* the name starts level with the logo's top, the same in every card of the row */
.m-grp > .i-card{flex:0 1 calc((100% - 2 * var(--space-md)) / 3);min-width:0;height:auto;}
@media (max-width:1024px){.m-grp > .i-card{flex-basis:calc((100% - var(--space-md)) / 2);}}
@media (max-width:640px){.m-grp > .i-card{flex-basis:100%;}}
html.dark-mode .er-backdrop ~ * .i-card{background:var(--color-card);}
@media (max-width:1024px){.i-grid{grid-template-columns:repeat(2,1fr);}}
/* phones: one slim row (the tabs scroll sideways) + Filter; the filters open in a sheet (owner, 29 Nov 2026) */
.m-fbtn,.m-sh,.m-bar .filter .m-shgo{display:none;}
.m-hide{display:none !important;}
.m-morewrap{display:flex;justify-content:center;margin:var(--space-lg) 0 0;}
.m-morewrap[hidden]{display:none;}
.m-bar .m-top{position:static;width:44px;height:44px;flex:0 0 auto;box-shadow:none;}
.m-bar .m-top[hidden]{display:none;}
@media (max-width:640px){.m-bar .m-top{order:3;}}
.m-scrim{position:fixed;inset:0;z-index:1500;background:rgba(var(--rgb-shadow),.38);}
.m-scrim[hidden]{display:none;}
html.m-lock{overflow:hidden;}
@media (max-width:640px){
  html body:not(.cert-page):not(.label-page) .d-wrap > .m-bar#results{flex-wrap:nowrap;justify-content:flex-start;gap:6px;padding:6px;}
  html body:not(.cert-page):not(.label-page) .d-wrap > .m-bar .m-tabs{flex:1 1 auto;min-width:0;flex-wrap:nowrap;justify-content:flex-start;overflow-x:auto;scrollbar-width:none;-webkit-overflow-scrolling:touch;padding:0;gap:2px;}
  .m-bar .m-tabs::-webkit-scrollbar{display:none;}
  .m-bar .m-tab{flex:0 0 auto;white-space:nowrap;}
  .m-fbtn{display:inline-flex;align-items:center;gap:6px;flex:0 0 auto;min-height:44px;padding:0 14px;border-radius:var(--radius-pill);border:1px solid var(--calm-line);background:var(--color-surface);color:var(--color-dark);font:inherit;font-size:14px;font-weight:700;cursor:pointer;}
  .m-fbtn svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;}
  .m-fbtn:focus-visible{outline:2px solid var(--color-accent);outline-offset:2px;}
  .m-fn{display:inline-grid;place-items:center;min-width:20px;height:20px;padding:0 5px;border-radius:999px;background:var(--color-dark);color:var(--color-on-dark);font-size:12px;}
  html body:not(.cert-page):not(.label-page) .d-wrap > .m-bar .filter#m-filter{display:none;position:fixed;z-index:1501;left:0;right:0;bottom:0;top:auto;width:auto;max-width:none;max-height:88vh;max-height:88dvh;overflow-y:auto;flex-direction:column;align-items:stretch;flex-wrap:nowrap;gap:14px;margin:0;padding:18px 18px calc(18px + env(safe-area-inset-bottom)) !important;border-radius:20px 20px 0 0;background:var(--color-menu,#fff) !important;box-shadow:0 -10px 40px rgba(var(--rgb-shadow),.25) !important;}
  html body:not(.cert-page):not(.label-page) .d-wrap > .m-bar.m-open .filter#m-filter{display:flex;}
  html body:not(.cert-page):not(.label-page) .d-wrap > .m-bar#results.m-open{z-index:1501 !important;}
  .m-bar .filter .m-sh{display:flex;align-items:center;justify-content:space-between;font-size:18px;color:var(--color-dark);}
  .m-shx{width:44px;height:44px;display:grid;place-items:center;border:0;background:none;color:var(--color-dark);cursor:pointer;border-radius:50%;}
  .m-shx svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;}
  .m-shx:focus-visible{outline:2px solid var(--color-accent);}
  .m-bar .filter#m-filter select,.m-bar .filter#m-filter .m-search,.m-bar .filter#m-filter .m-search input{width:100%;min-width:0;height:48px;min-height:48px;}
  .m-bar .filter .m-free{min-height:44px;}
  .m-bar .filter .m-shgo{display:inline-flex;justify-content:center;width:100%;}
}
@media (max-width:640px){.m-bar .filter{flex-wrap:wrap;justify-content:center;}.m-bar .filter .m-search{flex:1 1 100%;}.m-bar .filter .m-search input{width:100%;}.i-grid{grid-template-columns:1fr;}.filter select{min-width:0;flex:1 1 180px;}.m-tab{padding:0 14px;}.m-bar .filter select{min-width:0;flex:1 1 auto;}}
</style>
<style>
/* the map above the cards (owner, 14 Nov 2026): short on phones so the cards still show soon */
.m-mapnote{text-align:center;font-size:14px;color:var(--color-body);margin:calc(-1 * var(--space-md)) auto var(--space-lg);}
.m-tab .t-s{display:none;}
@media (max-width:768px){
  .m-mapnote{margin-top:calc(-1 * var(--space-sm));}
  .m-tab .t-l{display:none;}.m-tab .t-s{display:inline;}   /* phones: short tab names, so the chosen tab fits (owner, 15 Dec 2026) */
  html body:not(.cert-page):not(.label-page) .d-wrap > .m-bar .m-tabs{-webkit-mask-image:linear-gradient(to right,#000 calc(100% - 28px),transparent);mask-image:linear-gradient(to right,#000 calc(100% - 28px),transparent);padding-inline-end:24px;}
  html[dir="rtl"] body:not(.cert-page):not(.label-page) .d-wrap > .m-bar .m-tabs{-webkit-mask-image:linear-gradient(to left,#000 calc(100% - 28px),transparent);mask-image:linear-gradient(to left,#000 calc(100% - 28px),transparent);}
  /* phone cards: the photo credit goes to the end of the card, so the name comes right after the photo */
  .m-grp .m-photo{display:contents;}
  .m-grp .m-photo > picture{display:block;margin:calc(-1 * var(--space-md)) calc(-1 * var(--space-md)) 0;border-radius:var(--radius-card) var(--radius-card) 0 0;overflow:hidden;}
  .m-grp .m-photo > figcaption{order:9;min-height:0;padding:4px 0 0;}
  .m-map .leaflet-control-zoom a{width:44px;height:44px;line-height:44px;}   /* map zoom: a 44 px tap area */
}
.m-grp{justify-content:flex-start !important;}   /* a short row starts at the reading side, like the Gallery (owner, 15 Dec 2026) */
.m-map{height:420px;padding:0;overflow:hidden;margin:0 auto var(--space-lg);max-width:1200px;border-radius:16px;z-index:0;}
.m-map .leaflet-container{font-family:var(--font-sans);}
.m-pop strong{display:block;font-size:15px;color:#23314A;margin-bottom:2px;}
.m-pop div{font-size:13px;color:#4A5568;margin-bottom:6px;}
.m-pop a{font-size:14px;font-weight:700;color:#0047ab;}
.m-map .leaflet-control-attribution{font-size:12px;}
/* dark mode: the map credit stays readable on its own light strip (owner, 11 Dec 2026) */
html.dark-mode .m-map .leaflet-control-attribution{background:rgba(255,255,255,.92);color:#2B1F1C;}
html.dark-mode .m-map .leaflet-control-attribution a{color:#005f86;}
/* phones: pins in the same place join into one numbered circle (owner, 11 Dec 2026) */
.m-cluster{background:none;border:0;display:grid;place-items:center;}
.m-cluster span{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:var(--color-primary);border:2px solid var(--color-accent);color:#2B1F1C;font-weight:700;font-size:14px;box-shadow:0 2px 6px rgba(0,0,0,.25);}
.m-pop-list{display:flex;flex-direction:column;gap:2px;max-height:220px;overflow:auto;}
.m-pop-list a,.m-pop-list strong{display:block;padding:10px 4px;min-height:44px;box-sizing:border-box;}
@media (max-width:768px){.m-map{height:220px;margin-bottom:var(--space-md);}}
</style>
</head>
<body class="er bx">
<?= erStudioBackdrop('easels-corridor') /* the owner's photo of paintings on easels in a bright corridor (12 Nov 2026) */ ?>
<div class="bg-wrap" aria-hidden="true"></div>
<div class="veil" aria-hidden="true"></div>

<?php include __DIR__ . '/nav.php'; ?>

<main>
  <div class="d-wrap">
    <header class="d-head reveal">
      <h1><?= erBi('Art Map', 'وجهات الفن') ?></h1>
      <p><?= erBi('Museums, art galleries and art institutes across Saudi Arabia, in one place', 'المتاحف والمعارض الفنية والمعاهد الفنية في السعودية، في مكان واحد') ?></p>
    </header>

    <div class="m-bar" id="results">
    <nav class="m-tabs" aria-label="Art Map · خريطة الفن"><?php /* #results: a tab keeps the visitor at the list (owner, 12 Dec 2026) */ ?>
      <a class="m-tab" href="<?= e($q('all', $city)) ?>#results"<?= $tab === 'all' ? ' aria-current="page"' : '' ?>><?= erBi('All', 'الكل') ?></a>
      <a class="m-tab" href="<?= e($q('museums', $city)) ?>#results"<?= $tab === 'museums' ? ' aria-current="page"' : '' ?>><?= erBi('Museums', 'المتاحف') ?></a>
      <a class="m-tab" href="<?= e($q('galleries', $city)) ?>#results"<?= $tab === 'galleries' ? ' aria-current="page"' : '' ?>><span class="t-l"><?= erBi('Art Galleries', 'المعارض الفنية') ?></span><span class="t-s"><?= erBi('Galleries', 'المعارض') ?></span></a>
      <a class="m-tab" href="<?= e($q('institutes', $city)) ?>#results"<?= $tab === 'institutes' ? ' aria-current="page"' : '' ?>><?= erBi('Institutes', 'المعاهد') ?></a>
    </nav>

    <?php /* back to top, phones and iPads (owner, 20 Nov 2026); since 29 Nov 2026 it sits in this bar, so it never covers a card */ ?>
    <button type="button" class="m-top" id="m-top" hidden aria-label="<?= e(erIsAr() ? 'إلى الأعلى' : 'Back to top') ?>" title="<?= e(erIsAr() ? 'إلى الأعلى' : 'Back to top') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg></button>
    <?php $mfOn = ($city !== '' ? 1 : 0) + ($sq !== '' ? 1 : 0) + ($free ? 1 : 0); /* phones: one slim row, the filters in a sheet (owner, 29 Nov 2026) */ ?>
    <button type="button" class="m-fbtn" id="m-fbtn" aria-controls="m-filter" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg><?= erBi('Filter', 'تصفية') ?><?php if ($mfOn): ?><span class="m-fn"><?= $mfOn ?></span><?php endif; ?></button>
    <form class="filter" id="m-filter" method="get" action="art_map.php#results">
      <div class="m-sh"><strong><?= erBi('Filter', 'تصفية') ?></strong><button type="button" class="m-shx" id="m-shx" aria-label="<?= e(erIsAr() ? 'إغلاق' : 'Close') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>
      <?php if ($tab !== 'all'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
      <label for="region"><?= erBi('Region', 'المنطقة') ?></label>
      <select class="input" id="region" name="region" onchange="if(!window.erMapSheet)this.form.submit()">
        <option value="" class="nav-i18n" data-en="All regions" data-ar="كل المناطق">All regions</option>
        <?php foreach (ER_MAP_REGIONS as $k => $c): ?>
          <option value="<?= e($k) ?>" class="nav-i18n" data-en="<?= e($c[0]) ?>" data-ar="<?= e($c[1]) ?>"<?= $k === $city ? ' selected' : '' ?>><?= e($c[0]) ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="btn btn-secondary" type="submit"><?= erBi('Show', 'عرض') ?></button></noscript>
      <span class="m-search">
        <label class="sr-only" for="m-q"><?= erBi('Search a place or city', 'ابحث عن مكان أو مدينة') ?></label>
        <input class="input" id="m-q" type="search" name="q" maxlength="60" value="<?= e($sq) ?>" autocomplete="off" enterkeyhint="search"
               placeholder="<?= e(erIsAr() ? 'مكان أو مدينة' : 'Place or city') ?>">
        <button type="submit" aria-label="<?= e(erIsAr() ? 'ابحث' : 'Search') ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg></button>
      </span>
      <?php if ($tab !== 'institutes' && erEntryReady()): ?><label class="m-free"><input type="checkbox" name="free" value="1"<?= $free ? ' checked' : '' ?> onchange="if(!window.erMapSheet)this.form.submit()"> <?= erBi('Free entry only', 'الدخول المجاني فقط') ?></label><?php endif; ?>
      <button class="btn btn-primary m-shgo" type="submit"><?= erBi('Show results', 'اعرض النتائج') ?></button>
    </form>
    </div>
    <div class="m-scrim" id="m-scrim" hidden></div>
    <?php if ($mapPins): ?>
    <div class="card m-map" id="m-map" role="region" aria-label="<?= e(erIsAr() ? 'خريطة الأماكن' : 'Map of the places') ?>" data-pins="<?= e(json_encode($mapPins, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"></div>
    <?php $pinN = count($mapPins); if ($pinN < $n): /* the map shows only the places with a saved location (owner, 15 Dec 2026) */ ?><p class="m-mapnote"><?= erBi('Showing ' . $pinN . ' of ' . $n . ' on the map. All are listed below', 'تظهر ' . $pinN . ' من ' . $n . ' على الخريطة، وكلها في القائمة أدناه') ?></p><?php endif; ?>
    <?php endif; ?>

<?php if ($tab === 'institutes' || $tab === 'all'): ?>
    <?php /* Upcoming Workshops: hidden for now, to bring back later (owner, 6 Nov 2026): Admin → Settings → Upcoming workshops. */ ?>
    <?php require_once __DIR__ . '/gallery_lib.php'; if ($tab === 'institutes' && erWorkshopsOn()): ?>
    <section class="ws" aria-labelledby="ws-h">
      
      <div class="ws-head reveal">
        <h2 id="ws-h"><?= erBi('Upcoming Workshops', 'ورش العمل القادمة') ?></h2>
        <p><?= erBi('Hands-on workshops with Saudi art institutes are on their way. Be the first to know.', 'ورش عمل تطبيقية مع معاهد الفنون السعودية في الطريق. كن أول من يعرف.') ?></p>
      </div>
      <div class="i-grid ws-grid">
        <article class="card i-card ws-card reveal">
          <div class="i-top">
            <span class="i-logo ws-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3C8.5 7.5 6 10.6 6 14a6 6 0 0 0 12 0c0-3.4-2.5-6.5-6-11z"/></svg></span>
            <div>
              <span class="ws-tag"><?= erBi('Watercolor', 'ألوان مائية') ?></span>
              <h3 class="i-name"><?= erBi('Desert Light in Watercolor', 'ضوء الصحراء بالألوان المائية') ?></h3>
            </div>
          </div>
          <p class="i-desc"><?= erBi('Capture the warmth of Saudi desert light. Layer by layer, until the dunes glow.', 'التقط دفء ضوء الصحراء السعودية. طبقة بعد طبقة، حتى تتوهّج الكثبان.') ?></p>
          <span class="ws-soon"><?= erBi('Coming Soon', 'قريبا') ?></span>
          <a class="btn btn-dark" href="register.php"><?= erBi('Notify Me', 'أبلغني') ?></a>
        </article>
        <article class="card i-card ws-card reveal">
          <div class="i-top">
            <span class="i-logo ws-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="16" cy="8" r="3"/><path d="M3 18c4-4 8-4 18-1M3 21h18"/></svg></span>
            <div>
              <span class="ws-tag"><?= erBi('Oil Painting', 'رسم زيتي') ?></span>
              <h3 class="i-name"><?= erBi('Desert Landscapes in Oil', 'مناظر الصحراء بالرسم الزيتي') ?></h3>
            </div>
          </div>
          <p class="i-desc"><?= erBi('Paint wide horizons and golden sunset skies. Classic oil techniques, step by step.', 'ارسم الآفاق الواسعة وسماء الغروب الذهبية. تعلّم تقنيات الزيت الكلاسيكية خطوة بخطوة.') ?></p>
          <span class="ws-soon"><?= erBi('Coming Soon', 'قريبا') ?></span>
          <a class="btn btn-dark" href="register.php"><?= erBi('Notify Me', 'أبلغني') ?></a>
        </article>
        <article class="card i-card ws-card reveal">
          <div class="i-top">
            <span class="i-logo ws-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg></span>
            <div>
              <span class="ws-tag"><?= erBi('Digital Art', 'فن رقمي') ?></span>
              <h3 class="i-name"><?= erBi('Digital Arabic Calligraphy', 'الخط العربي الرقمي') ?></h3>
            </div>
          </div>
          <p class="i-desc"><?= erBi('Love Arabic letters and geometric patterns. Then bring them to life on screen.', 'اعشق الحرف العربي والزخارف الهندسية. ثم امنحها الحياة على الشاشة.') ?></p>
          <span class="ws-soon"><?= erBi('Coming Soon', 'قريبا') ?></span>
          <a class="btn btn-dark" href="register.php"><?= erBi('Notify Me', 'أبلغني') ?></a>
        </article>
        <article class="card i-card ws-card reveal">
          <div class="i-top">
            <span class="i-logo ws-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 21V9l7-5 7 5v12"/><path d="M10 21v-6h4v6M9 11h1M14 11h1"/></svg></span>
            <div>
              <span class="ws-tag"><?= erBi('Charcoal', 'فحم') ?></span>
              <h3 class="i-name"><?= erBi('Saudi Heritage Drawing', 'رسم التراث السعودي') ?></h3>
            </div>
          </div>
          <p class="i-desc"><?= erBi('Draw carved doors and Najdi mud houses in charcoal and ink. Every line holds a story.', 'ارسم الأبواب المنقوشة والبيوت النجدية بالفحم والحبر. كل خط يحفظ حكاية.') ?></p>
          <span class="ws-soon"><?= erBi('Coming Soon', 'قريبا') ?></span>
          <a class="btn btn-dark" href="register.php"><?= erBi('Notify Me', 'أبلغني') ?></a>
        </article>
        <article class="card i-card ws-card reveal">
          <div class="i-top">
            <span class="i-logo ws-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="11" height="9" rx="1"/><rect x="10" y="10" width="11" height="9" rx="1"/></svg></span>
            <div>
              <span class="ws-tag"><?= erBi('Mixed Media', 'وسائط مختلطة') ?></span>
              <h3 class="i-name"><?= erBi('Contemporary Saudi Expression', 'التعبير السعودي المعاصر') ?></h3>
            </div>
          </div>
          <p class="i-desc"><?= erBi('Mix collage, color and photography. Tell the story of Saudi Arabia today, in your own voice.', 'امزج الكولاج والألوان والتصوير. احكِ قصة السعودية اليوم بصوتك أنت.') ?></p>
          <span class="ws-soon"><?= erBi('Coming Soon', 'قريبا') ?></span>
          <a class="btn btn-dark" href="register.php"><?= erBi('Notify Me', 'أبلغني') ?></a>
        </article>
      </div>
    </section>
    <?php endif; ?>

    <?php if (!$institutes && !$places && $free): ?>
      <div class="card empty-state d-empty reveal">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/></svg>
        <?= erBi('No places with free entry here yet. We add them once we check their official source.', 'لا توجد أماكن بدخول مجاني هنا بعد. نضيفها بعد التحقق من مصدرها الرسمي.') ?>
        <div><a class="btn btn-secondary" href="<?= e($q($tab, $city, null, false)) ?>"><?= erBi('Show all places', 'اعرض كل الأماكن') ?></a></div>
      </div>
    <?php elseif (!$institutes && !$places): ?>
      <div class="card empty-state d-empty reveal">
        <?php if ($tab === 'all'): ?>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/></svg>
        <?php if ($sq !== ''): ?>
          <?= erBi('No places match “' . $sq . '”. Try another name or city.', 'لا توجد أماكن تطابق «' . $sq . '». جرّب اسما أو مدينة أخرى.') ?>
          <div><a class="btn btn-secondary" href="<?= e($q($tab, $city, '')) ?>"><?= erBi('Clear the search', 'امسح البحث') ?></a></div>
        <?php elseif ($city !== ''): ?>
          <?= erBi('No art places in this region on our map yet. Try another region.', 'لا وجهات فنية في هذه المنطقة على خريطتنا بعد. جرّب منطقة أخرى.') ?>
          <div><a class="btn btn-secondary" href="<?= e($q('all', '')) ?>"><?= erBi('Show all regions', 'عرض كل المناطق') ?></a></div>
        <?php else: ?>
          <?= erBi('We are gathering the best art places for you. Check back soon.', 'نجمع لك أجمل وجهات الفن. عد قريبا.') ?>
          <div><a class="btn btn-primary" href="marketplace.php"><?= erBi('Explore the Gallery', 'تصفّح المعرض') ?></a></div>
        <?php endif; ?>
        <?php else: ?>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c0 1 2.7 3 6 3s6-2 6-3v-5"/></svg>
        <?php if ($sq !== ''): ?>
          <?= erBi('No places match “' . $sq . '”. Try another name or city.', 'لا توجد أماكن تطابق «' . $sq . '». جرّب اسما أو مدينة أخرى.') ?>
          <div><a class="btn btn-secondary" href="<?= e($q($tab, $city, '')) ?>"><?= erBi('Clear the search', 'امسح البحث') ?></a></div>
        <?php elseif ($city !== ''): ?>
          <?= erBi('No institutes in this region yet. Try another region.', 'لا توجد معاهد في هذه المنطقة بعد. جرّب منطقة أخرى.') ?>
          <div><a class="btn btn-secondary" href="<?= e($q('institutes', '')) ?>"><?= erBi('Show all regions', 'عرض كل المناطق') ?></a></div>
        <?php else: ?>
          <?= erBi('We are gathering the best art institutes for you. Check back soon.', 'نجمع لك أفضل المعاهد الفنية. عد قريبا.') ?>
          <div><a class="btn btn-primary" href="articles_list.php?type=art_education"><?= erBi('Learn about art styles', 'تعرّف على الأساليب الفنية') ?></a></div>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <p class="result-count"><?= $tab === 'all'
          ? erBi($n === 1 ? '1 place' : $n . ' places', $n === 1 ? 'وجهة واحدة' : ($n === 2 ? 'وجهتان' : $n . ($n <= 10 ? ' وجهات' : ' وجهة')))
          : erBi($n === 1 ? '1 institute' : $n . ' institutes', $n === 1 ? 'معهد واحد' : ($n === 2 ? 'معهدان' : $n . ($n <= 10 ? ' معاهد' : ' معهدا'))) ?></p>
      <?php /* cards with a photo and cards without one sit in separate even rows (owner, 13 Nov 2026) */ if ($placesPhoto): ?>
      <div class="i-grid m-grp">
        <?php foreach ($placesPhoto as $p) echo $placeCard($p); ?>
      </div>
      <?php endif; ?>
      <?php if ($placesFirst): ?><div class="i-grid m-grp">
        <?php foreach ($placesFirst as $p) echo $placeCard($p); ?>
      </div><?php endif; ?>
      <?php /* the older institutes' cards (logo row) sit in their own rows, names lined up (owner, 14 Nov 2026) */ if ($institutes): ?>
      <div class="i-grid m-grp m-old">
        <?php foreach ($institutes as $i):
          $iid = (int) $i['id'];
          $nameEn = $i['name_en'] ?: $i['name_ar'];
          $nameAr = $i['name_ar'] ?: $i['name_en'];
          $cEn = $i['city_en'] ?: $i['city_ar']; $cAr = $i['city_ar'] ?: $i['city_en'];
          $logo = trim((string) $i['logo_path']);
          [$nEn, $nAr] = erCourseCountBi((int) $i['course_count']);
          $list = $courses[$iid] ?? [];
        ?>
        <article class="card i-card reveal">
          <div class="i-top">
            <?php if ($logo !== '' && erSafeLogo($logo)): ?>
              <span class="i-logo"><img loading="lazy" src="<?= e($logo) ?>" alt="<?= e('Logo of ' . $nameEn . ' · شعار ' . $nameAr) ?>"></span>
            <?php else: ?>
              <span class="i-logo none" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 21h18M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/></svg></span>
            <?php endif; ?>
            <div>
              <h2 class="i-name"><?php $iurl = erMapPlaceUrl('i', $iid); ?><?= $iurl !== '' ? '<a class="m-name" href="' . e(erBase() . $iurl) . '">' . erBi($nameEn, $nameAr) . '</a>' : erBi($nameEn, $nameAr) ?></h2>
              <?php if ($cEn !== ''): ?><div class="i-city"><?= $PIN ?><?= erBi($cEn, $cAr) ?></div><?php endif; ?>
            </div>
          </div>
          <?php $dEn = erExcerpt((string) ($i['description_en'] ?: $i['description_ar']), 170); $dAr = erExcerpt((string) ($i['description_ar'] ?: $i['description_en']), 170); ?>
          <?php if ($dEn !== ''): ?><p class="i-desc"><?= erBi($dEn, $dAr) ?></p><?php endif; ?>
          <?php if ((int) $i['course_count'] > 0): /* only when there is an active course (owner, 12 Nov 2026) */ ?><span class="i-count"><?= erBi($nEn, $nAr) ?></span><?php endif; ?>
          <?php $cUrl = erInstCoursesUrl('i', $iid);   /* courses on: one "View courses" button instead of the website and the course list (owner, 15 Nov 2026) */ ?>
          <?= erMapActs(erMapUrl((string) $i['website_url']), erMapsLink((string) $nameEn, (string) $cEn), (string) $nameEn, '', $cUrl) ?>
          <?= erMapClaimLink('i=' . $iid, true) ?>

          <?php if ($cUrl === ''): ?>
          <details class="i-courses">
            <summary class="btn btn-dark">
              <span class="when-closed"><?= erBi('View Courses', 'عرض الدورات') ?></span>
              <span class="when-open"><?= erBi('Hide Courses', 'إخفاء الدورات') ?></span>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
            </summary>
            <?php if (!$list): $link = instContact($i, $nameEn); ?>
              <p class="c-none"><?= erBi('No open courses right now. Ask the institute when the next one starts.', 'لا توجد دورات متاحة الآن. اسأل المعهد عن موعد الدورة القادمة.') ?></p>
              <?php if ($link !== ''): ?><a class="btn btn-secondary btn-sm c-btn" href="<?= e($link) ?>"<?= strpos($link, 'http') === 0 ? ' target="_blank" rel="noopener"' : '' ?>><?= erBi('Contact the institute', 'تواصل مع المعهد') ?></a><?php endif; ?>
            <?php else: ?>
              <div class="c-list">
                <?php foreach ($list as $c):
                  $ctEn = $c['title_en'] ?: $c['title_ar'];
                  $ctAr = $c['title_ar'] ?: $c['title_en'];
                  [$wEn, $wAr] = erDateRangeBi($c['start_date'], $c['end_date']);
                  $price = (float) $c['price'];
                  $total = (int) $c['seats_total'];
                  $left  = (int) $c['seats_remaining'];
                  $link  = instContact($i, $ctEn);
                ?>
                <div class="c-item">
                  <div class="c-title"><?= erBi($ctEn, $ctAr) ?></div>
                  <div class="c-meta">
                    <span><?= erBi($wEn, $wAr) ?></span>
                    <span><b><?= $price <= 0 ? erBi('Free', 'مجاني') : erBi(number_format($price, $price == floor($price) ? 0 : 2) . ' SAR', number_format($price, $price == floor($price) ? 0 : 2) . ' ر.س') ?></b></span>
                    <span><?php
                      if ($total <= 0)     echo erBi('Ask the institute about seats', 'اسأل المعهد عن المقاعد');
                      elseif ($left <= 0)  echo erBi('Fully booked', 'اكتمل العدد');
                      else                 echo erBi($left . ' of ' . $total . ' seats left', 'متبق ' . $left . ' من ' . $total . ' مقعدا');
                    ?></span>
                  </div>
                  <?php if ((int) ($c['bookable'] ?? 0) === 1): /* a course booked on ERTSSAM (14 Nov 2026; shown only once switched on) */ ?>
                    <a class="btn btn-primary btn-sm c-btn" href="course.php?id=<?= (int) $c['id'] ?>"><?= erBi('See the course and register', 'تفاصيل الدورة والتسجيل') ?></a>
                  <?php elseif ($link !== ''): ?>
                    <a class="btn btn-primary btn-sm c-btn" href="<?= e($link) ?>"<?= strpos($link, 'http') === 0 ? ' target="_blank" rel="noopener"' : '' ?>><?= erBi('Register Interest', 'سجّل اهتمامك') ?></a>
                  <?php endif; ?>
                </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </details>
          <?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div><?php endif; ?>
      <?php if ($placesLast): ?><div class="i-grid m-grp">
        <?php foreach ($placesLast as $p) echo $placeCard($p); ?>
      </div><?php endif; ?>
    <?php endif; ?>

<?php else: $K = ER_MAP_KINDS[$kind]; ?>
    <?php if (!$places && $free): ?>
      <div class="card empty-state d-empty reveal">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/></svg>
        <?= erBi('No places with free entry here yet. We add them once we check their official source.', 'لا توجد أماكن بدخول مجاني هنا بعد. نضيفها بعد التحقق من مصدرها الرسمي.') ?>
        <div><a class="btn btn-secondary" href="<?= e($q($tab, $city, null, false)) ?>"><?= erBi('Show all places', 'اعرض كل الأماكن') ?></a></div>
      </div>
    <?php elseif (!$places): ?>
      <div class="card empty-state d-empty reveal">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/></svg>
        <?php if ($sq !== ''): ?>
          <?= erBi('No places match “' . $sq . '”. Try another name or city.', 'لا توجد أماكن تطابق «' . $sq . '». جرّب اسما أو مدينة أخرى.') ?>
          <div><a class="btn btn-secondary" href="<?= e($q($tab, $city, '')) ?>"><?= erBi('Clear the search', 'امسح البحث') ?></a></div>
        <?php elseif ($city !== ''): ?>
          <?= $kind === 'museum' ? erBi('No museums in this region on our map yet. Try another region.', 'لا متاحف في هذه المنطقة على خريطتنا بعد. جرّب منطقة أخرى.')
                                 : erBi('No art galleries in this region on our map yet. Try another region.', 'لا معارض فنية في هذه المنطقة على خريطتنا بعد. جرّب منطقة أخرى.') ?>
          <div><a class="btn btn-secondary" href="<?= e($q($tab, '')) ?>"><?= erBi('Show all regions', 'عرض كل المناطق') ?></a></div>
        <?php else: ?>
          <?= $kind === 'museum' ? erBi('We are gathering the best museums for you. Check back soon.', 'نجمع لك أجمل المتاحف. عد قريبا.')
                                 : erBi('We are gathering the best art galleries for you. Check back soon.', 'نجمع لك أجمل المعارض الفنية. عد قريبا.') ?>
          <div><a class="btn btn-primary" href="marketplace.php"><?= erBi('Explore the Gallery', 'تصفّح المعرض') ?></a></div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <p class="result-count"><?= $kind === 'museum'
          ? erBi($n === 1 ? '1 museum' : $n . ' museums', $n === 1 ? 'متحف واحد' : ($n === 2 ? 'متحفان' : $n . ($n <= 10 ? ' متاحف' : ' متحفا')))
          : erBi($n === 1 ? '1 art gallery' : $n . ' art galleries', $n === 1 ? 'معرض فني واحد' : ($n === 2 ? 'معرضان فنيان' : $n . ($n <= 10 ? ' معارض فنية' : ' معرضا فنيا'))) ?></p>
      <?php $withPh = array_values(array_filter($places, $hasPhoto)); $noPh = array_values(array_filter($places, fn($p) => !$hasPhoto($p))); ?>
      <?php if ($withPh): ?><div class="i-grid m-grid m-grp"><?php foreach ($withPh as $p) echo $placeCard($p); ?></div><?php endif; ?>
      <?php if ($noPh): ?><div class="i-grid m-grid m-grp"><?php foreach ($noPh as $p) echo $placeCard($p); ?></div><?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
  </div>
</main>

<script>
(function(){
  var b = document.getElementById('m-top');
  if (b) {
    var upd = function(){ b.hidden = !(window.scrollY > window.innerHeight * 1.6 && window.innerWidth <= 1180); };
    b.addEventListener('click', function(){ var rm = window.matchMedia('(prefers-reduced-motion: reduce)').matches; window.scrollTo({ top: 0, behavior: rm ? 'auto' : 'smooth' }); });
    window.addEventListener('scroll', upd, { passive: true }); window.addEventListener('resize', upd); upd();
  }
  /* phones: the filters open in a sheet (owner, 29 Nov 2026) */
  var fb = document.getElementById('m-fbtn'), bar = document.getElementById('results'), sc = document.getElementById('m-scrim'), fx = document.getElementById('m-shx');
  var phone = window.matchMedia('(max-width: 640px)');
  function shut(){ if (!bar.classList.contains('m-open')) return; bar.classList.remove('m-open'); sc.hidden = true; window.erMapSheet = false; fb.setAttribute('aria-expanded', 'false'); document.documentElement.classList.remove('m-lock'); fb.focus(); }
  if (fb && bar && sc) {
    fb.addEventListener('click', function(){ bar.classList.add('m-open'); sc.hidden = false; window.erMapSheet = true; fb.setAttribute('aria-expanded', 'true'); document.documentElement.classList.add('m-lock'); var r = document.getElementById('region'); if (r) r.focus(); });
    sc.addEventListener('click', shut); if (fx) fx.addEventListener('click', shut);
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape') shut(); });
    phone.addEventListener && phone.addEventListener('change', function(){ if (!phone.matches) shut(); });
  }
  /* 24 places first, then "Show more places", on every device (owner, 29 Nov 2026) */
  var STEP = 24, cards = Array.prototype.slice.call(document.querySelectorAll('.d-wrap .m-grp > .i-card'));
  if (cards.length > STEP) {
    var shown = STEP, grps = Array.prototype.slice.call(document.querySelectorAll('.d-wrap .m-grp'));
    var wrap = document.createElement('div'); wrap.className = 'm-morewrap';
    var more = document.createElement('button'); more.type = 'button'; more.className = 'btn btn-secondary m-more';
    more.textContent = document.documentElement.dir === 'rtl' ? 'اعرض أماكن أكثر' : 'Show more places';
    wrap.appendChild(more); grps[grps.length - 1].after(wrap);
    var draw = function(){
      cards.forEach(function(c, i){ c.classList.toggle('m-hide', i >= shown); });
      grps.forEach(function(g){ g.classList.toggle('m-hide', !g.querySelector('.i-card:not(.m-hide)')); });
      wrap.hidden = shown >= cards.length;
    };
    more.addEventListener('click', function(){ var first = cards[shown]; shown += STEP; draw(); if (first) { var a = first.querySelector('a'); if (a) a.focus({ preventScroll: true }); } });
    draw();
  }
})();
</script>
<script>/* phones: the chosen tab is scrolled into view inside its row (owner, 15 Dec 2026) */
(function(){ var r = document.querySelector('.m-bar .m-tabs'), t = r && r.querySelector('[aria-current="page"]'); if (!r || !t || r.scrollWidth <= r.clientWidth) return;
  var rr = r.getBoundingClientRect(), tr = t.getBoundingClientRect(); r.scrollLeft += (tr.left + tr.width / 2) - (rr.left + rr.width / 2); })();</script>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
