<?php
/* =====================================================================
 *  dash_shell.php — the side-menu frame of the institute and museum dashboards
 *  (owner, 12 Dec 2026): the same layout as the owner, artist and collector
 *  dashboards (owner.css + owner.js + collector.css): a side menu with an icon
 *  and a name for every section, the current one marked, a menu button on
 *  phones and iPads, the section title in the top bar. The pages keep every
 *  feature they had; only the frame changed.
 *  owDashTop([...]) prints everything up to the content, owDashBottom() closes it.
 *  Tables: none
 * ===================================================================== */
require_once __DIR__ . '/lang_lib.php';

const OW_DASH_ICON = [
 'home' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/>',
 'course' => '<path d="M3 6l9-3 9 3-9 3z"/><path d="M7 8v5c0 1.7 2.2 3 5 3s5-1.3 5-3V8"/>',
 'users' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3 3 0 0 1 0 6M18 14c1.9.8 3 2.6 3 5"/>',
 'coin' => '<circle cx="12" cy="12" r="8.5"/><path d="M14.8 9.2c-.5-.8-1.6-1.3-2.8-1.3-1.7 0-2.9.9-2.9 2s1.2 1.7 2.9 2.1 2.9 1 2.9 2.1-1.2 2-2.9 2c-1.3 0-2.4-.5-2.9-1.4M12 6.2v1.7M12 16.1v1.7"/>',
 'pen' => '<path d="M4 20l4-1L19 8l-3-3L5 16z"/><path d="M14 6l3 3"/>',
 'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/>',
 'place' => '<path d="M12 21s7-6.4 7-12a7 7 0 0 0-14 0c0 5.6 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/>',
 'ticket' => '<path d="M4 8V6h16v2a2 2 0 0 0 0 4v2H4v-2a2 2 0 0 0 0-4z"/><path d="M4 14v4h16v-4"/>',
 'scan' => '<path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M4 12h16"/>',
 'calendar' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
 'mapview' => '<path d="M9 4l-5 2v14l5-2 6 2 5-2V4l-5 2z"/><path d="M9 4v14M15 6v14"/>',
 'gallery' => '<path d="M4 20V9l8-5 8 5v11"/><path d="M9 20v-6h6v6"/>',
 'out' => '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
];
function owDashIcon(string $k): string { return '<svg class="o-ic" viewBox="0 0 24 24" aria-hidden="true">' . (OW_DASH_ICON[$k] ?? '') . '</svg>'; }

/* $o: titleEn, titleAr (the browser tab), path (owSeo), menu = [[[groupEn, groupAr], [[tab, en, ar, icon], …]], …],
       tab (current), link (fn(tab) → href), heading = [en, ar] (top bar), role (body class),
       css (the page's own styles), notice (HTML right under the top bar, e.g. the preview line), extraFoot = [[href, en, ar, icon], …] */
function owDashTop(array $o): void {
    $link = $o['link']; $tab = (string) $o['tab'];
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); ?>
<!DOCTYPE html>
<html <?php owHtmlAttrs(); ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; owSeo(['en' => $o['titleEn'], 'ar' => $o['titleAr'], 'path' => $o['path'], 'noindex' => true]); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= owAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= owAsset('assets/css/owner.css') ?>">
<link rel="stylesheet" href="<?= owAsset('assets/css/collector.css') ?>">
<script>try{if(localStorage.getItem('er_side')==='mini')document.documentElement.classList.add('o-mini');}catch(e){}</script>
<style>
/* the cards and forms the booking pages share (as in owBookTop, booking_lib.php) */
.bk{max-width:1100px;margin:0;}
.bk .card{padding:var(--space-md);margin-top:var(--space-sm);}
.bk h1{font-size:var(--fs-section);margin:0 0 4px;}
.bk h2{font-size:20px;margin:0 0 var(--space-sm);}
.mini{font-size:var(--fs-caption);color:var(--color-body);}
.kv{display:grid;grid-template-columns:max-content 1fr;gap:6px var(--space-sm);font-size:15px;margin:0;}
.kv dt{font-weight:700;color:var(--color-dark);}
.kv dd{margin:0;overflow-wrap:anywhere;}
.pillx{display:inline-block;font-size:var(--fs-min);font-weight:700;padding:2px 10px;border-radius:var(--radius-pill);border:1px solid var(--color-border-strong);white-space:nowrap;}
.pillx.on{background:rgba(var(--rgb-accent),.1);border-color:rgba(var(--rgb-accent),.35);}
.pillx.warn{background:rgba(var(--rgb-primary),.18);border-color:rgba(var(--rgb-primary),.45);}
.acts{display:flex;gap:var(--space-xs);flex-wrap:wrap;align-items:center;margin-top:var(--space-sm);}
.acts form{margin:0;}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:0 var(--space-sm);}
.bk-rules{margin:0;padding-inline-start:20px;display:grid;gap:10px;font-size:15px;}
.bk-rules small{font-size:var(--fs-caption);color:var(--color-body);}
.bk-rules a{color:var(--color-accent);}
/* the first phone screen shows what matters: the notices, then the section itself; the numbers are a compact strip */
.d-alerts .alert{margin:0 0 var(--space-xs);}
.stat-row{display:grid;grid-template-columns:repeat(4,1fr);gap:var(--space-xs);margin:0 0 var(--space-sm);}
.stat-row .card{margin:0;padding:12px 14px;}
.stat-row b{display:block;font-size:22px;line-height:1.3;}
@media(max-width:700px){.g2{grid-template-columns:1fr;}.kv{grid-template-columns:1fr;}.kv dd{margin-bottom:6px;}
  .stat-row{grid-template-columns:repeat(2,minmax(0,1fr));}.stat-row .card{padding:8px 12px;}.stat-row b{font-size:18px;}
  .bk .card{padding:var(--space-sm);}}
<?= $o['css'] ?? '' ?>
</style>
</head>
<body class="o-body c-body <?= $h($o['role'] ?? 'role-institute') ?>">
<div class="o-shell">
  <aside class="o-side" id="o-side" aria-label="<?= owIsAr() ? 'قائمة لوحتي' : 'My dashboard menu' ?>">
    <div class="o-side-top">
      <a class="o-brand" href="index.php"><span class="o-logo" aria-hidden="true"></span><b>ERTSSAM</b></a>
      <button type="button" class="o-collapse" id="o-collapse" aria-label="<?= owIsAr() ? 'تصغير القائمة' : 'Collapse the menu' ?>" aria-pressed="false"><svg class="o-ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
    </div>
    <nav class="o-nav">
      <?php foreach ($o['menu'] as [$g, $items]): if (!$items) continue; ?>
        <div class="o-group">
          <p class="o-gname"><?= owBi($g[0], $g[1]) ?></p>
          <?php foreach ($items as $it): $on = $it[0] === $tab; ?>
            <a class="o-link<?= $on ? ' on' : '' ?>" href="<?= $h($link($it[0])) ?>"<?= $on ? ' aria-current="page"' : '' ?> title="<?= $h(owIsAr() ? $it[2] : $it[1]) ?>"><?= owDashIcon($it[3]) ?><span class="o-lt"><?= owBi($it[1], $it[2]) ?></span></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="o-side-foot">
      <?php foreach (($o['extraFoot'] ?? []) as $f): ?><a class="o-link" href="<?= $h($f[0]) ?>" title="<?= $h(owIsAr() ? $f[2] : $f[1]) ?>"><?= owDashIcon($f[3]) ?><span class="o-lt"><?= owBi($f[1], $f[2]) ?></span></a><?php endforeach; ?>
      <a class="o-link" href="logout.php" title="<?= owIsAr() ? 'تسجيل الخروج' : 'Sign out' ?>"><?= owDashIcon('out') ?><span class="o-lt"><?= owBi('Sign out', 'تسجيل الخروج') ?></span></a>
    </div>
  </aside>
  <div class="o-scrim" id="o-scrim" hidden></div>
  <div class="o-main">
    <header class="o-top">
      <button type="button" class="o-burger" id="o-burger" aria-controls="o-side" aria-expanded="false" aria-label="<?= owIsAr() ? 'القائمة' : 'Menu' ?>"><svg class="o-ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
      <h1 class="o-title"><?= owBi($o['heading'][0], $o['heading'][1]) ?></h1>
      <div class="o-top-r"><a class="o-site" href="index.php"><?= owBi('View the site', 'عرض الموقع') ?></a><?php owCornerControls('owLang()'); ?></div>
    </header>
    <main class="o-content c-content" id="o-content"><div class="bk">
<?= $o['notice'] ?? '' ?>
<?php }

function owDashBottom(): void { ?>
    </div></main>
  </div>
</div>
<script src="<?= owAsset('assets/js/owner.js') ?>" defer></script>
</body>
</html>
<?php }
