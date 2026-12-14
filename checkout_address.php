<?php
/* =====================================================================
 *  checkout_address.php?artwork=N — the delivery address step of checkout
 *  (owner, 29 Nov 2026). SWITCHED OFF with payments: while online payments
 *  are off (order_lib.php owPaymentsOn) this page answers 404 and nothing
 *  links to it. A signed-in collector checks or types the address; it is
 *  saved to their profile (address_lib.php owAddrSave), and the order made
 *  at the payment step keeps its own frozen copy (owOrderCreate →
 *  owAddrAttachToOrder). Only the ERTSSAM team sees it, never the artist.
 *  Tables: shipping_addresses, artworks, users, activity_log
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/order_lib.php';
require_once __DIR__ . '/address_lib.php';
require_once __DIR__ . '/artwork_lib.php';
require_once __DIR__ . '/lang_lib.php';
if (!owPaymentsOn() || !owAddrReady()) { http_response_code(404); include __DIR__ . '/404.php'; exit; }
header('Cache-Control: no-store, private');
$aid = (int) ($_GET['artwork'] ?? 0);
if (!isLoggedIn()) { header('Location: login.php?next=' . rawurlencode('checkout_address.php?artwork=' . $aid)); exit; }
$me = currentUser();
if (!$me || ($me['role'] ?? '') !== 'collector') { header('Location: ' . dashboardUrl($me['role'] ?? '')); exit; }
$uid = (int) $me['id'];
$st = getDB()->prepare("SELECT a.id, a.title_en, a.title_ar, a.price, a.image_url FROM artworks a JOIN users u ON u.id = a.artist_id
                        WHERE a.id = :id AND a.is_approved = 1 AND a.status = 'available'" . owNotDraftSql('a') . " AND COALESCE(u.is_banned,0) = 0");
$st->execute([':id' => $aid]); $art = $st->fetch();
if (!$art) { http_response_code(404); include __DIR__ . '/404.php'; exit; }
$err = ''; $data = null; $saved = isset($_GET['saved']);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $err = 'csrf';
    else {
        [$data, $err] = owAddrClean($_POST);
        if ($err === '' && owAddrSave($uid, $data)) { header('Location: checkout_address.php?artwork=' . $aid . '&saved=1'); exit; }
        if ($err === '') $err = 'save';
    }
}
$addr = $data ?? owAddrSaved($uid);
$title = owIsAr() ? ($art['title_ar'] ?: $art['title_en']) : ($art['title_en'] ?: $art['title_ar']);
require_once __DIR__ . '/vat_lib.php';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; owHtmlAttrs(); ?>><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title><?= owIsAr() ? 'عنوان التوصيل · ارتسام' : 'Delivery address · ERTSSAM' ?></title>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= owAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= owAsset('assets/css/collector.css') ?>">
<style>.page{position:relative;z-index:10;max-width:720px;margin:0 auto}.o-card{padding:var(--space-md);margin-top:var(--space-sm)}.ck-art{display:flex;gap:var(--space-sm);align-items:center}.ck-art img{width:72px;height:72px;object-fit:cover;border-radius:8px}.ck-steps{display:flex;gap:8px;flex-wrap:wrap;font-size:13px;color:var(--color-body);margin:0 0 4px}.ck-steps b{color:var(--color-dark)}</style>
</head><body>
<div class="bg-wrap"></div><div class="overlay"></div>
<?php include __DIR__ . '/nav.php'; ?>
<main class="page dash role-collector dash-wrap">
  <div class="card o-card">
    <p class="ck-steps"><b><?= owBi('1 Delivery address', '1 عنوان التوصيل') ?></b><span>·</span><span><?= owBi('2 Payment', '2 الدفع') ?></span></p>
    <h1 style="font-size:var(--fs-section);margin:0"><?= owBi('Where should we deliver it?', 'إلى أين نوصل العمل؟') ?></h1>
    <div class="ck-art" style="margin-top:var(--space-sm)"><?php if ($art['image_url']): ?><img src="<?= e(owImgSized(owImgSrc((string) $art['image_url']), 400)) ?>" alt="<?= e($art['title_en'] . ' · ' . $art['title_ar']) ?>"><?php endif; ?>
      <div><strong dir="auto"><?= e($title) ?></strong><br><span class="mini" dir="ltr"><?= number_format(owGross((float) $art['price'])) ?> <?= owBi('SAR', 'ر.س') ?></span><?= owVatTag() ?></div></div>
  </div>
  <?php if ($saved): ?><div class="alert alert-ok" role="status" style="margin-top:var(--space-sm)"><?= owBi('Your delivery address is saved. The payment step comes next', 'تم حفظ عنوان التوصيل. الخطوة التالية هي الدفع') ?></div><?php endif; ?>
  <form class="card o-card form-card" method="post" action="checkout_address.php?artwork=<?= $aid ?>" novalidate>
    <?= csrfField() ?>
    <?php if ($err !== ''): [$en, $ar] = $err === 'csrf' ? ['This page was open for a long time. Please try again', 'كانت الصفحة مفتوحة لوقت طويل. حاول مرة أخرى'] : owAddrErrText($err); ?><p class="err-box" role="alert"><?= owBi($en, $ar) ?></p><?php endif; ?>
    <?= owAddrFormHtml($addr, $err) ?>
    <button class="btn btn-primary" type="submit"><?= owBi('Save and continue', 'احفظ وتابع') ?></button>
  </form>
</main>
<?php include __DIR__ . '/footer.php'; ?>
</body></html>
