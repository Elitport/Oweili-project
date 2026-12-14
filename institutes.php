<?php
require_once __DIR__ . '/studio_lib.php';   // the studio photo behind the page
/* =====================================================================
 *  institutes.php: Art Institutes («المعاهد الفنية»), back in the top menu
 *  after Art Map (owner, 15 Nov 2026; it was a redirect to the Art Map from
 *  12 to 15 Nov 2026). Same background photo as before (easels-class).
 *  Shows the courses visitors can book on ERTSSAM, from approved institutes:
 *  approved, active, not started yet. Filters: city (or Online), level, price.
 *  Each course opens its page (course.php?id=N): "Book your seat" until real
 *  payments are on, then "Pay now" (booking_lib.php erCoursePayOn).
 *  ?i=N (institutes) or ?p=N (Art Map institutes in art_places): one institute's
 *  courses; with none, "No courses right now" and a "Notify me" form (name,
 *  email, phone) saved in course_leads and sent to Bashro Sales.
 *  HIDDEN while the courses switch is off (Admin → Settings): 404 to visitors.
 *  Tables: institutes, courses, art_places (read), course_leads
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/booking_lib.php';
require_once __DIR__ . '/vat_lib.php';   // course prices include VAT while it is active (owner, 28 Nov 2026)
require_once __DIR__ . '/artmap_lib.php';
$preview = erCoursesGate();
require_once __DIR__ . '/page_cache.php'; erPublicPage();   // public page: Back opens at once, early load on touch

$db = getDB();
$instId = (int) ($_GET['i'] ?? 0);
$placeId = (int) ($_GET['p'] ?? 0);
$inst = null;   // ['src' => 'i'|'p', 'id', 'name_en', 'name_ar', 'city_en', 'city_ar', 'logo']
try {
    if ($instId > 0) {
        $st = $db->prepare('SELECT * FROM institutes WHERE id = :id AND is_active = 1 AND ' . erSignupInstSql()); $st->execute([':id' => $instId]);
        if ($r = $st->fetch()) $inst = ['src' => 'i', 'id' => (int) $r['id'], 'name_en' => $r['name_en'] ?: $r['name_ar'], 'name_ar' => $r['name_ar'] ?: $r['name_en'],
                                        'city_en' => $r['city_en'] ?: $r['city_ar'], 'city_ar' => $r['city_ar'] ?: $r['city_en'], 'logo' => trim((string) $r['logo_path'])];
    } elseif ($placeId > 0) {
        $st = $db->prepare("SELECT * FROM art_places WHERE id = :id AND kind = 'institute' AND status = 'published'"); $st->execute([':id' => $placeId]);
        if ($r = $st->fetch()) $inst = ['src' => 'p', 'id' => (int) $r['id'], 'name_en' => $r['name_en'], 'name_ar' => $r['name_ar'] ?: $r['name_en'],
                                        'city_en' => (string) $r['city_en'], 'city_ar' => (string) ($r['city_ar'] ?: $r['city_en']), 'logo' => ''];
    }
} catch (Throwable $e) { $inst = null; }

/* ---- "Notify me" (owner, 15 Nov 2026) ---- */
/* "City or Online" choices (owner, 21 Nov 2026): the cities used by in-person courses, else the cities of the shown institutes,
   plus this institute's own city; 'online' is added in the form. Key = English name (saved), value = [English, Arabic]. */
$leadCities = [];
function erLeadCityOk(string $c): bool { return (bool) preg_match("/^[A-Za-z][A-Za-z' -]*$/", $c) && !preg_match('/ and /i', $c); }   // one city per choice (not "Riyadh and Jeddah")
try {
    foreach ([
        "SELECT i.city_en, MIN(i.city_ar) AS city_ar FROM courses c JOIN institutes i ON i.id = c.institute_id
         WHERE c.bookable = 1 AND c.status = 'approved' AND c.course_type = 'in_person' AND i.is_active = 1 AND i.city_en <> '' GROUP BY i.city_en ORDER BY i.city_en",
        "SELECT city_en, MIN(city_ar) AS city_ar FROM institutes WHERE is_active = 1 AND city_en <> '' GROUP BY city_en ORDER BY city_en",
    ] as $sql) {
        foreach ($db->query($sql)->fetchAll() as $r) if (erLeadCityOk((string) $r['city_en']))
            $leadCities[(string) $r['city_en']] = [(string) $r['city_en'], (string) ($r['city_ar'] ?: $r['city_en'])];
        if ($leadCities) break;
    }
} catch (Throwable $e) { $leadCities = []; }
if ($inst && erLeadCityOk($inst['city_en']) && !isset($leadCities[$inst['city_en']])) $leadCities[$inst['city_en']] = [$inst['city_en'], $inst['city_ar']];
$nErr = null; $nVals = ['name' => '', 'email' => '', 'phone' => '', 'city' => '', 'art' => 'any'];
$selfUrl = 'institutes.php' . ($inst ? '?' . ($inst['src'] === 'i' ? 'i=' : 'p=') . $inst['id'] : '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['do'] ?? '') === 'notify') {
    $nVals = ['name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150), 'email' => strtolower(trim((string) ($_POST['email'] ?? ''))), 'phone' => trim((string) ($_POST['phone'] ?? '')), 'city' => trim((string) ($_POST['city'] ?? '')), 'art' => (string) ($_POST['art'] ?? 'any')];
    if ($nVals['art'] !== 'any' && !isset(ER_COURSE_ARTS[$nVals['art']])) $nVals['art'] = 'any';   // "Which art?" is optional (owner, 21 Nov 2026)
    $back = $selfUrl . (str_contains($selfUrl, '?') ? '&' : '?') . 'notified=1#notify';
    if (trim((string) ($_POST['website'] ?? '')) !== '') { header('Location: ' . $back); exit; }   // the hidden robot trap
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $nErr = ['The page was open too long. Please try again.', 'انتهت صلاحية الصفحة. حاول مرة أخرى.'];
    elseif (erReqLimited('course_lead', 3)) $nErr = ['Too many requests from this device. Please try again in an hour.', 'طلبات كثيرة من هذا الجهاز. حاول بعد ساعة.'];
    elseif (erNameProblem($nVals['name'], true) !== '') $nErr = ['Please write your name in letters', 'يرجى كتابة اسمك بالحروف'];
    elseif (!filter_var($nVals['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($nVals['email']) > 190) $nErr = ['Please write a valid email address', 'يرجى كتابة بريد إلكتروني صحيح'];
    elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,29}$/', $nVals['phone'])) $nErr = ['Please enter a valid mobile number', 'يرجى إدخال رقم جوال صالح'];
    elseif ($nVals['city'] !== 'online' && !isset($leadCities[$nVals['city']])) $nErr = ['Please choose a city or Online', 'يرجى اختيار مدينة أو «عن بعد»'];
    else {
        erReqCounted('course_lead');
        $nErr = erCourseLeadSave($inst && $inst['src'] === 'i' ? $inst['id'] : null, $inst && $inst['src'] === 'p' ? $inst['id'] : null,
                                 $nVals['name'], $nVals['email'], $nVals['phone'], erIsAr() ? 'ar' : 'en', $inst['name_en'] ?? '', $inst['name_ar'] ?? '', $nVals['city'], $nVals['art']);
        if (!$nErr) { header('Location: ' . $back); exit; }
    }
}
$notified = isset($_GET['notified']);

/* ---- filters ---- */
const ER_INST_PRICES = ['free' => ['Free', 'مجاني', 0, 0], 'u500' => ['Under 500 SAR', 'أقل من 500 ر.س', 0.01, 499.99],
                        '500-1000' => ['500 to 1,000 SAR', 'من 500 إلى 1,000 ر.س', 500, 1000], 'o1000' => ['Over 1,000 SAR', 'أكثر من 1,000 ر.س', 1000.01, 99999999]];
$fCity = (string) ($_GET['city'] ?? '');
$fLevel = (string) ($_GET['level'] ?? '');
$fPrice = (string) ($_GET['price'] ?? '');
$fArt = (string) ($_GET['art'] ?? '');   // art type (owner, 21 Nov 2026): painting, sculpture or handmade jewellery
if (!isset(ER_COURSE_ARTS[$fArt]) || !erCourseArtReady()) $fArt = '';
if (!isset(ER_COURSE_LEVELS[$fLevel])) $fLevel = '';
if (!isset(ER_INST_PRICES[$fPrice])) $fPrice = '';
if (mb_strlen($fCity) > 120) $fCity = '';
/* More filters inside the "Filter" panel (owner, 25 Nov 2026): in person or online, language, for, attendance, length (and price) */
require_once __DIR__ . '/inst_lib.php';
$fMode = (string) ($_GET['mode'] ?? ''); if (!isset(ER_COURSE_TYPES[$fMode])) $fMode = '';
$fLang = (string) ($_GET['lang_c'] ?? ''); if (!isset(ER_COURSE_LANGS[$fLang])) $fLang = '';
$extraOn = erCourseExtraReady();
$fFor = (string) ($_GET['for'] ?? ''); if (!$extraOn || !isset(ER_COURSE_AUDIENCE[$fFor])) $fFor = '';
$fAtt = (string) ($_GET['att'] ?? ''); if (!$extraOn || !isset(ER_COURSE_ATTENDANCE[$fAtt])) $fAtt = '';
$fLen = (string) ($_GET['len'] ?? ''); if (!isset(ER_COURSE_LENGTH[$fLen])) $fLen = '';
$panelN = count(array_filter([$fMode, $fLang, $fFor, $fAtt, $fLen, $fPrice], fn($x) => $x !== ''));

$base = "c.bookable = 1 AND c.status = 'approved' AND c.is_active = 1 AND i.is_active = 1 AND " . erSignupInstSql('i.') . " AND (c.start_date IS NULL OR c.start_date > CURDATE())";
$courses = []; $cities = [];
try {
    if (!$inst || $inst['src'] === 'i') {
        $cities = $db->query("SELECT i.city_en, MIN(i.city_ar) AS city_ar FROM courses c JOIN institutes i ON i.id = c.institute_id
                              WHERE $base AND c.course_type = 'in_person' AND i.city_en <> '' GROUP BY i.city_en ORDER BY i.city_en")->fetchAll();
        $where = $base; $args = [];
        if ($inst) { $where .= ' AND c.institute_id = :inst'; $args[':inst'] = $inst['id']; }
        if ($fCity === 'online') $where .= " AND c.course_type = 'online'";
        elseif ($fCity !== '') { $where .= " AND c.course_type = 'in_person' AND i.city_en = :city"; $args[':city'] = $fCity; }
        if ($fArt !== '') { $where .= ' AND c.art_type = :art'; $args[':art'] = $fArt; }
        if ($fLevel !== '') { $where .= ' AND c.level = :lvl'; $args[':lvl'] = $fLevel; }
        if ($fPrice !== '') { $where .= ' AND c.price BETWEEN :p1 AND :p2'; $args[':p1'] = ER_INST_PRICES[$fPrice][2] / erVatFactor(); $args[':p2'] = ER_INST_PRICES[$fPrice][3] / erVatFactor(); }
        if ($fMode !== '') { $where .= ' AND c.course_type = :mode'; $args[':mode'] = $fMode; }
        if ($fLang !== '') { $where .= ' AND c.course_lang = :clang'; $args[':clang'] = $fLang; }
        if ($fFor !== '') { $where .= ' AND c.audience = :aud'; $args[':aud'] = $fFor; }
        if ($fAtt !== '') { $where .= ' AND c.attendance = :att'; $args[':att'] = $fAtt; }
        if ($fLen !== '') { $where .= ' AND ' . ($extraOn ? erCourseLengthSql('c') : "(CASE WHEN c.start_date IS NULL THEN 'short' WHEN DATEDIFF(COALESCE(c.end_date, c.start_date), c.start_date) + 1 <= 2 THEN 'workshop' WHEN DATEDIFF(COALESCE(c.end_date, c.start_date), c.start_date) + 1 <= 42 THEN 'short' ELSE 'long' END)") . ' = :len'; $args[':len'] = $fLen; }
        $st = $db->prepare("SELECT c.*, i.name_en AS inst_en, i.name_ar AS inst_ar, i.city_en AS inst_city_en, i.city_ar AS inst_city_ar, i.logo_path AS inst_logo
                            FROM courses c JOIN institutes i ON i.id = c.institute_id WHERE $where ORDER BY (c.start_date IS NULL), c.start_date, c.id LIMIT 300");
        $st->execute($args);
        $courses = $st->fetchAll();
    }
} catch (Throwable $e) { error_log('institutes.php: ' . $e->getMessage()); $courses = []; }
$filtered = $fCity !== '' || $fLevel !== '' || $fPrice !== '' || $fArt !== '' || $panelN > 0;
if ($fCity !== '' && $fCity !== 'online' && !in_array($fCity, array_column($cities, 'city_en'), true)) $cities[] = ['city_en' => $fCity, 'city_ar' => $fCity];
$q = function (array $over = []) use ($inst, $fCity, $fLevel, $fPrice, $fArt, $fMode, $fLang, $fFor, $fAtt, $fLen): string {
    $a = array_filter(array_merge(['i' => $inst && $inst['src'] === 'i' ? $inst['id'] : '', 'p' => $inst && $inst['src'] === 'p' ? $inst['id'] : '', 'city' => $fCity, 'art' => $fArt, 'level' => $fLevel, 'price' => $fPrice,
                                   'mode' => $fMode, 'lang_c' => $fLang, 'for' => $fFor, 'att' => $fAtt, 'len' => $fLen], $over), fn($v) => $v !== '' && $v !== null);
    return 'institutes.php' . ($a ? '?' . http_build_query($a) : '');
};
$PIN = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>';
/* DEMO courses (owner, 20 Nov 2026): only for the signed-in admin, on the main list, never in the database (demo_lib.php).
   They follow the same City, Level and Price filters; nothing can be booked. */
require_once __DIR__ . '/demo_lib.php';
if (!$inst && erDemoOn()) {
    foreach (erDemoCourses() as $dc) {
        if ($dc['course_type'] === 'in_person' && !in_array($dc['inst_city_en'], array_column($cities, 'city_en'), true)) $cities[] = ['city_en' => $dc['inst_city_en'], 'city_ar' => $dc['inst_city_ar']];
        if ($fCity === 'online' && $dc['course_type'] !== 'online') continue;
        if ($fCity !== '' && $fCity !== 'online' && ($dc['course_type'] !== 'in_person' || $dc['inst_city_en'] !== $fCity)) continue;
        if ($fArt !== '' && $dc['art_type'] !== $fArt) continue;
        if ($fLevel !== '' && $dc['level'] !== $fLevel) continue;
        if ($fPrice !== '' && (erGross((float) $dc['price']) < ER_INST_PRICES[$fPrice][2] || erGross((float) $dc['price']) > ER_INST_PRICES[$fPrice][3])) continue;
        if ($fMode !== '' && $dc['course_type'] !== $fMode) continue;
        if ($fLang !== '' && ($dc['course_lang'] ?? 'ar') !== $fLang) continue;
        if ($fFor !== '' && ($dc['audience'] ?? 'all') !== $fFor) continue;
        if ($fAtt !== '' && ($dc['attendance'] ?? 'mixed') !== $fAtt) continue;
        if ($fLen !== '' && erCourseLengthOf($dc) !== $fLen) continue;
        $courses[] = $dc;
    }
}
$n = count($courses);
$instHasCourses = $inst && ($n > 0 || $filtered);   // an institute page with no courses hides its 'courses you can book' line and 'All courses' (21 Nov 2026)
$titleEn = $inst ? $inst['name_en'] . ': courses' : 'Art Institutes';
$titleAr = $inst ? 'دورات ' . $inst['name_ar'] : 'المعاهد الفنية';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?> data-title-en="<?= e($titleEn) ?> · ERTSSAM" data-title-ar="<?= e($titleAr) ?> · ارتسام">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => $titleEn, 'ar' => $titleAr, 'desc_en' => 'Art courses from approved institutes. Book your seat on ERTSSAM.', 'desc_ar' => 'دورات فنية من معاهد معتمدة. احجز مقعدك عبر ارتسام.', 'path' => $inst ? $selfUrl : 'institutes.php', 'noindex' => $preview || $filtered]); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/nav.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/discover.css') ?>">
<script>document.documentElement.classList.add('js')</script><script defer src="<?= erAsset('assets/js/discover.js') ?>"></script>
<style>
/* Art Institutes — layout only; type, colors, buttons and cards come from ertssam.css */
.ci-bar{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:center;gap:var(--space-sm);margin:0 auto var(--space-md);padding:var(--space-sm) var(--space-md);max-width:860px;}
.ci-bar .field{margin:0;min-width:180px;flex:1 1 180px;}
.ci-bar label{font-size:var(--fs-label);font-weight:700;color:var(--color-dark);}
.ci-bar select{width:100%;cursor:pointer;}
.ci-bar .ci-go{flex:0 0 auto;}
.js .ci-bar .ci-go{display:none;}
.ci-more{flex:1 1 100%;}
.ci-more > summary{list-style:none;display:inline-flex;align-items:center;gap:8px;cursor:pointer;}
.ci-more > summary::-webkit-details-marker{display:none;}
.ci-more-btn svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;}
.ci-n{display:inline-grid;place-items:center;min-width:22px;height:22px;border-radius:999px;background:var(--color-primary);color:var(--color-on-primary);font-size:12px;font-weight:700;padding:0 6px;}
.ci-panel{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:var(--space-sm);margin-top:var(--space-sm);padding-top:var(--space-sm);border-top:1px solid var(--calm-line,var(--color-border));}
.ci-panel .field{margin:0;}
.ci-panel-acts{grid-column:1/-1;display:flex;gap:8px;flex-wrap:wrap;}
@media(max-width:1024px){.ci-panel{grid-template-columns:1fr 1fr;}}
@media(max-width:640px){.ci-panel{grid-template-columns:1fr;}}
.result-count{text-align:center;font-size:var(--fs-caption);color:var(--color-dark);width:fit-content;margin:0 auto var(--space-md);padding:6px 16px;border-radius:var(--radius-card);background:var(--studio-glass);}
.c-grid{display:flex;flex-wrap:wrap;justify-content:center;gap:var(--space-md);align-items:stretch;}
.c-grid > .c-card{flex:0 1 calc((100% - 2 * var(--space-md)) / 3);min-width:0;}
.c-card{display:flex;flex-direction:column;gap:var(--space-xs);}
.c-inst{display:flex;align-items:center;gap:var(--space-xs);font-size:var(--fs-caption);color:var(--color-body);}
.c-inst img{width:32px;height:32px;object-fit:contain;border-radius:8px;background:#fff;border:1px solid var(--color-border);}
.c-inst a{color:var(--color-body);text-decoration:none;font-weight:700;}
.c-inst a:hover,.c-inst a:focus-visible{text-decoration:underline;color:var(--color-dark);}
.c-card h2{font-size:var(--fs-subtitle);line-height:1.35;margin:0;}
.c-tags{display:flex;flex-wrap:wrap;gap:6px;}
.c-tag{padding:2px 10px;border-radius:var(--radius-pill);font-size:var(--fs-min);font-weight:700;color:var(--color-accent-dark);background:rgba(var(--rgb-accent),0.08);border:1px solid rgba(var(--rgb-accent),0.2);}
.c-tag svg{width:12px;height:12px;stroke:currentColor;fill:none;stroke-width:2;vertical-align:-1px;margin-inline-end:3px;}
.c-meta{display:flex;flex-direction:column;gap:2px;font-size:var(--fs-caption);color:var(--color-body);margin:0;}
.c-price{font-size:20px;font-weight:800;color:var(--color-dark);margin-top:auto;}
.c-card .btn{align-self:stretch;}
.ci-head{display:flex;align-items:center;gap:var(--space-sm);justify-content:center;}
.ci-head img{width:56px;height:56px;object-fit:contain;border-radius:12px;background:#fff;border:1px solid var(--color-border);}
.ci-city{display:flex;align-items:center;justify-content:center;gap:4px;font-size:var(--fs-caption);color:var(--color-body);margin-top:var(--space-xs);}
.ci-city svg{width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;}
.ci-none{max-width:560px;margin:0 auto;text-align:center;padding:var(--space-lg) var(--space-md);}
.ci-none h2{font-size:var(--fs-subtitle);margin:0 0 var(--space-xs);}
.ci-none > p{margin:0 0 var(--space-md);}
.ci-none{margin-top:var(--space-xl);}.ci-none.ci-first{margin:0 auto var(--space-xl);}   /* clear space from the course cards (owner, 15 Dec 2026) */
@media (min-width:1025px){.ci-more:not([open]){flex:0 0 auto;}}   /* laptops: the Filter button sits at the end of the same row */
.ci-form{text-align:center;margin-top:var(--space-md);}
.ci-form > summary{list-style:none;}
.ci-form > summary::-webkit-details-marker{display:none;}
.ci-form[open] > summary{display:none;}
.ci-form form{text-align:start;}
.ci-form .g2{display:grid;grid-template-columns:1fr 1fr;gap:0 var(--space-sm);}
.ci-back{text-align:center;margin-top:var(--space-md);}
html.dark-mode .ci-priv{color:var(--color-body);}
.c-example{align-self:stretch;margin-top:auto;display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 16px;border-radius:8px;background:#ECEAE8;color:#3D3A38;font-size:14px;font-weight:700;}   /* a demo course: a plain grey label instead of a faded button (owner, 29 Nov 2026) */
html.dark-mode .c-example{background:#33415C;color:#E8EDF3;}   /* the "Privacy Policy" link under Notify me: lighter in dark mode (owner, 16 Nov 2026) */
.ci-trap{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap;}
html.dark-mode .c-card,html.dark-mode .ci-none{background:var(--color-card);}
@media (max-width:1024px){.c-grid > .c-card{flex-basis:calc((100% - var(--space-md)) / 2);}}
@media (max-width:640px){.c-grid > .c-card{flex-basis:100%;}.ci-form .g2{grid-template-columns:1fr;}.ci-bar{padding:var(--space-sm);}.ci-bar .field{flex-basis:100%;}}
</style>
</head>
<body class="er bx bx-3">
<?= erStudioBackdrop('easels-class') /* the easels ready for a class (owner, 6 Nov 2026; back 15 Nov 2026) */ ?>
<div class="bg-wrap" aria-hidden="true"></div>
<div class="veil" aria-hidden="true"></div>

<?php include __DIR__ . '/nav.php'; ?>
<?php if ($preview) echo erHiddenNotice(); ?>

<main>
  <div class="d-wrap">
    <header class="d-head reveal">
      <?php if ($inst): ?>
        <div class="ci-head"><?php if ($inst['logo'] !== '' && erSafeLogo($inst['logo'])): ?><img src="<?= e($inst['logo']) ?>" alt="<?= e('Logo of ' . $inst['name_en'] . ' · شعار ' . $inst['name_ar']) ?>"><?php endif; ?>
          <h1><?= erBi($inst['name_en'], $inst['name_ar']) ?></h1></div>
        <?php if ($inst['city_en'] !== ''): ?><div class="ci-city"><?= $PIN ?><?= erBi($inst['city_en'], $inst['city_ar']) ?></div><?php endif; ?>
        <?php if ($instHasCourses): ?><p><?= erBi('Courses you can book on ERTSSAM', 'دورات يمكنك حجزها عبر ارتسام') ?></p><?php endif; ?>
      <?php else: ?>
        <h1><?= erBi('Art Institutes', 'المعاهد الفنية') ?></h1>
        <p><?= erBi('Art courses from approved institutes. Book your seat on ERTSSAM.', 'دورات فنية من معاهد معتمدة. احجز مقعدك عبر ارتسام') ?></p>
      <?php endif; ?>
    </header>

    <?php if (!$inst || $inst['src'] === 'i'): if ($n > 0 || $filtered): ?>
    <form class="card ci-bar reveal" method="get" action="institutes.php" id="ci-filter">
      <?php if ($inst): ?><input type="hidden" name="i" value="<?= (int) $inst['id'] ?>"><?php endif; ?>
      <div class="field"><label for="f-city"><?= erBi('City', 'المدينة') ?></label>
        <select id="f-city" name="city"><option value=""><?= erIsAr() ? 'كل المدن' : 'All cities' ?></option>
          <?php foreach ($cities as $ct): ?><option value="<?= e($ct['city_en']) ?>"<?= $fCity === $ct['city_en'] ? ' selected' : '' ?>><?= e(erIsAr() ? ($ct['city_ar'] ?: $ct['city_en']) : $ct['city_en']) ?></option><?php endforeach; ?>
          <option value="online"<?= $fCity === 'online' ? ' selected' : '' ?>><?= erIsAr() ? 'عن بعد' : 'Online' ?></option>
        </select></div>
      <?php if (erCourseArtReady()): ?><div class="field"><label for="f-art"><?= erBi('Art type', 'نوع الفن') ?></label>
        <select id="f-art" name="art"><option value=""><?= erIsAr() ? 'كل الأنواع' : 'All types' ?></option>
          <?php foreach (ER_COURSE_ARTS as $k => $l): ?><option value="<?= e($k) ?>"<?= $fArt === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $l[1] : $l[0]) ?></option><?php endforeach; ?>
        </select></div><?php endif; ?>
      <div class="field"><label for="f-level"><?= erBi('Level', 'المستوى') ?></label>
        <select id="f-level" name="level"><option value=""><?= erIsAr() ? 'كل المستويات' : 'All levels' ?></option>
          <?php foreach (ER_COURSE_LEVELS as $k => $l): ?><option value="<?= e($k) ?>"<?= $fLevel === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $l[1] : $l[0]) ?></option><?php endforeach; ?>
        </select></div>
      <button class="btn btn-secondary ci-go" type="submit"><?= erBi('Show', 'اعرض') ?></button>
      <details class="ci-more"<?= $panelN ? ' open' : '' ?>>
        <summary class="btn btn-secondary ci-more-btn"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg><?= erBi('Filter', 'تصفية') ?><?= $panelN ? ' <span class="ci-n">' . $panelN . '</span>' : '' ?></summary>
        <div class="ci-panel">
          <?php $sel = function (string $id, string $name, string $label_en, string $label_ar, array $list, string $cur, string $any_en, string $any_ar) { ?>
            <div class="field"><label for="<?= $id ?>"><?= erBi($label_en, $label_ar) ?></label>
              <select id="<?= $id ?>" name="<?= $name ?>"><option value=""><?= e(erIsAr() ? $any_ar : $any_en) ?></option>
                <?php foreach ($list as $k => $l): ?><option value="<?= e($k) ?>"<?= $cur === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $l[1] : $l[0]) ?></option><?php endforeach; ?></select></div>
          <?php };
          $sel('f-mode', 'mode', 'In person or online', 'حضوري أو عن بعد', ER_COURSE_TYPES, $fMode, 'Both', 'الكل');
          $sel('f-lang', 'lang_c', 'Language', 'اللغة', ER_COURSE_LANGS, $fLang, 'Any language', 'أي لغة');
          if ($extraOn) { $sel('f-for', 'for', 'For', 'لمن', ER_COURSE_AUDIENCE, $fFor, 'Anyone', 'الكل');
                          $sel('f-att', 'att', 'Attendance', 'الحضور', ER_COURSE_ATTENDANCE, $fAtt, 'Any', 'الكل'); }
          $sel('f-len', 'len', 'Length', 'المدة', ER_COURSE_LENGTH, $fLen, 'Any length', 'أي مدة');
          $sel('f-price', 'price', 'Price', 'السعر', ER_INST_PRICES, $fPrice, 'Any price', 'أي سعر'); ?>
          <div class="ci-panel-acts"><button class="btn btn-primary" type="submit"><?= erBi('Show results', 'اعرض النتائج') ?></button>
            <a class="btn btn-ghost" href="<?= e($q(['mode' => '', 'lang_c' => '', 'for' => '', 'att' => '', 'len' => '', 'price' => ''])) ?>"><?= erBi('Clear these', 'امسح هذه') ?></a></div>
        </div>
      </details>
    </form>
    <script>/* the three visible lists open the results at once; the Filter panel waits for "Show results" */
    document.getElementById('ci-filter').addEventListener('change',function(e){ if (!e.target.closest('.ci-more')) this.submit(); });</script>
    <?php endif; endif; ?>

    <?php /* only example courses: the explanation and "Notify me" come FIRST, above the examples (owner, 15 Dec 2026; was "No courses right now" under them) */
    $onlyDemo = $courses && !array_filter($courses, fn($c) => empty($c['demo']));   // only demo courses: the "Notify me" form shows too (owner, 29 Nov 2026)
    $showNote = (!$courses && !$filtered) || $onlyDemo; ?>
    <?php ob_start(); ?>
      <div class="card ci-none reveal<?= $onlyDemo ? ' ci-first' : '' ?>" id="notify">
        <h2><?= $onlyDemo ? erBi('Real courses are coming soon', 'الدورات الحقيقية قريبا') : erBi('No courses right now', 'لا توجد دورات حاليا') ?></h2>
        <p><?= $inst ? erBi('Leave your details and we will tell you when ' . $inst['name_en'] . ' opens a course on ERTSSAM.', 'اترك بياناتك ونخبرك عندما يفتح ' . $inst['name_ar'] . ' دورة عبر ارتسام.')
                     : erBi('Leave your details and we will tell you when a new course opens', 'اترك بياناتك ونخبرك عند توفر دورة جديدة') ?></p>
        <?php if ($notified): ?>
          <div class="alert alert-ok" role="status"><?= erBi('Thank you. We will tell you when a course opens.', 'شكرا. سنخبرك عند توفر دورة.') ?></div>
        <?php else: ?>
          <details class="ci-form"<?= $nErr ? ' open' : '' ?>>
            <summary class="btn btn-primary"><?= erBi('Notify me', 'نبّهني عند توفر دورة') ?></summary>
            <?php if ($nErr): ?><div class="alert alert-error" role="alert" style="margin-top:var(--space-sm)"><?= erBi($nErr[0], $nErr[1]) ?></div><?php endif; ?>
            <form method="post" action="<?= e($selfUrl) ?>#notify" style="margin-top:var(--space-sm)"><?= csrfField() ?><input type="hidden" name="do" value="notify">
              <div class="g2">
                <div class="field"><label for="n-name"><?= erBi('Your name', 'اسمك') ?></label><input id="n-name" name="name" required maxlength="150" autocomplete="name" dir="auto" value="<?= e($nVals['name']) ?>"></div>
                <div class="field"><label for="n-phone"><?= erBi('Mobile number', 'رقم الجوال') ?></label><input id="n-phone" name="phone" type="tel" required maxlength="30" autocomplete="tel" dir="ltr" placeholder="+966 5X XXX XXXX" value="<?= e($nVals['phone']) ?>"></div>
              </div>
              <div class="field"><label for="n-email"><?= erBi('Email', 'البريد الإلكتروني') ?></label><input id="n-email" name="email" type="email" required maxlength="190" autocomplete="email" dir="ltr" value="<?= e($nVals['email']) ?>"></div>
              <div class="field"><label for="n-city"><?= erBi('City or Online', 'المدينة أو عن بعد') ?></label>
                <select id="n-city" name="city" required><option value=""><?= erIsAr() ? 'اختر' : 'Choose' ?></option>
                  <?php foreach ($leadCities as $ck => $cv): ?><option value="<?= e($ck) ?>"<?= $nVals['city'] === $ck ? ' selected' : '' ?>><?= e(erIsAr() ? $cv[1] : $cv[0]) ?></option><?php endforeach; ?>
                  <option value="online"<?= $nVals['city'] === 'online' ? ' selected' : '' ?>><?= erIsAr() ? 'عن بعد' : 'Online' ?></option>
                </select></div>
              <div class="field"><label for="n-art"><?= erBi('Which art? (optional)', 'أي فن؟ (اختياري)') ?></label>
                <select id="n-art" name="art"><option value="any"<?= $nVals['art'] === 'any' ? ' selected' : '' ?>><?= erIsAr() ? 'أي فن' : 'Any' ?></option>
                  <?php foreach (ER_COURSE_ARTS as $ak => $aw): ?><option value="<?= e($ak) ?>"<?= $nVals['art'] === $ak ? ' selected' : '' ?>><?= e(erIsAr() ? $aw[1] : $aw[0]) ?></option><?php endforeach; ?>
                </select></div>
              <div class="ci-trap" aria-hidden="true"><label for="n-web"><span class="bi-en">Website</span><span class="bi-ar">الموقع</span></label><input id="n-web" name="website" tabindex="-1" autocomplete="off"></div>
              <p class="mini" style="font-size:var(--fs-caption)"><?= erBi('We use these details only to tell you about courses. See our', 'نستخدم هذه البيانات فقط لإخبارك عن الدورات. اطّلع على') ?> <a class="ci-priv" href="privacy.php"><?= erBi('Privacy Policy', 'سياسة الخصوصية') ?></a>.</p>
              <button class="btn btn-primary" type="submit"><?= erBi('Notify me', 'نبّهني عند توفر دورة') ?></button>
            </form>
          </details>
        <?php endif; ?>
      </div>
    <?php $noteHtml = ob_get_clean(); ?>
    <?php if ($showNote && $onlyDemo) echo $noteHtml; ?>
    <?php if ($n > 0): ?>
      <p class="result-count"><?= erBi($n === 1 ? '1 course' : $n . ' courses', $n === 1 ? 'دورة واحدة' : ($n === 2 ? 'دورتان' : $n . ($n <= 10 ? ' دورات' : ' دورة'))) ?></p>
      <div class="c-grid">
        <?php foreach ($courses as $c):
          [$wEn, $wAr] = erDateRangeBi($c['start_date'], $c['end_date']);
          $lvl = ER_COURSE_LEVELS[$c['level']] ?? ER_COURSE_LEVELS['beginner'];
          $online = $c['course_type'] === 'online';
          $price = (float) $c['price'];
          $left = (int) $c['seats_remaining'];
          $pShow = erGross($price);   // what the student pays: VAT included while active
          $pTxt = number_format($pShow, $pShow == floor($pShow) ? 0 : 2);
        ?>
        <?php $isDemo = !empty($c['demo']); ?>
        <article class="card c-card reveal<?= $isDemo ? ' is-demo' : '' ?>">
          <div class="c-inst"><?php if (trim((string) $c['inst_logo']) !== '' && erSafeLogo((string) $c['inst_logo'])): ?><img loading="lazy" src="<?= e($c['inst_logo']) ?>" alt=""><?php endif; ?>
            <?php if ($isDemo): ?><span><?= erBi($c['inst_en'], $c['inst_ar']) ?></span> <?= erDemoBadge() ?><?php else: ?><a href="institutes.php?i=<?= (int) $c['institute_id'] ?>"><?= erBi((string) ($c['inst_en'] ?: $c['inst_ar']), (string) ($c['inst_ar'] ?: $c['inst_en'])) ?></a><?php endif; ?></div>
          <h2><?= erBi((string) ($c['title_en'] ?: $c['title_ar']), (string) ($c['title_ar'] ?: $c['title_en'])) ?></h2>
          <div class="c-tags">
            <?php if (erCourseArtReady() || $isDemo): $art = ER_COURSE_ARTS[$c['art_type'] ?? ''] ?? ER_COURSE_ARTS['painting']; ?><span class="c-tag c-art"><?= erBi($art[0], $art[1]) ?></span><?php endif; ?>
            <?php if ($price <= 0): ?><?= erFreeBadge('Free', 'مجانية') ?><?php endif; /* a free course (owner, 27 Nov 2026) */ ?>
            <span class="c-tag"><?= erBi($lvl[0], $lvl[1]) ?></span>
            <span class="c-tag"><?php if ($online): ?><?= erBi('Online', 'عن بعد') ?><?php else: ?><?= $PIN ?><?= erBi((string) ($c['inst_city_en'] ?: $c['inst_city_ar']), (string) ($c['inst_city_ar'] ?: $c['inst_city_en'])) ?><?php endif; ?></span>
          </div>
          <p class="c-meta"><span><?= erBi($wEn, $wAr) ?></span>
            <span><?= $left > 0 ? erBi($left === 1 ? '1 seat left' : $left . ' seats left', $left === 1 ? 'بقي مقعد واحد' : 'متبق ' . $left . ' مقاعد') : erBi('Full', 'اكتمل العدد') ?></span></p>
          <div class="c-price"><?= $price > 0 ? erBi($pTxt . ' SAR', $pTxt . ' ر.س') . erVatTag() : erBi('Free', 'مجاني') ?></div>
          <?php if ($isDemo): ?><span class="c-example"<?php if (erDemoNoteFor()): ?> title="<?= e(erIsAr() ? ER_DEMO_NOTE[1] : ER_DEMO_NOTE[0]) ?>"<?php endif; ?>><?= erBi('Example course', 'دورة تجريبية') ?></span>
          <?php else: ?><a class="btn btn-primary" href="course.php?id=<?= (int) $c['id'] ?>"><?= erBi('View the course', 'عرض الدورة') ?></a><?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div>
    <?php elseif ($filtered): ?>
      <div class="card empty-state d-empty reveal">
        <?= erBi('No courses match these choices. Try another city, level or price.', 'لا توجد دورات تطابق هذه الاختيارات. جرّب مدينة أو مستوى أو سعرا آخر.') ?>
        <div><a class="btn btn-secondary" href="<?= e($q(['city' => '', 'art' => '', 'level' => '', 'price' => '', 'mode' => '', 'lang_c' => '', 'for' => '', 'att' => '', 'len' => ''])) ?>"><?= erBi('Show all courses', 'اعرض كل الدورات') ?></a></div>
      </div>
    <?php endif; ?>
    <?php if ($showNote && !$onlyDemo) echo $noteHtml; ?>

    <?php if ($inst): ?><p class="ci-back"><?php if ($instHasCourses): ?><a class="btn btn-secondary" href="institutes.php"><?= erBi('All courses', 'كل الدورات') ?></a><?php endif; ?>
      <a class="btn btn-secondary" href="art_map.php?tab=institutes"><?= erBi('Institutes on the Art Map', 'المعاهد في وجهات الفن') ?></a></p><?php endif; ?>
  </div>
</main>

<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
