<?php
/* =====================================================================
 *  artwork.php — one artwork's own page (artwork.php?id=N), for sharing.
 *  When the link is shared on WhatsApp, X and others, the preview shows
 *  the artwork photo, its title and the artist (seo_lib.php).
 *  Shows: the photo, titles, artist, type, price, description, the
 *  Creation Journey, a heart (favorites), "I’m Interested" (opens the
 *  artwork's window in the Gallery) and a way back to the Gallery.
 *  Only artworks a visitor can see in the Gallery; others get the
 *  friendly "not found" page.
 *  Also: the artwork details (medium, size, year, original or print), the
 *  "Certified authentic" badge with its verify link, and the rights statement.
 *  Tables: artworks, users, artwork_stages, artwork_colors, favorites, certificates
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; erPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/artwork_lib.php';
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/seo_lib.php';
require_once __DIR__ . '/cert_lib.php';
$ART_TYPES = require __DIR__ . '/art_types.php';

$id = (int) ($_GET['id'] ?? 0);
$aw = null;
if ($id > 0) {
    require_once __DIR__ . '/gallery_lib.php';
    $st = getDB()->prepare("SELECT a.*, " . erArtistNameSql('u') . ", " . erVerifiedSql('u') . " AS artist_verified FROM artworks a JOIN users u ON u.id = a.artist_id
                            WHERE a.id = :id AND a.is_approved = 1 AND a.status IN ('available','auction') AND u.is_banned = 0" . erNotDraftSql('a') . erNoTestSql('u.id'));
    $st->execute([':id' => $id]);
    $aw = $st->fetch() ?: null;
}
if (!$aw) { http_response_code(404); require __DIR__ . '/404.php'; exit; }

require_once __DIR__ . '/lang_lib.php';
$ar   = erIsAr();
$img  = erImgSrc((string) $aw['image_url']);
$big  = $img !== '' ? erImgSized($img, 1600) : '';
$tEn  = (string) ($aw['title_en'] ?: $aw['title_ar']);
$tAr  = (string) ($aw['title_ar'] ?: $aw['title_en']);
$type = $ART_TYPES[$aw['type']] ?? null;
$stages = erGetStagesFor([$id])[$id] ?? [];
$colors = erGetColorsFor([$id])[$id] ?? [];
$journey = erJourneyHtml($stages, $colors, (string) $aw['type'], $ART_TYPES);
$viewer  = isLoggedIn() ? currentUser() : null;
$isBuyer = $viewer && ($viewer['role'] ?? '') === 'collector';
$showFav = (!$viewer || $isBuyer) && erHasTable('favorites');
$faved   = $isBuyer && in_array($id, erFavIds((int) $viewer['id']), true);
require_once __DIR__ . '/vat_lib.php';
$price   = number_format(erGross((float) $aw['price']));   // VAT included while VAT is active (owner, 28 Nov 2026)
$descEn  = 'By ' . $aw['artist_en'] . ' · ' . $price . ' SAR' . ($type ? ' · ' . $type['en'] : '') . '. Made by hand, on ERTSSAM.';
$descAr  = 'بواسطة ' . $aw['artist_ar'] . ' · ' . $price . ' ر.س' . ($type ? ' · ' . $type['ar'] : '') . '. صُنع باليد، في ارتسام.';
$share   = $img !== '' ? erImgSized($img, 800) : '';
$cert = erCertForArtwork($id);
require_once __DIR__ . '/order_lib.php';
$canBuyOn = erArtworkBuyOn();
$canBuy = $aw['status'] === 'available' && (float) $aw['price'] > 0 && (!$viewer || (int) $viewer['id'] !== (int) $aw['artist_id']) && $canBuyOn;   // "Buy": only once payments are on (owner, 15 Dec 2026)
$galleryLink = 'marketplace.php?show=' . $id . ($ar ? '&lang=ar' : '') . '#artwork-' . $id;
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php erSeo(['en' => $tEn, 'ar' => $tAr, 'desc_en' => $descEn, 'desc_ar' => $descAr, 'image' => $share, 'path' => 'artwork.php?id=' . $id, 'type' => 'article']); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<?php if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'ar'], true)): ?><script>try { localStorage.setItem('lang', <?= json_encode($_GET['lang']) ?>); } catch (e) {}</script><?php endif; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/proof.css') ?>">
<?php if ($big !== ''): $pmid = erImgSized($img, 800); ?><link rel="preload" as="image" href="<?= e($big) ?>"<?= $pmid !== $img && $pmid !== $big ? ' imagesrcset="' . e($pmid) . ' 800w, ' . e($big) . ' 1600w" imagesizes="(max-width: 860px) 100vw, 55vw"' : '' ?>><?php endif; ?>
<style>
.aw-page{position:relative;z-index:10;max-width:1100px;margin:0 auto;padding:calc(var(--nav-h) + var(--space-lg)) var(--space-sm) var(--space-2xl);display:grid;grid-template-columns:1.2fr 1fr;gap:var(--space-lg);align-items:start;}
.aw-photo{position:relative;border-radius:var(--radius-card);overflow:hidden;background:var(--color-frame);border:1px solid var(--color-border);aspect-ratio:4/3;}
.aw-photo img{width:100%;height:100%;object-fit:contain;display:block;}
.aw-photo img[hidden]{display:none;}
.aw-info h1{font-size:var(--fs-section);margin:0 0 4px;}
.aw-info .by{font-size:15px;margin:0 0 var(--space-sm);}
.aw-info .row{display:flex;gap:var(--space-xs);flex-wrap:wrap;align-items:center;margin-bottom:var(--space-sm);}
.aw-info .price{font-size:var(--fs-card);font-weight:700;color:var(--color-dark);margin:var(--space-sm) 0 4px;}
.aw-info .aw-next{font-size:var(--fs-caption);color:var(--color-body);margin:0 0 var(--space-sm);}
.aw-info .desc{color:var(--color-body);white-space:pre-line;}
.aw-acts{display:flex;gap:var(--space-xs);flex-wrap:wrap;align-items:center;margin-top:var(--space-md);}
.aw-journey{grid-column:1 / -1;}
.aw-facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--space-xs) var(--space-sm);margin:0 0 var(--space-sm);}
.aw-facts div{min-width:0;}
.aw-facts dt{font-size:var(--fs-caption);font-weight:700;color:var(--color-body);}
.aw-facts dd{margin:0;font-size:15px;color:var(--color-dark);overflow-wrap:anywhere;}
.aw-cert{margin:0 0 var(--space-sm);}
@media(max-width:860px){.aw-page{grid-template-columns:minmax(0,1fr);padding-top:calc(var(--nav-h) + var(--space-md));}}
</style>
</head>
<body>
<div class="bg-wrap"></div>
<div class="overlay"></div>
<?php include __DIR__ . '/nav.php'; ?>
<main class="aw-page">
  <div class="aw-photo">
    <?php if ($img !== ''): ?>
      <?php $mid = erImgSized($img, 800); /* phones pick the 800 copy when it is enough for their screen */ ?>
      <img src="<?= e($big) ?>"<?= $mid !== $img && $mid !== $big ? ' srcset="' . e($mid) . ' 800w, ' . e($big) . ' 1600w" sizes="(max-width: 860px) 100vw, 55vw"' : '' ?> alt="<?= e($tEn . ' · ' . $tAr) ?>" fetchpriority="high" decoding="async"<?= erImgFallbackAttrs($img, $big) ?>><?= erImgPlaceholder(true) ?>
    <?php else: ?><?= erImgPlaceholder(false) ?><?php endif; ?>
    <?php if ($showFav): ?><button type="button" class="fav-btn" data-fav="<?= $id ?>" aria-pressed="<?= $faved ? 'true' : 'false' ?>" aria-label="<?= $faved ? 'Remove from favorites · أزل من المفضلة' : 'Save to favorites · احفظ في المفضلة' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5s-7.5-4.6-9.3-9.2C1.4 7.9 3.6 4.5 7 4.5c2 0 3.6 1.1 5 2.9 1.4-1.8 3-2.9 5-2.9 3.4 0 5.6 3.4 4.3 6.8-1.8 4.6-9.3 9.2-9.3 9.2z"/></svg></button><?php endif; ?>
  </div>
  <div class="aw-info card">
    <h1><?= erBi($tEn, $tAr) ?></h1>
    <p class="by"><a href="artist_dashboard.php?id=<?= (int) $aw['artist_id'] ?>"><?= erBiName($aw['artist_en'], $aw['artist_ar'], 'by', 'بواسطة') ?></a><?php if ((int) ($aw['artist_verified'] ?? 0) === 1): ?> <?= erVerifiedBadge() ?><?php endif; ?></p>
    <div class="row">
      <?php if ($type): ?><span class="type-pill"><?= erBi($type['en'], $type['ar']) ?></span><?php endif; ?>
      <?php if (erHasJourney($stages)): ?><span class="human-badge"><?= erBi('✦ A Real Touch', '✦ لمسة حقيقية') ?></span><?php endif; ?>
      <?php if ($aw['status'] === 'auction'): ?><span class="type-pill"><?= erBi('Auction', 'مزاد') ?></span><?php endif; ?>
    </div>
    <div class="price"><?= $price ?> <?= erBi('SAR', 'ر.س') ?><?= erVatTag() ?></div>
    <?php if (!$canBuyOn): /* only while payments are off (owner, 15 Dec 2026) */ ?><p class="aw-next"><?= erBi(ER_BUY_NEXT[0], ER_BUY_NEXT[1]) ?></p><?php endif; ?>
    <?php if (trim((string) ($aw['medium'] ?? '')) !== '' || (float) ($aw['width_cm'] ?? 0) > 0 || !empty($aw['edition_type'])): ?>
    <dl class="aw-facts">
      <?php if (trim((string) ($aw['medium'] ?? '')) !== ''): [$mE, $mA] = erMediumWords((string) $aw['medium']); ?><div><dt><?= erBi('Medium', 'الخامة') ?></dt><dd dir="auto"><?= erBi($mE, $mA) ?></dd></div><?php endif; ?>
      <?php if ($szw = erArtworkSizeWords($aw)): [$sE, $sA] = $szw; ?><div><dt><?= erBi('Size', 'المقاس') ?></dt><dd><?= erBi($sE, $sA) ?></dd></div><?php endif; ?>
      <?php if ((int) ($aw['year_made'] ?? 0) > 0): ?><div><dt><?= erBi('Year', 'السنة') ?></dt><dd><?= (int) $aw['year_made'] ?></dd></div><?php endif; ?>
      <?php if (!empty($aw['edition_type'])): [$eE, $eA] = erCertEdition($aw['edition_type'], $aw['edition_number'], $aw['edition_size']); ?><div><dt><?= erBi('Type', 'النوع') ?></dt><dd><?= erBi($eE, $eA) ?></dd></div><?php endif; ?>
    </dl>
    <?php endif; ?>
    <?php if ($cert): ?><p class="aw-cert"><?= erCertBadgeHtml($cert) ?></p><?php endif; ?>
    <?php if (trim((string) $aw['description_en']) !== '' || trim((string) $aw['description_ar']) !== ''): ?>
      <p class="desc"><span class="bi-en" lang="en"><?= e((string) ($aw['description_en'] ?: $aw['description_ar'])) ?></span><span class="bi-ar" lang="ar"><?= e((string) ($aw['description_ar'] ?: $aw['description_en'])) ?></span></p>
    <?php endif; ?>
    <div class="aw-acts">
      <?php if ($canBuy): ?><a class="btn btn-accent" href="checkout.php?artwork=<?= $id ?>" rel="nofollow" data-no-prefetch><?= erBi('Buy', 'اشترِ') ?></a><?php endif; ?>
      <a class="btn btn-primary" href="<?= e($galleryLink) ?>"><?= erBi('I’m Interested', 'أنا مهتم') ?></a>
      <?php require_once __DIR__ . '/gallery_lib.php'; if (erGiftsPageOn()): /* Gifts hidden for now (6 Nov 2026) */ ?><a class="btn btn-secondary" href="gifts.php?artwork=<?= (int) $aw['id'] ?>"><?= erBi('Give it as a gift', 'قدّمه هدية') ?></a><?php endif; ?>
      <a class="btn btn-secondary" href="marketplace.php<?= $ar ? '?lang=ar' : '' ?>"><?= erBi('See more in the Gallery', 'شاهد المزيد في المعرض') ?></a>
    </div>
    <p class="rights-note"><?= erBi(ER_CERT_RIGHTS[0], ER_CERT_RIGHTS[1]) ?></p>
  </div>
  <?php if ($journey !== ''): ?><section class="aw-journey card"><?= $journey ?></section><?php endif; ?>
</main>
<script>
function tgl(){ var ar = document.documentElement.getAttribute('dir') !== 'rtl';
  document.documentElement.setAttribute('dir', ar ? 'rtl' : 'ltr'); document.documentElement.setAttribute('lang', ar ? 'ar' : 'en'); }
(function(){ var v = document.querySelector('.bg-video'); if (!v) return; var on = function(){ v.classList.add('on'); };
  v.addEventListener('canplay', on, {once:true}); v.addEventListener('playing', on, {once:true}); v.play().catch(function(){}); })();
<?php if ($showFav): ?>
window.ER_FAV = { buyer: <?= $isBuyer ? 'true' : 'false' ?>, csrf: <?= json_encode(csrfToken()) ?>, ids: <?= $faved ? '["' . $id . '"]' : '[]' ?>,
  labels: { on: 'Save to favorites · احفظ في المفضلة', off: 'Remove from favorites · أزل من المفضلة' },
  login: function(id){ location.href = 'login.php?next=' + encodeURIComponent('artwork.php?id=' + id); } };
<?php endif; ?>
</script>
<?php if ($showFav): ?><script src="<?= erAsset('assets/js/favorites.js') ?>"></script><?php endif; ?>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
