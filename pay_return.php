<?php
/* =====================================================================
 *  pay_return.php?t=TOKEN — back from the payment: asks the provider
 *  (never trusts the address alone) and shows the result.
 *  Tables: booking_payments, course_registrations, museum_tickets
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/pay_lib.php';
$preview = erPayGate();
$pay = erPayByToken((string) ($_GET['t'] ?? ''));
if (!$pay) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
$x = (string) ($_GET['x'] ?? '');
/* the provider's own call (a server, no browser): only asks the provider again, so it can never mark anything paid by itself */
if ($x === 'notify' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { if ($pay['status'] === 'created' && $pay['gateway'] !== 'test') erPayCheck($pay); http_response_code(200); exit; }
if (!isLoggedIn()) { header('Location: login.php?next=' . rawurlencode('pay_return.php?t=' . $pay['token'])); exit; }
$me = currentUser();
if (!$me || (int) $pay['user_id'] !== (int) $me['id']) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
$state = $pay['status'] === 'paid' ? 'paid' : ($pay['status'] === 'created' && $pay['gateway'] !== 'test' && !in_array($x, ['cancel', 'fail'], true) ? erPayCheck($pay) : ($pay['status'] === 'created' ? 'waiting' : 'failed'));
if (in_array($x, ['cancel', 'fail'], true) && $state !== 'paid') { erPayFail($pay, $pay['gateway'] . ': ' . $x); $state = 'failed'; }
$pay = erPayByToken((string) $pay['token']);
$what = erPayWhat($pay);
erBookTop('Payment', 'الدفع', 'pay_return.php', $preview);
?>
<div class="card">
<?php if ($state === 'paid' && $what): $r = $what['row']; ?>
  <div class="alert alert-ok" role="status"><?= erBi('Payment received. Thank you!', 'وصلنا الدفع. شكرا لك!') ?></div>
  <h1><?= $pay['kind'] === 'order' ? erBi('The artwork is yours', 'العمل الفني صار لك') : ($pay['kind'] === 'course' ? erBi('You are registered', 'تم تسجيلك') : erBi('Your ticket is ready', 'تذكرتك جاهزة')) ?></h1>
  <dl class="kv"><dt><?= erBi('For', 'مقابل') ?></dt><dd><?= erBi($what['title_en'], $what['title_ar']) ?></dd>
    <dt><?= $pay['kind'] === 'order' ? erBi('Order number', 'رقم الطلب') : erBi('Booking number', 'رقم الحجز') ?></dt><dd dir="ltr"><?= e($r['ref_no']) ?></dd>
    <dt><?= erBi('Paid', 'المدفوع') ?></dt><dd><?= erSar((float) $pay['amount']) ?></dd></dl>
  <p><?= $pay['kind'] === 'order' ? erBi('We sent your invoice and the certificate of authenticity to ' . $what['email'] . '. The artist now packs the artwork, and we will email you when it is on its way.', 'أرسلنا الفاتورة وشهادة الأصالة إلى ' . $what['email'] . '. يغلّف الفنان العمل الآن، وسنراسلك حين يكون في الطريق.') : erBi('We sent the details to ' . $what['email'] . '.', 'أرسلنا التفاصيل إلى ' . $what['email'] . '.') ?></p>
  <div class="acts">
    <?php if ($pay['kind'] === 'ticket'): ?><a class="btn btn-primary" href="ticket.php?k=<?= e($r['qr_token']) ?>"><?= erBi('Show my ticket', 'اعرض تذكرتي') ?></a><?php endif; ?>
    <?php if ($pay['kind'] === 'order'): ?><a class="btn btn-primary" href="collector_dashboard.php?tab=orders"><?= erBi('My orders', 'طلباتي') ?></a>
    <?php else: ?><a class="btn btn-secondary" href="my_bookings.php"><?= erBi('My bookings', 'حجوزاتي') ?></a><?php endif; ?></div>
<?php elseif ($state === 'waiting'): ?>
  <h1><?= erBi('Checking your payment', 'نتحقق من دفعتك') ?></h1>
  <p><?= erBi('The payment is not confirmed yet. Please wait a moment and refresh this page.', 'لم يتأكد الدفع بعد. انتظر قليلا ثم حدّث الصفحة.') ?></p>
  <a class="btn btn-secondary" href="pay_return.php?t=<?= e($pay['token']) ?>"><?= erBi('Refresh', 'تحديث') ?></a>
<?php else: ?>
  <div class="alert alert-error" role="alert"><?= erBi('The payment did not go through. Nothing was charged.', 'لم يتم الدفع. لم يُخصم أي مبلغ.') ?></div>
  <?php if ($pay['status'] === 'paid'): ?><p><?= erBi('If money left your account, it will be refunded. Please write to us.', 'إن خُصم مبلغ من حسابك فسيُعاد إليك. يرجى مراسلتنا.') ?></p><?php endif; ?>
  <div class="acts"><a class="btn btn-primary" href="<?= e($what['back'] ?? 'art_map.php') ?>"><?= erBi('Try again', 'حاول مرة أخرى') ?></a></div>
<?php endif; ?>
</div>
<?php erBookBottom();
