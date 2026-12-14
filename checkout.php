<?php
/* =====================================================================
 *  checkout.php?artwork=N — buying an artwork, the step before the payment
 *  (owner, 15 Dec 2026). SWITCHED OFF with payments: while online payments
 *  are off (order_lib.php erArtworkBuyOn) this page answers 404 and no "Buy"
 *  button links to it.
 *  Shows the artwork, the delivery address (checkout_address.php to change it),
 *  the price (VAT shown as included while VAT is on), free delivery, and the
 *  buying and refund rules with a required tick. "Continue to payment" makes
 *  the order and its payment (erArtworkCheckout) and opens pay.php.
 *  Only collectors buy; the artist never buys their own work.
 *  Tables: artworks, users, shipping_addresses, orders, order_events, booking_payments
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/order_lib.php';
require_once __DIR__ . '/address_lib.php';
require_once __DIR__ . '/artwork_lib.php';
require_once __DIR__ . '/vat_lib.php';
require_once __DIR__ . '/lang_lib.php';
if (!erArtworkBuyOn() || !erAddrReady()) { http_response_code(404); include __DIR__ . '/404.php'; exit; }
header('Cache-Control: no-store, private');
$aid = (int) ($_GET['artwork'] ?? 0);
if (!isLoggedIn()) { header('Location: login.php?next=' . rawurlencode('checkout.php?artwork=' . $aid)); exit; }
$me = currentUser();
$art = erBuyableArtwork($aid);
if (!$art) { http_response_code(404); include __DIR__ . '/404.php'; exit; }
$isCollector = $me && ($me['role'] ?? '') === 'collector' && (int) $art['artist_id'] !== (int) $me['id'];
$uid = (int) ($me['id'] ?? 0);
$addr = $isCollector ? erAddrSaved($uid) : null;
if ($isCollector && !$addr) { header('Location: checkout_address.php?artwork=' . $aid); exit; }
$err = '';
if ($isCollector && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $err = 'csrf';
    else {
        $r = erArtworkCheckout($aid, $me, !empty($_POST['rules']));
        if (!empty($r['token'])) { header('Location: pay.php?t=' . $r['token']); exit; }
        $err = (string) ($r['err'] ?? 'fail');
        if ($err === 'address') { header('Location: checkout_address.php?artwork=' . $aid); exit; }
    }
}
if ($isCollector && $err === '' && erArtworkHeldByOther($aid, $uid)) $err = 'held';
$ERR = [
    'csrf'  => ['This page was open for a long time. Please try again', 'كانت الصفحة مفتوحة لوقت طويل. حاول مرة أخرى'],
    'rules' => ['Please tick that you have read the buying and refund rules', 'يرجى التأشير على أنك قرأت قواعد الشراء والاسترداد'],
    'held'  => ['Another collector is paying for this artwork right now. Please try again in ' . ER_BUY_HOLD_MIN . ' minutes', 'مقتنٍ آخر يدفع ثمن هذا العمل الآن. حاول مرة أخرى بعد ' . ER_BUY_HOLD_MIN . ' دقيقة'],
    'gone'  => ['This artwork is no longer available', 'هذا العمل لم يعد متاحا'],
    'own'   => ['Only collector accounts can buy artworks', 'شراء الأعمال متاح لحسابات المقتنين فقط'],
    'off'   => ['Buying is not open right now', 'الشراء غير متاح الآن'],
    'fail'  => ['Something went wrong. Please try again', 'حدث خطأ. حاول مرة أخرى'],
];
$base  = (float) $art['price'];
$gross = erGross($base);
$vat   = erVatOf($base);
$title = erIsAr() ? ($art['title_ar'] ?: $art['title_en']) : ($art['title_en'] ?: $art['title_ar']);
$img   = erImgSrc((string) $art['image_url']);
$money = fn(float $v) => '<bdi dir="ltr">' . number_format($v, 2) . '</bdi> ' . erBi('SAR', 'ر.س');
?>
<!DOCTYPE html>
<html <?php erHtmlAttrs(); ?>><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex">
<title><?= erIsAr() ? 'إتمام الشراء · ارتسام' : 'Checkout · ERTSSAM' ?></title>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/collector.css') ?>">
<style>
.page{position:relative;z-index:10;max-width:720px;margin:0 auto}
.o-card{padding:var(--space-md);margin-top:var(--space-sm)}
.ck-steps{display:flex;gap:8px;flex-wrap:wrap;font-size:13px;color:var(--color-body);margin:0 0 4px}.ck-steps b{color:var(--color-dark)}
.ck-art{display:flex;gap:var(--space-sm);align-items:center}.ck-art img{width:88px;height:88px;object-fit:cover;border-radius:8px;flex:none}
.ck-sum{display:grid;grid-template-columns:1fr auto;gap:8px var(--space-sm);margin:0}.ck-sum dt{color:var(--color-body)}.ck-sum dd{margin:0;text-align:end}
.ck-sum .tot{font-weight:800;color:var(--color-dark);font-size:18px;border-top:1px solid var(--color-border);padding-top:8px}
.ck-rules{margin:0 0 var(--space-sm);padding-inline-start:20px}.ck-rules li{margin-bottom:6px;font-size:15px}
.chk{display:flex;gap:8px;align-items:flex-start;margin:0 0 var(--space-sm);font-size:15px;min-height:44px}.chk input{margin-top:4px;width:20px;height:20px;flex:none}
.test-tag{display:inline-block;font-size:var(--fs-min);font-weight:800;letter-spacing:.06em;padding:2px 8px;border-radius:6px;background:rgba(var(--rgb-primary),.2)}
</style>
</head><body>
<div class="bg-wrap"></div><div class="overlay"></div>
<?php include __DIR__ . '/nav.php'; ?>
<main class="page dash role-collector dash-wrap">
  <div class="card o-card">
    <p class="ck-steps"><span><?= erBi('1 Delivery address', '1 عنوان التوصيل') ?></span><span>·</span><b><?= erBi('2 Review and pay', '2 المراجعة والدفع') ?></b></p>
    <span class="test-tag"><?= erBi('TEST MODE: no real money', 'وضع تجريبي: بلا مال حقيقي') ?></span>
    <h1 style="font-size:var(--fs-section);margin:4px 0 0"><?= erBi('Review your order', 'راجع طلبك') ?></h1>
    <div class="ck-art" style="margin-top:var(--space-sm)"><?php if ($img !== ''): ?><img src="<?= e(erImgSized($img, 400)) ?>" alt="<?= e($art['title_en'] . ' · ' . $art['title_ar']) ?>"><?php endif; ?>
      <div><strong dir="auto"><?= e($title) ?></strong><br><span class="mini"><?= erBiName($art['artist_en'], $art['artist_ar'], 'by', 'بواسطة') ?></span></div></div>
  </div>
<?php if (!$isCollector): ?>
  <div class="card o-card"><p><?= erBi($ERR['own'][0], $ERR['own'][1]) ?></p>
    <div class="acts"><a class="btn btn-primary" href="register_collector.php"><?= erBi('Join as a collector', 'انضم كمقتنٍ') ?></a> <a class="btn btn-secondary" href="artwork.php?id=<?= $aid ?>"><?= erBi('Back to the artwork', 'العودة إلى العمل') ?></a></div></div>
<?php else: ?>
  <?php if ($err !== ''): [$en, $ar] = $ERR[$err] ?? $ERR['fail']; ?><div class="alert alert-error" role="alert" style="margin-top:var(--space-sm)"><?= erBi($en, $ar) ?></div><?php endif; ?>
  <div class="card o-card">
    <h2 style="font-size:var(--fs-body);margin:0 0 8px"><?= erBi('Price', 'السعر') ?></h2>
    <dl class="ck-sum">
      <dt><?= erBi('Artwork', 'العمل الفني') ?></dt><dd><?= $money($gross) ?></dd>
      <?php if ($vat > 0): ?><dt><?= erBi('Includes VAT (' . rtrim(rtrim(number_format(erVatRate(), 2), '0'), '.') . '%)', 'يشمل ضريبة القيمة المضافة (' . rtrim(rtrim(number_format(erVatRate(), 2), '0'), '.') . '٪)') ?></dt><dd><?= $money($vat) ?></dd><?php endif; ?>
      <dt><?= erBi('Delivery in Saudi Arabia', 'التوصيل داخل المملكة') ?></dt><dd><?= erBi('Free', 'مجاني') ?></dd>
      <dt class="tot"><?= erBi('Total to pay', 'الإجمالي للدفع') ?></dt><dd class="tot"><?= $money($gross) ?><?= erVatTag() ?></dd>
    </dl>
  </div>
  <div class="card o-card">
    <h2 style="font-size:var(--fs-body);margin:0 0 8px"><?= erBi('Delivery address', 'عنوان التوصيل') ?></h2>
    <dl class="ck-sum"><?php foreach (erAddrLines($addr) as [$lEn, $lAr, $v]): if ($v === '—') continue; ?><dt><?= erBi($lEn, $lAr) ?></dt><dd dir="auto"><?= e($v) ?></dd><?php endforeach; ?></dl>
    <a href="checkout_address.php?artwork=<?= $aid ?>"><?= erBi('Change the address', 'غيّر العنوان') ?></a>
    <p class="mini"><?= erBi('Only the ERTSSAM team sees your address, never the artist', 'لا يرى عنوانك إلا فريق ارتسام، ولا يراه الفنان أبدا') ?></p>
  </div>
  <form class="card o-card" method="post" action="checkout.php?artwork=<?= $aid ?>" novalidate>
    <?= csrfField() ?>
    <h2 style="font-size:var(--fs-body);margin:0 0 8px"><?= erBi('Buying and refund rules', 'قواعد الشراء والاسترداد') ?></h2>
    <ul class="ck-rules"><?php foreach (erArtworkBuyRules() as [$en, $ar]): ?><li><?= erBi($en, $ar) ?></li><?php endforeach; ?></ul>
    <label class="chk"><input type="checkbox" name="rules" value="1" required<?= $err === 'rules' ? ' aria-invalid="true" autofocus' : '' ?>>
      <span><?= erBi('I have read and accept the buying and refund rules and the', 'قرأت قواعد الشراء والاسترداد وأوافق عليها وعلى') ?> <a href="terms.php<?= erIsAr() ? '?lang=ar' : '' ?>#buying" target="_blank" rel="noopener"><?= erBi('Terms of Use', 'شروط الاستخدام') ?></a></span></label>
    <button class="btn btn-primary" type="submit"><?= erBi('Continue to payment', 'تابع إلى الدفع') ?></button>
  </form>
<?php endif; ?>
</main>
<?php include __DIR__ . '/footer.php'; ?>
</body></html>
