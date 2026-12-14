<?php
/* =====================================================================
 *  legal_lib.php — the shared layout of the Privacy Policy (privacy.php)
 *  and Terms of Use (terms.php). The "Draft, under review" banner was removed on
 *  11 Nov 2026 (owner); "Last updated" shows on top instead.
 *  erLegalPage($meta, $sections) prints the whole page. Each section is
 *  ['id', 'Heading EN', 'العنوان', [English paragraphs], [Arabic paragraphs]].
 *  A paragraph that starts with "- " is shown as a list item.
 *  Both languages are in the page (good for search engines); the one that
 *  matches the page direction is shown (bi-en / bi-ar in ertssam.css).
 *  Tables: none
 * ===================================================================== */
require_once __DIR__ . '/artwork_lib.php';

define('ER_LEGAL_CONTACT', erContactEmail());   // one setting: er_paths.php

function erLegalBlock(array $paras): string {
    $out = ''; $inList = false;
    foreach ($paras as $p) {
        if (strncmp($p, '- ', 2) === 0) {
            if (!$inList) { $out .= '<ul>'; $inList = true; }
            $out .= '<li>' . e(substr($p, 2)) . '</li>';
        } else {
            if ($inList) { $out .= '</ul>'; $inList = false; }
            $out .= '<p>' . e($p) . '</p>';
        }
    }
    return $out . ($inList ? '</ul>' : '');
}

function erLegalPage(array $meta, array $sections): void {
    require_once __DIR__ . '/lang_lib.php';
    $ar = erIsAr();
    $other = $meta['other'];   // [file, EN title, AR title]
    ?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => $meta['title_en'], 'ar' => $meta['title_ar'], 'desc_en' => $meta['desc_en'], 'desc_ar' => $meta['desc_ar'], 'path' => $meta['path']]); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<?php if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'ar'], true)): ?><script>try { localStorage.setItem('lang', <?= json_encode($_GET['lang']) ?>); } catch (e) {}</script><?php endif; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
.legal{position:relative;z-index:10;max-width:820px;margin:0 auto;padding:calc(var(--nav-h) + var(--space-xl)) var(--space-sm) var(--space-2xl);}
.legal h1{font-size:var(--fs-section);margin:0 0 var(--space-xs);}
.legal .lead{font-size:var(--fs-subtitle);color:var(--color-body);margin:0 0 var(--space-md);}
.legal .updated{font-size:var(--fs-caption);font-weight:600;color:var(--color-body);margin:0 0 var(--space-md);}
.legal .card{padding:var(--space-lg);}
.legal .card.lg-head{width:fit-content;max-width:min(620px,100%);margin:0 auto var(--space-md);padding:18px 26px;text-align:center;}
.legal .lg-head h1{font-size:clamp(28px,3vw,40px);margin:0 0 6px;}
.legal .lg-head .lead{font-size:15px;margin:0 0 6px;}
.legal .lg-head .updated{margin:0;}
.legal .lg-head + .toc{justify-content:center;}
.toc{margin:0 0 var(--space-md);padding:0;list-style:none;display:flex;flex-wrap:wrap;gap:6px;}
.toc a{display:inline-block;padding:6px 12px;border:1px solid var(--color-border-strong);border-radius:var(--radius-pill);font-size:var(--fs-caption);font-weight:600;color:var(--color-dark);text-decoration:none;background:var(--color-surface);}
.toc a:hover{border-color:var(--color-dark);}
.legal section{scroll-margin-top:calc(var(--nav-h) + 16px);padding:var(--space-sm) 0;border-bottom:1px solid var(--color-border);}
.legal section:last-child{border-bottom:0;}
.legal h2{font-size:var(--fs-subtitle);margin:0 0 var(--space-xs);}
.legal p,.legal li{font-size:16px;line-height:1.6;color:var(--color-body);}
html[dir="rtl"] .legal p,html[dir="rtl"] .legal li{line-height:1.7;}
.legal ul{margin:0 0 var(--space-sm);padding-inline-start:22px;}
.legal .next{display:flex;gap:var(--space-xs);flex-wrap:wrap;margin-top:var(--space-md);}
@media(max-width:768px){.legal{padding:calc(var(--nav-h) + var(--space-md)) var(--space-sm) var(--space-xl);}.legal .card{padding:var(--space-md);}}
</style>
</head>
<body>
<?php if (!empty($meta['photo'])) { require_once __DIR__ . '/studio_lib.php'; echo erStudioBackdrop($meta['photo']); }   /* the page's photo: Terms the pen and paper, Privacy the wax seal (owner, 15 Nov 2026) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>
<?php include __DIR__ . '/nav.php'; ?>
<main class="legal">
  <?php if (!empty($meta['centered_head'])): /* the same centred title card as the other pages (owner, 13 Nov 2026) */ ?><header class="card lg-head"><?php endif; ?>
  <h1><?= erBi($meta['title_en'], $meta['title_ar']) ?></h1>
  <p class="lead"><?= erBi($meta['lead_en'], $meta['lead_ar']) ?></p>
  <p class="updated"><?= erBi('Last updated: ' . $meta['updated_en'], 'آخر تحديث: ' . $meta['updated_ar']) ?></p>
  <?php if (!empty($meta['centered_head'])): ?></header><?php endif; ?>
  <ul class="toc" aria-label="Contents · المحتويات">
    <?php foreach ($sections as $s): ?><li><a href="#<?= e($s[0]) ?>"><?= erBi($s[1], $s[2]) ?></a></li><?php endforeach; ?>
  </ul>
  <div class="card">
    <?php foreach ($sections as $s): ?>
    <section id="<?= e($s[0]) ?>">
      <h2><?= erBi($s[1], $s[2]) ?></h2>
      <?php if (isset($s[5])): /* a section made of our own ready HTML, e.g. the booking rules with their source links (booking_lib.php, 14 Nov 2026) */ echo $s[5]; else: ?>
      <div class="bi-en" lang="en"><?= erLegalBlock($s[3]) ?></div>
      <div class="bi-ar" lang="ar"><?= erLegalBlock($s[4]) ?></div>
      <?php endif; ?>
    </section>
    <?php endforeach; ?>
  </div>
  <div class="next">
    <a class="btn btn-primary" href="marketplace.php"><?= erBi('Explore the Gallery', 'استكشف المعرض') ?></a>
    <a class="btn btn-secondary" href="<?= e($other[0]) ?>"><?= erBi($other[1], $other[2]) ?></a>
    <a class="btn btn-ghost" href="mailto:<?= ER_LEGAL_CONTACT ?>"><?= erBi('Write to us', 'راسلنا') ?></a>
  </div>
</main>
<script>
function tgl(){ var ar = document.documentElement.getAttribute('dir') !== 'rtl';
  document.documentElement.setAttribute('dir', ar ? 'rtl' : 'ltr'); document.documentElement.setAttribute('lang', ar ? 'ar' : 'en'); }
(function(){ var v = document.querySelector('.bg-video'); if (!v) return; var on = function(){ v.classList.add('on'); };
  v.addEventListener('canplay', on, {once:true}); v.addEventListener('playing', on, {once:true}); v.play().catch(function(){}); })();
</script>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
<?php
}
