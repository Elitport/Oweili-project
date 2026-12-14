<?php
require_once __DIR__ . '/test_lib.php';   // the owner's TEST accounts, hidden from visitors (13 Dec 2026)
/* =====================================================================
 *  artmap_lib.php — Art Map («خريطة الفن» page, «وجهات» in the menu; owner,
 *  12 Nov 2026): museums, art galleries and art institutes in Saudi Arabia.
 *  Since the 148-place import (12 Nov 2026) the places live in their own
 *  table, art_places (art_places.sql, add-only), instead of one saved setting.
 *  Every place starts as a draft; only the admin publishes it
 *  (admin_art_map.php). The older institutes directory (table institutes,
 *  with courses) stays as it is and shows on the Institutes tab next to the
 *  published art_places institutes.
 *  Each place: kind, name, city, region (one of the 13), short text in both
 *  languages, address, phone, official website, Instagram, Google Maps link,
 *  a free-licence photo with its credit (assets/img/places/), and, for the
 *  admin only, the sources checked and a confidence level (high/medium/low).
 *  Tables: art_places, institutes (read by art_map.php)
 * ===================================================================== */
require_once __DIR__ . '/gallery_lib.php';

const ER_MAP_KINDS = [
    'museum'    => ['Museums', 'المتاحف', 'Museum', 'متحف'],
    'gallery'   => ['Art Galleries', 'المعارض الفنية', 'Art gallery', 'معرض فني'],
    'institute' => ['Institutes', 'المعاهد', 'Art institute', 'معهد فني'],
];
/* The region filter: the 13 regions of Saudi Arabia (owner, 12 Nov 2026) */
const ER_MAP_REGIONS = [
    'riyadh'   => ['Riyadh', 'الرياض'],
    'makkah'   => ['Makkah', 'مكة المكرمة'],
    'eastern'  => ['Eastern Province', 'المنطقة الشرقية'],
    'madinah'  => ['Madinah', 'المدينة المنورة'],
    'qassim'   => ['Qassim', 'القصيم'],
    'hail'     => ['Hail', 'حائل'],
    'tabuk'    => ['Tabuk', 'تبوك'],
    'jouf'     => ['Al-Jouf', 'الجوف'],
    'northern' => ['Northern Borders', 'الحدود الشمالية'],
    'asir'     => ['Asir', 'عسير'],
    'jazan'    => ['Jazan', 'جازان'],
    'najran'   => ['Najran', 'نجران'],
    'baha'     => ['Al-Baha', 'الباحة'],
];
const ER_MAP_CONF = ['high' => ['High', 'عالية'], 'medium' => ['Medium', 'متوسطة'], 'low' => ['Low', 'منخفضة']];

/* The region of a city or region name (used for the institutes table and old links) */
function erMapRegionKey(string $s): string {
    $c = mb_strtolower(trim($s));
    $map = [
        'riyadh'   => 'riyadh|diriyah|الرياض|الدرعية|shaqra|ushaiger|kharj',
        'makkah'   => 'makkah|mecca|jedd?ah|jidd?ah|taif|مكة|جدة|جده|الطائف',
        'eastern'  => 'eastern|dammam|khobar|dhahran|ahsa|hofuf|mubarraz|qatif|tarout|jubail|الشرقية|الدمام|الخبر|الظهران|الأحساء|الاحساء',
        'madinah'  => 'madinah|medina|al\s*-?\s*ula|yanbu|المدينة|العلا|ينبع',
        'qassim'   => 'qassim|buraydah|unaizah|القصيم|بريدة|عنيزة',
        'hail'     => 'hail|حائل',
        'tabuk'    => 'tabuk|tayma|تبوك|تيماء',
        'jouf'     => 'jouf|sakaka|dumat|الجوف|سكاكا|دومة',
        'northern' => 'northern|arar|rafha|الحدود|عرعر',
        'asir'     => 'asir|aseer|abha|namas|rijal|khamis|ahad rafidah|عسير|أبها|ابها|النماص|رجال',
        'jazan'    => 'jazan|jizan|farasan|samtah|dayer|جازان|فرسان',
        'najran'   => 'najran|نجران',
        'baha'     => 'baha|الباحة',
    ];
    foreach ($map as $k => $re) if (preg_match('/' . $re . '/u', $c)) return $k;
    return '';
}

/* The small outline icon of each kind (museum, gallery, institute), the inside of a 24 × 24 <svg> */
function erMapKindIcon(string $kind): string {
    if ($kind === 'institute') return '<path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c0 1 2.7 3 6 3s6-2 6-3v-5"/>';
    if ($kind === 'gallery') return '<rect x="3" y="4" width="18" height="14" rx="1.5"/><path d="m3 15 5-5 4 4 3-3 6 6"/><circle cx="15.5" cy="8.5" r="1.5"/>';
    return '<path d="M3 21h18M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/>';
}

function erArtPlacesReady(): bool { return erHasTable('art_places'); }
/* The address for Arabic pages: the Arabic one when it is saved (owner, 13 Nov 2026), else the English one */
function erPlaceAddressAr(array $p): string { $a = trim((string) ($p['address_ar'] ?? '')); return $a !== '' ? $a : (string) ($p['address'] ?? ''); }

/* Entry of a museum or gallery (owner, 27 Nov 2026): free / paid (with its price) / booking needed, filled by the team
   from official sources in Admin → Art Map. '' = not set: visitors see nothing. Never guessed (free_entry.sql) */
const ER_ENTRY_KINDS = ['free' => ['Free entry', 'دخول مجاني'], 'paid' => ['Paid entry', 'دخول مدفوع'], 'paid_from' => ['Paid entry, from a starting price', 'دخول مدفوع، بسعر يبدأ من'], 'booking' => ['Booking needed', 'يلزم الحجز']];   // paid_from (owner, 27 Nov 2026): the official source gives only a starting price, shown "From X SAR"
function erEntryReady(): bool { return erArtPlacesReady() && erHasColumn('art_places', 'entry_kind'); }
function erPlaceEntry(array $p): string {
    $k = (string) ($p['entry_kind'] ?? '');
    return isset(ER_ENTRY_KINDS[$k]) && in_array((string) ($p['kind'] ?? ''), ['museum', 'gallery'], true) ? $k : '';
}
/* The entry details on the place page: what it is, the price, the official source and when it was last checked */
function erPlaceEntryHtml(array $p): string {
    $k = erPlaceEntry($p); if ($k === '') return '';
    $E = ER_ENTRY_KINDS[$k === 'paid_from' ? 'paid' : $k];
    $txtEn = $E[0]; $txtAr = $E[1];
    if (($k === 'paid' || $k === 'paid_from') && is_numeric($p['entry_price'] ?? null) && (float) $p['entry_price'] > 0) {
        $n = (float) $p['entry_price']; $t = number_format($n, $n == floor($n) ? 0 : 2);
        if ($k === 'paid_from') { $txtEn .= ': From ' . $t . ' SAR'; $txtAr .= ': من ' . $t . ' ريال'; }
        else { $txtEn .= ': ' . $t . ' SAR'; $txtAr .= ': ' . $t . ' ر.س'; }
    }
    $h = '<li><b>' . erBi('Entry', 'الدخول') . '</b> ' . ($k === 'free' ? erFreeBadge() : erBi($txtEn, $txtAr)) . '</li>';
    $src = erMapUrl((string) ($p['entry_source'] ?? ''));
    $chk = (string) ($p['entry_checked'] ?? '');
    if ($src !== '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $chk)) {
        $h .= '<li class="m-entry-src">';
        if ($src !== '') $h .= '<a href="' . e($src) . '" target="_blank" rel="noopener nofollow">' . erBi('Official source', 'المصدر الرسمي') . ' ↗</a>';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $chk) && $chk !== '0000-00-00') {
            $ts = strtotime($chk);
            $ar = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'][(int) date('n', $ts) - 1];
            $h .= ($src !== '' ? ' · ' : '') . erBi('Last checked ' . date('j F Y', $ts), 'آخر تحقق ' . date('j', $ts) . ' ' . $ar . ' ' . date('Y', $ts));
        }
        $h .= '</li>';
    }
    return $h;
}

/* Published places of one kind (optionally one region), for visitors */
function erArtPlacesPublished(string $kind, string $region = ''): array {
    if (!erArtPlacesReady()) return [];
    $sql = "SELECT * FROM art_places WHERE status = 'published' AND kind = :k" . ($region !== '' ? ' AND region = :r' : '') . ' ORDER BY name_en';
    $st = getDB()->prepare($sql);
    $st->execute($region !== '' ? [':k' => $kind, ':r' => $region] : [':k' => $kind]);
    return $st->fetchAll();
}
/* All published places (museums, galleries, institutes), optionally one region: the Art Map's "All" tab (owner, 12 Nov 2026) */
function erArtPlacesAllPublished(string $region = ''): array {
    if (!erArtPlacesReady()) return [];
    $st = getDB()->prepare("SELECT * FROM art_places WHERE status = 'published'" . ($region !== '' ? ' AND region = :r' : '') . " ORDER BY FIELD(kind, 'museum', 'gallery', 'institute'), name_en");
    $st->execute($region !== '' ? [':r' => $region] : []);
    return $st->fetchAll();
}
function erArtPlacesDrafts(): int {
    try { return erArtPlacesReady() ? (int) getDB()->query("SELECT COUNT(*) FROM art_places WHERE status <> 'published'")->fetchColumn() : 0; }
    catch (Throwable $e) { return 0; }
}
/* A web address we are willing to link to (https / http only) */
/* A photo credit in the page language where possible (owner, 12 Dec 2026): names of organisations
   and the licence words are translated; people's names stay as written. Returns erBi() (already escaped). */
const ER_CREDIT_WORDS = [
    ['وكالة الأنباء السعودية', 'Saudi Press Agency'], ['اكتشف القصيم', 'Discover Qassim'],
    ['Saudi press Agency (SPA)', 'Saudi Press Agency (SPA)'],
];
const ER_CREDIT_AR = [
    'Saudi Press Agency (SPA)' => 'وكالة الأنباء السعودية (واس)', 'Saudi Press Agency' => 'وكالة الأنباء السعودية', 'Heritage Commission' => 'هيئة التراث',
    'Discover Qassim' => 'اكتشف القصيم', 'Public domain' => 'ملكية عامة', 'Wikimedia Commons' => 'ويكيميديا كومنز', 'Flickr' => 'فليكر',
    'from Riyadh, Saudi Arabia' => 'من الرياض، المملكة العربية السعودية',
];
function erPhotoCreditBi(string $credit): string {
    $en = $credit;
    foreach (ER_CREDIT_WORDS as [$from, $to]) $en = str_replace($from, $to, $en);
    $ar = strtr($en, ER_CREDIT_AR);
    $ar = str_replace(', ', '، ', $ar);
    return erBi($en, $ar);   // erBi escapes
}

function erMapUrl(string $u): string {
    $u = trim($u);
    return (preg_match('#^https?://[^\s<>"]+$#i', $u) && filter_var($u, FILTER_VALIDATE_URL)) ? $u : '';
}
/* The Google Maps link: the saved one (Google addresses only), else a search for the name and city */
function erMapsLink(string $nameEn, string $cityEn, string $saved = ''): string {
    $s = erMapUrl($saved);
    if ($s !== '' && preg_match('#^https://(www\.)?(google\.[a-z.]+/maps|maps\.google\.[a-z.]+|maps\.app\.goo\.gl|goo\.gl/maps)#i', $s)) return $s;
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim($nameEn . ', ' . $cityEn . ', Saudi Arabia', ', '));
}
/* Instagram: a full instagram.com address, or "@name" / "name" → the full address */
function erInstaUrl(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    if (preg_match('#^https?://(www\.)?instagram\.com/([A-Za-z0-9._]{1,30})/?#i', $v, $m)) return 'https://www.instagram.com/' . $m[2];
    if (preg_match('/^@?([A-Za-z0-9._]{1,30})$/', $v, $m)) return 'https://www.instagram.com/' . $m[1];
    return '';
}
/* A phone number we can dial: digits and a leading + only */
function erTelHref(string $v): string {
    $t = preg_replace('/[^0-9+]/', '', $v);
    return strlen($t) >= 7 ? 'tel:' . $t : '';
}
/* The place's photo (assets/img/places/<file> from our own search, or uploads/places/<file> uploaded by the admin;
   .jpg always, .webp when the server could make one), or '' */
function erPlacePhotoBase(array $p): string {
    $b = (string) ($p['photo_path'] ?? '');
    if ($b === '' || !preg_match('#^(assets/img/places|uploads/places)/[a-z0-9-]+$#', $b) || !is_file(__DIR__ . '/' . $b . '.jpg')) return '';
    return $b;
}
/* <picture> of a place photo (webp first when it exists) */
function erPlacePicture(string $base, string $alt, int $w = 480, int $h = 300, bool $lazy = true): string {
    /* ?v= a short fingerprint of the file, so browsers load a changed photo at once (owner, 29 Nov 2026: the Al Muftaha photo was cropped) */
    $v = fn(string $f) => '?v=' . hash('crc32b', (string) @file_get_contents(__DIR__ . '/' . $f));
    $webp = is_file(__DIR__ . '/' . $base . '.webp') ? '<source type="image/webp" srcset="' . e(erBase() . $base . '.webp' . $v($base . '.webp')) . '">' : '';
    return '<picture>' . $webp . '<img' . ($lazy ? ' loading="lazy"' : '') . ' decoding="async" width="' . $w . '" height="' . $h . '" src="' . e(erBase() . $base . '.jpg' . $v($base . '.jpg')) . '" alt="' . e($alt) . '"></picture>';
}
/* Save a photo the admin uploads for a place (owner, 13 Nov 2026): JPG / PNG / WebP up to 10 MB, turned upright,
   hidden data (GPS, camera) dropped by redrawing, at most 800 px wide, saved as JPG + WebP in uploads/places/ (kept by
   deploys). Returns ['ok' => true, 'base' => 'uploads/places/…'] or ['ok' => false, 'err' => [en, ar]] */
function erPlaceStorePhoto(array $file, int $placeId): array {
    $r = erPlaceReadUpload($file);
    if (!$r['ok']) return $r;
    return erPlaceWriteImage($r['img'], $placeId);
}
/* Read one uploaded photo (JPG / PNG / WebP up to 10 MB, at least 200 × 120), turned upright. ['ok' => true, 'img' => GdImage] or an error */
function erPlaceReadUpload(array $file): array {
    $bad = fn(string $en, string $ar) => ['ok' => false, 'err' => [$en, $ar]];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'])) return $bad('Please choose a photo', 'يرجى اختيار صورة');
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $file['size'] > 10 * 1024 * 1024) return $bad('The photo is too large (10 MB at most)', 'الصورة كبيرة جدا (10 ميغابايت كحد أقصى)');
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) return $bad('The photo could not be received. Please try again.', 'تعذّر استلام الصورة. حاول مرة أخرى.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !function_exists('imagecreatefromstring')) return $bad('Please send a JPG, PNG or WebP photo', 'يرجى إرسال صورة JPG أو PNG أو WebP');
    $img = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$img) return $bad('Please send a JPG, PNG or WebP photo', 'يرجى إرسال صورة JPG أو PNG أو WebP');
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($file['tmp_name'])['Orientation'] ?? 1);
        if ($o === 3) $img = imagerotate($img, 180, 0); elseif ($o === 6) $img = imagerotate($img, -90, 0); elseif ($o === 8) $img = imagerotate($img, 90, 0);
    }
    if (imagesx($img) < 200 || imagesy($img) < 120) return $bad('The photo is too small (at least 200 × 120 pixels)', 'الصورة صغيرة جدا (200 × 120 بكسل على الأقل)');
    return ['ok' => true, 'img' => $img];
}
/* Redraw a photo at most $maxW wide (no hidden data kept) and save it as $absBase.jpg (+ .webp when $webp) */
function erPlaceSaveGd($img, string $absBase, int $maxW = 800, bool $webp = true): bool {
    $w = imagesx($img); $h = imagesy($img);
    $nw = min($maxW, $w); $nh = (int) round($h * $nw / $w);
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    if (!@imagejpeg($out, $absBase . '.jpg', 80)) return false;
    if ($webp && function_exists('imagewebp')) @imagewebp($out, $absBase . '.webp', 78);
    return true;
}
/* A place photo in uploads/places/ (kept by deploys). ['ok' => true, 'base' => 'uploads/places/…'] or an error */
function erPlaceWriteImage($img, int $placeId): array {
    $dir = __DIR__ . '/uploads/places';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $base = 'uploads/places/p' . $placeId . '-' . bin2hex(random_bytes(5));
    if (!is_dir($dir) || !erPlaceSaveGd($img, __DIR__ . '/' . $base)) return ['ok' => false, 'err' => ['The photo could not be saved', 'تعذّر حفظ الصورة']];
    return ['ok' => true, 'base' => $base];
}

/* "Is this your place?" messages (art_place_claims.sql; owner, 13 Nov 2026). Photos wait in .private/place-claims/ */
const ER_CLAIM_DIR = '.private/place-claims';
function erClaimsReady(): bool { return erHasTable('art_place_claims'); }
function erClaimsWaiting(): int {
    try { return erClaimsReady() ? (int) getDB()->query("SELECT COUNT(*) FROM art_place_claims WHERE status = 'new'")->fetchColumn() : 0; }
    catch (Throwable $e) { return 0; }
}
function erClaimPhotoPath(string $file): string {
    return preg_match('/^[a-f0-9]{24}$/', $file) ? __DIR__ . '/' . ER_CLAIM_DIR . '/' . $file . '.jpg' : '';
}

/* Remove an uploaded place photo's files (never our own assets/img/places files, which come with the code) */
function erPlaceDropUpload(string $base): void {
    if (!preg_match('#^uploads/places/[a-z0-9-]+$#', $base)) return;
    foreach (['.jpg', '.webp'] as $x) if (is_file(__DIR__ . '/' . $base . $x)) @unlink(__DIR__ . '/' . $base . $x);
}

/* =====================================================================
 *  Place pages for Google (owner, 13 Nov 2026): every public place has its
 *  own page at /art-map/<region>/<name> (art_place.php, through .htaccess)
 *  and every region a page at /art-map/<region> ("Museums and art galleries
 *  in Riyadh"). Addresses are made from the English name; two places with
 *  the same name in one region get -2, -3. No database change.
 * ===================================================================== */
function erMapSlug(string $s): string {
    $s = preg_replace('/\s*\(.*?\)\s*/u', ' ', $s);
    if (function_exists('iconv')) { $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s); if ($t !== false) $s = $t; }
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? mb_substr($s, 0, 80) : 'place';
}
/* Every public place once: the published art_places and the shown older institutes (an older institute with the same
   name as a museum or gallery is left out, like on the All tab). Each with region, slug and url. Kept for the request */
function erMapDirectory(): array {
    static $dir = null;
    if ($dir !== null) return $dir;
    $dir = [];
    $rows = [];
    try { foreach (erArtPlacesAllPublished() as $p) { $p['src'] = 'p'; $rows[] = $p; } } catch (Throwable $e) {}
    try {
        if (erHasTable('institutes')) {
            $seen = [];
            foreach ($rows as $p) if ($p['kind'] !== 'institute') $seen[mb_strtolower(trim(preg_replace('/\s*\(.*\)\s*$/u', '', (string) $p['name_en'])))] = 1;
            $upd = erHasColumn('institutes', 'updated_at') ? 'updated_at' : 'NULL AS updated_at';   // the institutes table may have no updated_at
            foreach (getDB()->query("SELECT id, name_en, name_ar, city_en, city_ar, description_en, description_ar, contact_phone, website_url, $upd FROM institutes WHERE is_active = 1 AND " . erSignupInstSql() . " ORDER BY name_en") as $i) {
                if (isset($seen[mb_strtolower(trim(preg_replace('/\s*\(.*\)\s*$/u', '', (string) $i['name_en'])))])) continue;
                $rg = erMapRegionKey((string) ($i['city_en'] ?: $i['city_ar']));
                if ($rg === '') continue;
                $rows[] = ['src' => 'i', 'id' => $i['id'], 'kind' => 'institute', 'region' => $rg, 'name_en' => (string) ($i['name_en'] ?: $i['name_ar']), 'name_ar' => (string) ($i['name_ar'] ?: $i['name_en']),
                           'city_en' => (string) ($i['city_en'] ?: $i['city_ar']), 'city_ar' => (string) ($i['city_ar'] ?: $i['city_en']), 'desc_en' => erMapPlain((string) ($i['description_en'] ?: $i['description_ar'])), 'desc_ar' => erMapPlain((string) ($i['description_ar'] ?: $i['description_en'])),
                           'address' => '', 'phone' => (string) $i['contact_phone'], 'website' => (string) $i['website_url'], 'instagram' => '', 'maps_url' => '', 'lat' => null, 'lng' => null,
                           'photo_path' => '', 'photo_credit' => '', 'photo_page' => '', 'updated_at' => $i['updated_at'] ?? null];
            }
        }
    } catch (Throwable $e) {}
    $used = [];
    foreach ($rows as $r) {
        if (!isset(ER_MAP_REGIONS[(string) $r['region']])) continue;
        $base = erMapSlug((string) $r['name_en']); $slug = $base; $n = 2;
        while (isset($used[$r['region'] . '/' . $slug])) $slug = $base . '-' . $n++;
        $used[$r['region'] . '/' . $slug] = 1;
        $r['slug'] = $slug; $r['url'] = 'art-map/' . $r['region'] . '/' . $slug;
        $dir[$r['src'] . $r['id']] = $r;
    }
    return $dir;
}
/* Institutes that joined through the sign-up page (booking_lib.php, 14 Nov 2026) stay off the Art Map until the courses switch is on (split from museum tickets 15 Nov 2026) */
function erSignupInstSql(string $a = ''): string {
    $test = erNoTestInstSql($a . 'id');   // the owner's TEST institute is never public (13 Dec 2026)
    if (!erHasColumn('institutes', 'via_signup')) return '1' . $test;
    require_once __DIR__ . '/gallery_lib.php';
    return (erPartOn('courses') ? '1' : $a . 'via_signup = 0') . $test;
}
/* Bookable courses (booking_lib.php) count only when approved and the courses switch is on */
function erBookableCourseSql(string $c = 'c.'): string {
    $test = erNoTestInstSql($c . 'institute_id');   // courses of the owner's TEST institute are never public (13 Dec 2026)
    if (!erHasColumn('courses', 'bookable')) return '1' . $test;
    require_once __DIR__ . '/gallery_lib.php';
    return (erPartOn('courses') ? "({$c}bookable = 0 OR {$c}status = 'approved')" : "{$c}bookable = 0") . $test;
}
/* The Art Institutes page of one institute, while the courses switch is on (owner, 15 Nov 2026): 'i' = institutes, 'p' = art_places */
function erInstCoursesUrl(string $src, int $id): string {
    require_once __DIR__ . '/gallery_lib.php';
    if (!erPartOn('courses')) return '';
    return erBase() . 'institutes.php?' . ($src === 'p' ? 'p=' : 'i=') . $id;
}
function erMapPlain(string $s): string { return trim(preg_replace('/\s+/u', ' ', strip_tags($s))); }
function erMapPlaceUrl(string $src, int $id): string { return erMapDirectory()[$src . $id]['url'] ?? ''; }
/* The region page's title: "Museums and art galleries in Riyadh" / «متاحف ومعارض الرياض» */
function erMapRegionTitle(string $rg): array {
    $R = ER_MAP_REGIONS[$rg];
    $in = in_array($rg, ['eastern', 'northern'], true) ? 'the ' . $R[0] : $R[0];
    return ['Museums, art galleries and art institutes in ' . $in, 'متاحف ومعارض ومعاهد فنية في ' . $R[1]];   // institutes added (21 Nov 2026)
}
/* "Official website", "Instagram" and "Google Maps" buttons of one place (only the ones that exist); shared by the Art Map and the place pages.
   $courses: an institute's "View courses" button (owner, 15 Nov 2026), shown instead of "Official website" */
function erMapActs(string $web, string $maps, string $nameEn, string $insta = '', string $courses = ''): string {
    $h = '<div class="m-acts">';
    if ($courses !== '') { $h .= '<a class="btn btn-primary btn-sm" href="' . e($courses) . '">' . erBi('View courses', 'عرض الدورات') . '</a>'; $web = ''; }
    if ($web !== '') $h .= '<a class="btn btn-secondary btn-sm" href="' . e($web) . '" target="_blank" rel="noopener">' . erBi('Official website', 'الموقع الرسمي') . ' <span aria-hidden="true">↗</span></a>';
    if ($insta !== '') $h .= '<a class="btn btn-secondary btn-sm" href="' . e($insta) . '" target="_blank" rel="noopener" aria-label="' . e('Instagram: ' . $nameEn) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="0.6"/></svg>Instagram</a>';
    $h .= '<a class="btn btn-dark btn-sm er-gmaps" href="' . e($maps) . '" target="_blank" rel="noopener" aria-label="' . e('Google Maps: ' . $nameEn) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>' . erBi('Google Maps', 'خرائط Google') . '</a>';
    return $h . '</div>';
}
/* "Is this your place?" link (owner, 13 Nov 2026) */
/* on the Art Map cards the short words (owner, 29 Nov 2026); the place page and the form keep the full text */
function erMapClaimLink(string $q, bool $short = false): string {
    return '<a class="m-claim" href="' . e(erBase() . 'place_claim.php?' . $q) . '">' . ($short ? erBi('Is this your place?', 'هل هذا مكانك؟') : erBi('Is this your place? Send us your photo and details', 'هل هذا مكانك؟ أرسل لنا صورتك وبياناتك')) . '</a>';
}
