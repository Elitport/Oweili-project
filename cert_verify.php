<?php
/* =====================================================================
 *  cert_verify.php — the public verification page: ertssam.com/verify
 *  (.htaccess sends /verify here; the QR code on every certificate opens
 *  /verify?no=ER-…). Anyone can type a certificate number and see whether
 *  it is real: the artwork photo and details, the artist, the issue date.
 *  A cancelled certificate shows "Cancelled". An unknown or fake number
 *  shows a clear "not found". Buyer details are never shown.
 *  At most 30 checks a minute from one visitor (stops number guessing).
 *  Tables: certificates, artworks (read), activity_log (the check count)
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; erPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/cert_lib.php';
require_once __DIR__ . '/seo_lib.php';

$raw   = trim((string) ($_GET['no'] ?? ''));
$asked = $raw !== '';
$state = '';            // valid | cancelled | notfound | busy | (empty: nothing asked yet)
$cert  = null;
if ($asked) {
    if (erRecentCount('cert_check', 60) >= 30) {
        $state = 'busy';
    } else {
        erLog('cert_check', null, null, '', ['type' => 'guest', 'id' => null]);
        $cert  = erCertByNo($raw);
        if ($cert && erIsTestUser((int) ($cert['artist_id'] ?? 0))) {   // a TEST account's certificate: only the owner and the test account see it (13 Dec 2026)
            require_once __DIR__ . '/admin_shell.php';
            if (!erActingAsTest() && !erIsAdmin()) $cert = null;
        }
        $state = $cert ? ($cert['status'] === 'valid' ? 'valid' : 'cancelled') : 'notfound';
    }
}
$s = $cert['snap'] ?? [];
$typed = mb_substr(preg_replace('/[^A-Za-z0-9\- ]/', '', $raw), 0, 30);
$live = false;
if ($state === 'valid') {   // link to the artwork page while it is in the Gallery
    $st = getDB()->prepare("SELECT 1 FROM artworks a JOIN users u ON u.id = a.artist_id WHERE a.id = :id AND a.is_approved = 1
                            AND a.status IN ('available','auction') AND u.is_banned = 0" . erNotDraftSql('a') . erNoTestSql('u.id'));
    $st->execute([':id' => (int) $cert['artwork_id']]);
    $live = (bool) $st->fetchColumn();
}
/* Ownership (owner, 9 Nov 2026): the public page never shows the buyer's name, only that it is sold and how many owners it has had */
$sold = false; $owners = 0;
if ($state === 'valid') {
    $owners = erCertOwnerCount($cert);
    $st = getDB()->prepare("SELECT status FROM artworks WHERE id = :id");
    $st->execute([':id' => (int) $cert['artwork_id']]);
    $sold = $owners > 0 || $st->fetchColumn() === 'sold';
}
if (!headers_sent()) header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<base href="<?= e(erBase()) ?>">
<?php erSeo(['en' => 'Verify a Certificate of Authenticity', 'ar' => 'تحقق من شهادة الأصالة',
             'desc_en' => 'Type the number on an ERTSSAM certificate, or scan its QR code, to see if it is real',
             'desc_ar' => 'اكتب رقم شهادة ارتسام أو امسح رمزها لتعرف إن كانت حقيقية', 'path' => 'verify', 'noindex' => $asked]); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
.vf{position:relative;z-index:10;max-width:860px;margin:0 auto;padding:calc(var(--nav-h) + var(--space-xl)) var(--space-sm) var(--space-2xl);}
.vf h1{font-size:var(--fs-section);margin:0 0 var(--space-xs);}
.vf .lead{color:var(--color-body);margin:0 0 var(--space-md);max-width:600px;}
.vf-form{display:flex;gap:var(--space-xs);flex-wrap:wrap;align-items:flex-end;}
.vf-form .field{flex:1;min-width:220px;margin:0;}
.vf-form .field label{display:block;text-align:start;}   /* the label lines up with its box (owner, 15 Dec 2026) */
.vf-form input{letter-spacing:.06em;text-transform:uppercase;font-weight:600;}
.vf-res{margin-top:var(--space-lg);}
.vf-state{display:flex;align-items:center;gap:12px;padding:var(--space-sm) var(--space-md);border-radius:var(--radius-card) var(--radius-card) 0 0;font-weight:700;font-size:18px;}
.vf-state svg{width:30px;height:30px;flex-shrink:0;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;}
.vf-state small{display:block;font-size:var(--fs-caption);font-weight:500;color:var(--color-body);}
.vf-state.ok{background:var(--color-dark);color:var(--color-on-dark);}
.vf-state.ok small{color:var(--color-on-dark);opacity:.85;}
.vf-state.bad{background:var(--color-tint-pink);color:var(--color-dark);border:1px solid rgba(var(--rgb-primary),.45);border-bottom:0;}
.vf-card{border:1px solid var(--color-border);border-top:0;border-radius:0 0 var(--radius-card) var(--radius-card);background:var(--color-surface);padding:var(--space-md);
  display:grid;grid-template-columns:260px 1fr;gap:var(--space-md);}
.vf-card.void{opacity:.75;}
.vf-pic{border:1px solid var(--color-border);border-radius:12px;background:var(--color-frame);aspect-ratio:4/3;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;}
.vf-pic img{width:100%;height:100%;object-fit:contain;display:block;}
.vf-pic img[hidden]{display:none;}
.vf-card h2{font-size:22px;margin:0 0 2px;}
.vf-card .by{margin:0 0 var(--space-sm);color:var(--color-body);}
.vf-dl{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px var(--space-sm);margin:0 0 var(--space-sm);}
.vf-dl dt{font-size:var(--fs-caption);font-weight:700;color:var(--color-body);}
.vf-dl dd{margin:0;color:var(--color-dark);font-weight:600;overflow-wrap:anywhere;}
.vf-acts{display:flex;gap:var(--space-xs);flex-wrap:wrap;margin-top:var(--space-sm);}
.vf-none{border:1px solid rgba(var(--rgb-primary),.45);border-top:0;border-radius:0 0 var(--radius-card) var(--radius-card);background:var(--color-surface);padding:var(--space-md);color:var(--color-body);}
.vf-how{margin-top:var(--space-xl);}
.vf-how h2{font-size:20px;margin:0 0 var(--space-xs);}
.vf-how ul{margin:0;padding-inline-start:20px;color:var(--color-body);line-height:1.8;}
@media(max-width:640px){.vf-card{grid-template-columns:1fr;}.vf-dl{grid-template-columns:1fr 1fr;}}
/* the heading and form on a frosted card over the background photo, like the other photo pages (owner, 13 Nov 2026) */
.er-backdrop ~ * .vf-head{background:var(--studio-glass);-webkit-backdrop-filter:blur(14px) saturate(1.15);backdrop-filter:blur(14px) saturate(1.15);border:1px solid var(--studio-glass-edge);border-radius:var(--radius-card);padding:clamp(20px,4vw,32px);box-shadow:0 10px 30px rgba(var(--rgb-shadow),0.12);margin-bottom:var(--space-md);}
.er-backdrop ~ * .vf-head > :last-child{margin-bottom:0;}
.er-backdrop ~ * .vf-state.bad{background:linear-gradient(var(--color-tint-pink),var(--color-tint-pink)),var(--color-card);}   /* the same pink, on a solid card so the photo does not show through */
/* the certificate number stays one left-to-right piece that never breaks (owner, 11 Dec 2026) */
.vf-num{unicode-bidi:isolate;white-space:nowrap;}
</style>
</head>
<body class="er-short-hero">
<?php require_once __DIR__ . '/studio_lib.php'; echo erStudioBackdrop('cert-ribbons');   /* the owner's photo of rolled certificates with red ribbons (15 Nov 2026) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>
<?php include __DIR__ . '/nav.php'; ?>
<main class="vf">
  <div class="vf-head">
  <h1><?= erBi('Verify a certificate', 'تحقق من شهادة') ?></h1>
  <p class="lead"><?= erBi('Every artwork approved on ERTSSAM has a Certificate of Authenticity. Type its number, or scan the QR code on it.', 'لكل عمل معتمد في ارتسام شهادة أصالة. اكتب رقمها، أو امسح رمز QR الموجود عليها.') ?></p>
  <form class="vf-form" method="get" action="verify" role="search">
    <div class="field">
      <label for="vf-no"><?= erBi('Certificate number', 'رقم الشهادة') ?></label>
      <input id="vf-no" name="no" type="text" dir="ltr" maxlength="30" autocomplete="off" autocapitalize="characters" spellcheck="false" required
             placeholder="<?= e(erDocPrefix()) ?>-2026-XXXX-XXXX" value="<?= e($typed) ?>">
    </div>
    <button class="btn btn-primary" type="submit"><?= erBi('Verify', 'تحقّق') ?></button>
  </form>
  </div>

  <?php if ($state !== ''): ?>
  <section class="vf-res" aria-live="polite">
    <?php if ($state === 'valid' || $state === 'cancelled'):
      $img = erImgSrc((string) ($s['image'] ?? '')); $img8 = $img !== '' ? erImgSized($img, 800) : '';
      [$iE, $iA] = erDateBi((string) $cert['issued_at']);
      [$szE, $szA] = erCertSize($s['width_cm'] ?? 0, $s['height_cm'] ?? 0);
      [$edE, $edA] = erCertEdition($s['edition_type'] ?? 'original', $s['edition_number'] ?? null, $s['edition_size'] ?? null); ?>
      <?php if ($state === 'valid'): ?>
        <div class="vf-state ok"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M7.5 12.3l3 3 6-6.3"/></svg>
          <div><?= erBi('This certificate is real', 'هذه الشهادة حقيقية') ?><small><bdi class="vf-num" dir="ltr"><?= e($cert['cert_no']) ?></bdi></small></div></div>
      <?php else: [$cE, $cA] = erDateBi((string) $cert['cancelled_at']); ?>
        <div class="vf-state bad"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 8l8 8M16 8l-8 8"/></svg>
          <div><?= erBi('Cancelled: this certificate is no longer valid', 'ملغاة: هذه الشهادة لم تعد سارية') ?><small><?= erBi('Cancelled by ERTSSAM on ' . $cE . ' · ', 'ألغتها ارتسام بتاريخ ' . $cA . ' · ') ?><bdi class="vf-num" dir="ltr"><?= e($cert['cert_no']) ?></bdi></small></div></div>
      <?php endif; ?>
      <div class="vf-card<?= $state === 'cancelled' ? ' void' : '' ?>">
        <div class="vf-pic"><?php if ($img8 !== ''): ?><img src="<?= e($img8) ?>" alt="<?= e(($s['title_en'] ?? '') . ' · ' . ($s['title_ar'] ?? '')) ?>"<?= erImgFallbackAttrs($img, $img8) ?>><?= erImgPlaceholder(true) ?><?php else: ?><?= erImgPlaceholder(false) ?><?php endif; ?></div>
        <div>
          <h2><?= erBi((string) ($s['title_en'] ?? ''), (string) ($s['title_ar'] ?? '')) ?></h2>
          <p class="by"><?= erBi('by ' . ($s['artist_en'] ?? ''), 'بواسطة ' . ($s['artist_ar'] ?? '')) ?></p>
          <dl class="vf-dl">
            <div><dt><?= erBi('Medium', 'الخامة') ?></dt><dd dir="auto"><?= e((string) ($s['medium'] ?? '')) ?></dd></div>
            <div><dt><?= erBi('Size', 'المقاس') ?></dt><dd><?= erBi($szE, $szA) ?></dd></div>
            <div><dt><?= erBi('Year', 'السنة') ?></dt><dd><?= (int) ($s['year_made'] ?? 0) ?></dd></div>
            <div><dt><?= erBi('Type', 'النوع') ?></dt><dd><?= erBi($edE, $edA) ?></dd></div>
            <div><dt><?= erBi('Issued by ERTSSAM on', 'أصدرتها ارتسام بتاريخ') ?></dt><dd><?= erBi($iE, $iA) ?></dd></div>
            <div><dt><?= erBi('Artist’s declaration', 'إقرار الفنان') ?></dt><dd><?= erBi('Made by the artist’s own hand', 'من صنع يد الفنان') ?></dd></div>
            <?php if ($sold): ?><div><dt><?= erBi('Ownership', 'الملكية') ?></dt><dd><?= erBi('Sold · owned by a verified collector', 'مباع · يملكه مقتن موثّق') ?><?php if ($owners > 1): ?><br><span class="mini"><?= erBi('Owners so far: ' . $owners, 'عدد المالكين حتى الآن: ' . $owners) ?></span><?php endif; ?></dd></div><?php endif; ?>
          </dl>
          <?php if (!empty($s['real_touch'])): ?><span class="human-badge"><?= erBi('✦ A Real Touch', '✦ لمسة حقيقية') ?></span><?php endif; ?>
          <p class="rights-note"><?= erBi(ER_CERT_RIGHTS[0], ER_CERT_RIGHTS[1]) ?></p>
          <?php if ($state === 'valid'): ?><div class="vf-acts">
            <?php if ($live): ?><a class="btn btn-secondary btn-sm" href="artwork.php?id=<?= (int) $cert['artwork_id'] ?>"><?= erBi('See the artwork', 'شاهد العمل') ?></a><?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="artist_dashboard.php?id=<?= (int) $cert['artist_id'] ?>"><?= erBi('Meet the artist', 'تعرّف على الفنان') ?></a>
          </div><?php endif; ?>
        </div>
      </div>
    <?php elseif ($state === 'busy'): ?>
      <div class="vf-state bad"><?= erBi('Too many checks in a short time', 'عمليات تحقق كثيرة في وقت قصير') ?></div>
      <div class="vf-none"><?= erBi('Please wait a minute, then try again', 'يرجى الانتظار دقيقة ثم المحاولة مرة أخرى') ?></div>
    <?php else: ?>
      <div class="vf-state bad"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 7.5v6M12 16.5v.01"/></svg>
        <div><?= erBi('Certificate not found', 'لم نجد هذه الشهادة') ?><small><bdi class="vf-num" dir="ltr"><?= e($typed) ?></bdi></small></div></div>
      <div class="vf-none"><?= erBi('No ERTSSAM certificate has this number. Please check the number and try again. If it is right, this certificate was not issued by ERTSSAM.', 'لا توجد شهادة من ارتسام بهذا الرقم. تأكد من الرقم وحاول مرة أخرى. إذا كان الرقم صحيحا، فهذه الشهادة لم تصدرها ارتسام.') ?></div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="vf-how card">
    <h2><?= erBi('How it works', 'كيف يعمل التحقق') ?></h2>
    <ul>
      <li><?= erBi('The artist confirms each work is their own, made by hand', 'يؤكد الفنان أن كل عمل من إبداعه ومن صنع يده') ?></li>
      <li><?= erBi('Our team reviews the work and its creation photos', 'يراجع فريقنا العمل وصور مراحل إنجازه') ?></li>
      <li><?= erBi('Once approved, ERTSSAM issues a certificate with its own number', 'بعد الموافقة تصدر ارتسام شهادة برقم خاص بها') ?></li>
      <li><?= erBi('The collector’s name is never shown here', 'لا يظهر اسم المقتني هنا أبدا') ?></li>
    </ul>
  </section>
</main>
<script>
function tgl(){ var ar = document.documentElement.getAttribute('dir') !== 'rtl';
  document.documentElement.setAttribute('dir', ar ? 'rtl' : 'ltr'); document.documentElement.setAttribute('lang', ar ? 'ar' : 'en'); }
</script>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
