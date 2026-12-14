<?php
require_once __DIR__ . '/studio_lib.php';   // the studio photo behind the page
/* =====================================================================
 *  articles_list.php — all published articles of one type, for everyone
 *  ?type=event | artist_spotlight | art_education
 *  Tables: articles, article_images, photo_consents (see article_lib.php)
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; erPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/article_lib.php';

$TYPES = erArticleTypes();
$type  = (string) ($_GET['type'] ?? 'event');
if (!isset($TYPES[$type])) $type = 'event';
/* Artist Spotlights hidden for now, to bring back later (6 Nov 2026): 404 for visitors, a preview for the admin */
require_once __DIR__ . '/gallery_lib.php';
$erHidPrev = $type === 'artist_spotlight' ? erHiddenPageGate('spotlights') : false;
if (!erSpotlightsOn() && !$erHidPrev) unset($TYPES['artist_spotlight']);

$PAGE = [
    'event' => [
        'sub' => ['Exhibitions and art gatherings from around the world. Chosen with care by the ERTSSAM team.',
                  'معارض وملتقيات فنية من حول العالم. يختارها فريق ارتسام بعناية.'],
        'empty' => ['No events yet. We are finding the next ones for you right now.',
                    'لا توجد ملتقيات بعد. نبحث لك الآن عن القادمة.'],
    ],
    'artist_spotlight' => [
        'sub' => ['Meet the artists behind the work. Their stories, their hands, their journeys.',
                  'تعرّف على الفنانين خلف الأعمال. حكاياتهم، وأيديهم، ورحلاتهم.'],
        'empty' => ['The first artist stories are being written. They are worth the wait.',
                    'نكتب الآن أولى حكايات الفنانين. وتستحق الانتظار.'],
    ],
    'art_education' => [
        'sub' => ['Guides for buying and caring for art',
                  'أدلة لشراء الفن والعناية به'],   // owner, 13 Nov 2026
        'empty' => ['Our first lessons are almost ready. Come back soon and learn with us.',
                    'دروسنا الأولى أوشكت أن تجهز. عد قريبا وتعلّم معنا.'],
    ],
];

$items = []; $authors = [];
/* Art Events: "Free entry" (owner, 27 Nov 2026): a badge on free events and a "Free entry only" filter (?free=1) */
$freeOn = $type === 'event' && erArticlesReady() && erHasColumn('articles', 'free_entry');
$free = $freeOn && !empty($_GET['free']);
if (erArticlesReady()) {
    try {
        /* events: running now first, then the soonest coming, then past ones (owner, 15 Dec 2026; was newest start first) */
        $order = $type === 'event' ? "CASE WHEN a.event_start_date <= CURDATE() AND COALESCE(a.event_end_date, a.event_start_date) >= CURDATE() THEN 0 WHEN a.event_start_date > CURDATE() THEN 1 ELSE 2 END,
                  CASE WHEN a.event_start_date > CURDATE() THEN a.event_start_date END ASC, a.event_start_date DESC, a.id DESC" : 'a.published_at DESC, a.id DESC';
        $st = getDB()->prepare('SELECT a.slug, a.title_en, a.title_ar, a.cover_image_path, a.published_at, a.event_start_date, a.event_end_date,
                                       a.event_location_en, a.event_location_ar, a.author_user_id' . ($freeOn ? ', a.free_entry' : '') . '
                                FROM articles a WHERE a.type = :t AND ' . erArticlePublicSql('a') . ($free ? ' AND a.free_entry = 1' : '') . ' ORDER BY ' . $order . ' LIMIT 200');
        $st->execute([':t' => $type]);
        $items = $st->fetchAll();
        $authors = erArticleAuthors(array_column($items, 'author_user_id'));   // artist or institute names on the cards (owner, 16 Nov 2026)
    } catch (Throwable $e) {
        error_log('articles_list: ' . $e->getMessage());
        $items = [];
    }
}

/* DEMO articles (owner, 20 Nov 2026): only for the signed-in admin, never in the database (demo_lib.php) */
require_once __DIR__ . '/demo_lib.php';
if (erDemoOn()) $items = array_merge($items, array_values(array_filter(erDemoArticles($type), fn($d) => !$free || !empty($d['free_entry']))));
[$tEn, $tAr] = $TYPES[$type];
$titleEn = $tEn . ' · ERTSSAM';
$titleAr = $tAr . ' · ارتسام';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?> data-title-en="<?= e($titleEn) ?>" data-title-ar="<?= e($titleAr) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => $tEn, 'ar' => $tAr, 'desc_en' => $PAGE[$type]['sub'][0], 'desc_ar' => $PAGE[$type]['sub'][1], 'path' => 'articles_list.php?type=' . $type]); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/nav.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/discover.css') ?>">
<script>document.documentElement.classList.add('js')</script><script defer src="<?= erAsset('assets/js/discover.js') ?>"></script>
<style>
/* no card alone on a row (owner, 13 Nov 2026): when 4 per row would leave one card alone (5, 9, 13 …),
   3 per row with the last row in the middle */
.a-grid.a-even{display:flex;flex-wrap:wrap;justify-content:center;}
.a-by{font-size:var(--fs-caption);font-weight:700;color:var(--color-dark);}   /* the author: an artist or an institute (16 Nov 2026) */
.a-grid.a-even > .a-card{flex:0 1 calc((100% - 2 * var(--space-md)) / 3);min-width:0;}
@media (max-width:768px){.a-grid.a-even > .a-card{flex-basis:calc((100% - var(--space-sm)) / 2);}}
@media (max-width:560px){.a-grid.a-even > .a-card{flex-basis:100%;}}
.a-card .er-free{align-self:flex-start;}
/* "Free entry only" (owner, 27 Nov 2026): one slim white rounded bar, like the other filter bars */
.ev-bar{display:flex;justify-content:center;margin:0 auto var(--space-lg);}
.ev-bar form{display:inline-flex;align-items:center;gap:var(--space-xs);padding:6px 16px;border-radius:var(--radius-pill);background:var(--color-card);border:1px solid var(--calm-line, var(--color-border));box-shadow:0 6px 24px rgba(0,0,0,.08);}
.ev-free{display:inline-flex;align-items:center;gap:8px;min-height:36px;font-size:var(--fs-caption);font-weight:700;color:var(--color-dark);cursor:pointer;}
.ev-free input{width:18px;height:18px;margin:0;accent-color:var(--color-accent);}
</style>
</head>
<body class="er">
<?= erStudioBackdrop($type === 'art_education' ? 'open-books' : ($type === 'event' ? 'events-hall' : 'museum-walk')) /* the owner's wide photos: Art Education the open books (6 Nov 2026), Art Events the hall with posters (7 Nov 2026), the hidden Spotlights still the museum hall */ ?>
<div class="bg-wrap" aria-hidden="true"></div>
<div class="veil" aria-hidden="true"></div>

<?php include __DIR__ . '/nav.php'; ?>
<?php if ($erHidPrev) echo erHiddenNotice(); ?>

<main>
  <div class="d-wrap">
    <header class="d-head reveal">
      <h1><?= erBi($tEn, $tAr) ?></h1>
      <p><?= erBi($PAGE[$type]['sub'][0], $PAGE[$type]['sub'][1]) ?></p>
    </header>

    <?php /* no type tabs and no Discover badge here (owner, 6 Nov 2026): Art Events and Art Education are in the top menu */ ?>
    <?php if ($freeOn): ?>
    <div class="ev-bar" id="results"><form method="get" action="articles_list.php#results"><input type="hidden" name="type" value="event">
      <label class="ev-free"><input type="checkbox" name="free" value="1"<?= $free ? ' checked' : '' ?> onchange="this.form.submit()"> <?= erBi('Free entry only', 'الدخول المجاني فقط') ?></label>
      <noscript><button class="btn btn-secondary btn-sm" type="submit"><?= erBi('Show', 'عرض') ?></button></noscript>
    </form></div>
    <?php endif; ?>

    <?php if (!$items && $free): ?>
      <div class="card empty-state d-empty reveal">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
        <?= erBi('No free events right now. We add them as soon as we find them.', 'لا توجد ملتقيات مجانية الآن. نضيفها فور أن نجدها.') ?>
        <div><a class="btn btn-secondary" href="articles_list.php?type=event#results"><?= erBi('Show all events', 'اعرض كل الملتقيات') ?></a></div>
      </div>
    <?php elseif (!$items): ?>
      <div class="card empty-state d-empty reveal">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
        <?= erBi($PAGE[$type]['empty'][0], $PAGE[$type]['empty'][1]) ?>
        <div><a class="btn btn-primary" href="marketplace.php"><?= erBi('Explore Gallery', 'استكشف المعرض') ?></a></div>
      </div>
    <?php else: ?>
      <div class="a-grid<?= count($items) > 1 && count($items) % 4 === 1 ? ' a-even' : '' ?>">
        <?php foreach ($items as $it):
          [$dEn, $dAr] = $type === 'event' ? erDateRangeBi($it['event_start_date'], $it['event_end_date']) : erDateBi($it['published_at']);
          $cover = (string) $it['cover_image_path']; $isDemo = !empty($it['demo']);
        ?>
        <a class="card card-hover a-card reveal<?= $isDemo ? ' is-demo' : '' ?>" href="article.php?slug=<?= e(rawurlencode($it['slug'])) ?>">
          <?php if ($isDemo): ?><span class="card-media"><img loading="lazy" src="<?= e($cover) ?>" alt="<?= e($it['title_en'] . ' · ' . $it['title_ar']) ?>"><?= erDemoBadge() ?></span>
          <?php elseif ($cover !== '' && erSafeArticlePath($cover)): ?>
            <span class="card-media"><img loading="lazy" src="<?= e($cover) ?>" alt="<?= e($it['title_en'] . ' · ' . $it['title_ar']) ?>"></span>
          <?php else: ?>
            <span class="card-media none" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3c-4.97 0-9 3.58-9 8 0 4.4 3.5 8 8 8 1 0 1.5-.6 1.5-1.4 0-.8-.6-1.1-.6-1.9 0-.8.6-1.4 1.4-1.4H15c3.3 0 6-2.3 6-5.3C21 5.9 17 3 12 3z"/><circle cx="7.5" cy="10.5" r="1"/><circle cx="11" cy="7" r="1"/><circle cx="15.5" cy="8" r="1"/></svg></span>
          <?php endif; ?>
          <span class="a-body">
            <?php if ($type === 'event' && !empty($it['event_start_date']) && $it['event_start_date'] <= date('Y-m-d') && (string) ($it['event_end_date'] ?: $it['event_start_date']) >= date('Y-m-d')): ?><span class="a-now"><?= erBi('On now', 'يقام الآن') ?></span><?php endif; /* owner, 15 Dec 2026 */ ?>
            <?php if ($type === 'event' && !empty($it['free_entry'])): ?><?= erFreeBadge() ?><?php endif; ?>
            <span class="a-title"><?= erBi($it['title_en'], $it['title_ar']) ?></span>
            <?php if ($au = ($authors[(int) ($it['author_user_id'] ?? 0)] ?? null)): ?><span class="a-by"><?= erBi('By ', 'بقلم ') ?><?= erBiName($au['en'], $au['ar']) ?></span><?php endif; ?>
            <span class="a-date"><?= erBi($dEn, $dAr) ?><?php if ($type === 'event' && ($it['event_location_en'] !== '' || $it['event_location_ar'] !== '')): ?> · <?= erBi($it['event_location_en'], $it['event_location_ar']) ?><?php endif; ?></span>
            <span class="a-more"><?= erBi('Read more →', 'اقرأ المزيد ←') ?></span>
          </span>
        </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
