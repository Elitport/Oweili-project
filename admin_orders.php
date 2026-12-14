<?php
/* =====================================================================
 *  admin_orders.php — orders, complaints and artist payouts (admin only).
 *  Payments are SWITCHED OFF: this page shows what is still needed and
 *  stays empty until a payment provider is connected (order_lib.php).
 *  Once on: every order with its status and history, the buttons along the
 *  escrow steps (shipped, delivered, refund, cancel), open complaints with
 *  "Release to the artist" or "Refund", and the payout list (mark paid with
 *  the bank reference).
 *  Tables: orders, order_events, order_complaints, payouts, users
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/admin_shell.php';
require_once __DIR__ . '/order_lib.php';
erAdminGate();
$ready = erOrdersReady();
$on = erPaymentsOn();
$missing = erPaymentsMissing();
$db = getDB(); $actor = erAdminActor();
if ($ready && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && verifyCsrf($_POST['csrf_token'] ?? null)) {
    $do = (string) ($_POST['do'] ?? ''); $id = (int) ($_POST['id'] ?? 0); $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 500);
    if ($do === 'refunded' && erHasTable('booking_payments')) {   // an artwork paid online: the money really goes back first (owner, 15 Dec 2026)
        require_once __DIR__ . '/pay_lib.php';
        $q = $db->prepare("SELECT * FROM booking_payments WHERE kind = 'order' AND ref_id = :o AND status IN ('paid', 'refunded') ORDER BY id DESC LIMIT 1"); $q->execute([':o' => $id]);
        if (($bp = $q->fetch()) && !erPayRefund($bp)) { header('Location: admin_orders.php?id=' . $id . '&ship_err=refund#top'); exit; }
    }
    if (in_array($do, ['delivered', 'released', 'refunded', 'cancelled'], true)) erOrderMove($id, $do, $actor, $note !== '' ? $note : 'by the admin');
    if ($do === 'ship') {   // "On its way" always carries the shipping company and the tracking number (owner, 15 Dec 2026)
        $shipErr = erOrderShip($id, (string) ($_POST['company'] ?? ''), (string) ($_POST['tracking'] ?? ''), $actor);
        if ($shipErr !== '') { header('Location: admin_orders.php?id=' . $id . '&ship_err=' . rawurlencode($shipErr) . '#ship'); exit; }
    }
    if ($do === 'payout_paid' && erHasColumn('payouts', 'order_id')) {
        $ref = mb_substr(trim((string) ($_POST['reference'] ?? '')), 0, 120);
        if ($ref !== '') { $db->prepare("UPDATE payouts SET status = 'paid', reference = :r WHERE id = :id AND status = 'pending'")->execute([':r' => $ref, ':id' => $id]); erLog('payout_paid', 'payout', $id, $ref, $actor); }
    }
    header('Location: admin_orders.php' . (isset($_POST['back']) ? '?id=' . (int) $_POST['back'] : '') . '#top'); exit;
}
$orders = $ready ? $db->query('SELECT o.*, ' . erArtistNameSql('u') . ' FROM orders o LEFT JOIN users u ON u.id = o.artist_id ORDER BY o.id DESC LIMIT 300')->fetchAll() : [];
$complaints = $ready ? $db->query("SELECT c.*, o.order_no, o.title FROM order_complaints c JOIN orders o ON o.id = c.order_id WHERE c.status = 'open' ORDER BY c.id")->fetchAll() : [];
$payouts = ($ready && erHasColumn('payouts', 'order_id')) ? $db->query('SELECT p.*, ' . erArtistNameSql('u') . ' FROM payouts p JOIN users u ON u.id = p.artist_id ORDER BY p.status = \'pending\' DESC, p.id DESC LIMIT 200')->fetchAll() : [];
$one = isset($_GET['id']) && $ready ? erOrderGet((int) $_GET['id']) : null;
$events = [];
if ($one) { $q = $db->prepare('SELECT * FROM order_events WHERE order_id = :o ORDER BY id'); $q->execute([':o' => (int) $one['id']]); $events = $q->fetchAll(); }
erAdminTop('Orders and payouts', 'الطلبات والمدفوعات', '.o-row{display:grid;grid-template-columns:1fr auto;gap:var(--space-sm);align-items:center;padding:var(--space-sm) 0;border-top:1px solid var(--color-border);text-decoration:none;color:inherit;}.o-row:first-of-type{border-top:0;}.miss li{margin-bottom:6px;}');
?>
  <h1 id="top"><?= erBi('Orders and payouts', 'الطلبات والمدفوعات') ?> <span class="pillx<?= $on ? ' on' : ' warn' ?>"><?= $on ? erBi('Payments on', 'الدفع يعمل') : erBi('Payments switched off', 'الدفع متوقف') ?></span></h1>
  <p class="mini"><?= erBi('Escrow: the collector’s money is held by ERTSSAM and paid to the artist only after you approve the payout (Admin → Waiting for approval): the request comes when the collector sends "I received the artwork" with a photo, or ' . ER_PAYOUT_ASK_DAYS . ' days after delivery with no complaint; a complaint holds it. Minus ERTSSAM’s commission (' . rtrim(rtrim(number_format(erCommissionRate(), 2), '0'), '.') . '%, before VAT).',
                       'الضمان: يحتفظ ارتسام بمال المقتني ولا يُدفع للفنان إلا بعد موافقتك على الدفعة (الإدارة ← بانتظار الموافقة): يصل الطلب حين يرسل المقتني «استلمت العمل» مع صورة، أو بعد ' . ER_PAYOUT_ASK_DAYS . ' أيام من التسليم دون شكوى، والشكوى توقفه. مخصوما منه عمولة ارتسام (' . rtrim(rtrim(number_format(erCommissionRate(), 2), '0'), '.') . '٪ قبل الضريبة).') ?></p>
  <?php if (!$on): ?>
  <div class="card"><h2><?= erBi('What is needed to switch payments on', 'ما المطلوب لتشغيل الدفع') ?></h2>
    <ul class="miss"><?php foreach ($missing as [$en, $ar]): ?><li><?= erBi($en, $ar) ?></li><?php endforeach; ?></ul>
    <p class="mini"><?= erBi('Until then no buy button shows anywhere and no money can be taken. Orders, complaints and payouts below stay empty.', 'حتى ذلك الحين لا يظهر أي زر شراء ولا يمكن أخذ أي مبلغ. تبقى الطلبات والشكاوى والمدفوعات أدناه فارغة.') ?></p></div>
  <?php endif; ?>

  <?php if ($one): ?>
  <?php if (($_GET['ship_err'] ?? '') === 'refund'): ?><div class="alert alert-error" role="alert"><?= erBi('The payment provider did not refund. Nothing was changed. Please try again or refund from the provider’s dashboard', 'لم يُرجع مزوّد الدفع المبلغ. لم يتغير شيء. حاول مرة أخرى أو أرجعه من لوحة المزوّد') ?></div><?php endif; ?>
  <div class="card"><p><a href="admin_orders.php">← <?= erBi('All orders', 'كل الطلبات') ?></a></p>
    <h2><?= e($one['order_no']) ?> · <?= erBi(ER_ORDER_KINDS[$one['kind']][0], ER_ORDER_KINDS[$one['kind']][1]) ?> <?= erOrderPill((string) $one['status']) ?></h2>
    <dl class="kv"><dt><?= erBi('What', 'ماذا') ?></dt><dd><?= e((string) $one['title']) ?></dd>
      <dt><?= erBi('Amount', 'المبلغ') ?></dt><dd><?= number_format((float) $one['amount'], 2) ?> SAR · <?= erBi('ERTSSAM', 'ارتسام') ?> <?= number_format((float) $one['commission_amount'], 2) ?> (<?= e((string) $one['commission_rate']) ?>%) · <?= erBi('artist', 'الفنان') ?> <?= number_format((float) $one['artist_amount'], 2) ?></dd>
      <dt><?= erBi('Collector', 'المقتني') ?></dt><dd><?= e($one['buyer_name'] . ' · ' . $one['buyer_email'] . ' · ' . $one['buyer_phone']) ?></dd>
      <?php require_once __DIR__ . '/address_lib.php'; if (erAddrReady() && in_array($one['kind'], ['artwork', 'commission'], true)): ?>
      <dt><?= erBi('Delivery address', 'عنوان التوصيل') ?></dt><dd><?= erAddrForOrder((int) $one['id']) ? '<a href="' . e(erAddrViewUrl('o', (int) $one['id'])) . '" target="_blank" rel="noopener">' . erBi('Open the address (the opening is recorded)', 'افتح العنوان (يُسجَّل الاطلاع)') . '</a>' : erBi('Not given', 'لم يُضَف') ?></dd>
      <?php endif; ?>
      <dt><?= erBi('Release due', 'موعد التحويل') ?></dt><dd><?= e((string) ($one['release_due_at'] ?: '—')) ?></dd></dl>
    <?php if (erShipReady() && in_array($one['status'], ['paid', 'shipped'], true)): $se = (string) ($_GET['ship_err'] ?? ''); if ($se === 'refund') $se = ''; ?>
    <form id="ship" method="post" action="admin_orders.php" class="card" style="margin:var(--space-sm) 0;padding:var(--space-sm)"><?= csrfField() ?><input type="hidden" name="do" value="ship"><input type="hidden" name="id" value="<?= (int) $one['id'] ?>">
      <h3 style="margin:0 0 6px;font-size:var(--fs-body)"><?= $one['status'] === 'shipped' ? erBi('Correct the tracking details', 'صحّح بيانات التتبع') : erBi('Mark as on its way', 'سجّل أنه في الطريق') ?></h3>
      <?php if ($se !== ''): ?><p class="err-box" role="alert"><?= $se === 'number' ? erBi('Please type a tracking number (letters and digits, 4 to 40)', 'يرجى كتابة رقم تتبع (حروف وأرقام، من 4 إلى 40)') : ($se === 'company' ? erBi('Please choose the shipping company', 'يرجى اختيار شركة الشحن') : erBi('This order cannot be changed now', 'لا يمكن تغيير هذا الطلب الآن')) ?></p><?php endif; ?>
      <div class="field"><label for="sh-co"><?= erBi('Shipping company', 'شركة الشحن') ?></label><select id="sh-co" name="company" required><option value=""><?= erIsAr() ? 'اختر' : 'Choose' ?></option>
        <?php foreach (ER_SHIP_COMPANIES as $k => $c): ?><option value="<?= e($k) ?>"<?= ($one['ship_company'] ?? '') === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $c[1] : $c[0]) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="sh-no"><?= erBi('Tracking number', 'رقم التتبع') ?></label><input id="sh-no" name="tracking" required maxlength="40" dir="ltr" value="<?= e((string) ($one['ship_tracking'] ?? '')) ?>"<?= $se === 'number' ? ' aria-invalid="true"' : '' ?>></div>
      <p class="mini"><?= erBi('The collector gets an email with both. The artist only sees "On its way"', 'يصل المقتني بريد بهما. ولا يرى الفنان إلا «في الطريق»') ?></p>
      <button class="btn btn-accent btn-sm"><?= $one['status'] === 'shipped' ? erBi('Save and tell the collector', 'احفظ وأبلغ المقتني') : erBi('On its way: tell the collector', 'في الطريق: أبلغ المقتني') ?></button></form>
    <?php endif; ?>
    <?php if (!empty($one['ship_tracking'])): ?><p class="mini"><?= erShipHtml($one) ?></p><?php endif; ?>
    <div class="acts"><?php foreach (ER_ORDER_FLOW[$one['status']] ?? [] as $to): if ($to === 'paid' || $to === 'complaint' || $to === 'shipped') continue; ?>
      <form method="post" action="admin_orders.php"><?= csrfField() ?><input type="hidden" name="do" value="<?= $to ?>"><input type="hidden" name="id" value="<?= (int) $one['id'] ?>"><input type="hidden" name="back" value="<?= (int) $one['id'] ?>">
        <button class="btn btn-sm <?= in_array($to, ['refunded', 'cancelled'], true) ? 'btn-danger' : 'btn-accent' ?>"><?= erBi(ER_ORDER_STATUS[$to][0], ER_ORDER_STATUS[$to][1]) ?></button></form><?php endforeach; ?></div>
    <ul class="mini"><?php foreach ($events as $ev): ?><li><?= e($ev['created_at'] . ' · ' . ($ev['from_status'] ?: '—') . ' → ' . $ev['to_status'] . ' · ' . $ev['actor_type'] . ($ev['note'] !== '' ? ' · ' . $ev['note'] : '')) ?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <div class="card"><h2><?= erBi('Open complaints', 'الشكاوى المفتوحة') ?> (<?= count($complaints) ?>)</h2>
    <?php if (!$complaints): ?><p class="mini"><?= erBi('None', 'لا يوجد') ?></p><?php endif; ?>
    <?php foreach ($complaints as $c): ?>
    <div class="o-row"><span><b><?= e($c['order_no'] . ' · ' . $c['title']) ?></b><span class="mini" style="display:block" dir="auto"><?= e((string) $c['reason']) ?></span></span>
      <span class="acts"><?php foreach (['released' => 'btn-accent', 'refunded' => 'btn-danger'] as $to => $cls): ?><form method="post" action="admin_orders.php"><?= csrfField() ?><input type="hidden" name="do" value="<?= $to ?>"><input type="hidden" name="id" value="<?= (int) $c['order_id'] ?>">
        <button class="btn btn-sm <?= $cls ?>"><?= $to === 'released' ? erBi('Release to the artist', 'حوّل للفنان') : erBi('Refund the collector', 'أعد المبلغ للمقتني') ?></button></form><?php endforeach; ?></span></div>
    <?php endforeach; ?></div>

  <div class="card"><h2><?= erBi('Orders', 'الطلبات') ?> (<?= count($orders) ?>)</h2>
    <?php if (!$orders): ?><p class="mini"><?= erBi('No orders yet', 'لا طلبات بعد') ?></p><?php endif; ?>
    <?php foreach ($orders as $o): ?><a class="o-row" href="admin_orders.php?id=<?= (int) $o['id'] ?>"><span><b><?= e($o['order_no'] . ' · ' . $o['title']) ?></b><span class="mini" style="display:block"><?= number_format((float) $o['amount'], 2) ?> SAR · <?= e((string) $o['buyer_name']) ?> · <?= e((string) $o['created_at']) ?></span></span><?= erOrderPill((string) $o['status']) ?></a><?php endforeach; ?></div>

  <div class="card"><h2><?= erBi('Artist payouts', 'مستحقات الفنانين') ?></h2>
    <?php if (!$payouts): ?><p class="mini"><?= erBi('No payouts yet', 'لا مستحقات بعد') ?></p><?php endif; ?>
    <?php foreach ($payouts as $p): ?><div class="o-row"><span><b><?= e($p['artist_en']) ?> · <?= number_format((float) $p['amount'], 2) ?> <?= e((string) $p['currency']) ?></b><span class="mini" style="display:block"><?= e((string) $p['note']) ?> · <?= e((string) $p['created_at']) ?><?= $p['reference'] ? ' · ' . e((string) $p['reference']) : '' ?></span>
      <?php require_once __DIR__ . '/bank_lib.php'; $bk = erBankApproved((int) $p['artist_id']); /* approved bank details, last 4 digits; the full IBAN opens for the owner only (29 Nov 2026) */ ?><span class="mini" style="display:block"><?= $bk ? erBi('Bank: ', 'البنك: ') . e((string) $bk['bank_name']) . ' · <span dir="ltr">' . erBankMasked($bk) . '</span> · <a href="' . e(erBankViewUrl((int) $bk['id'])) . '" target="_blank" rel="noopener">' . erBi('Full IBAN', 'الآيبان كاملا') . '</a>' : erBi('No approved bank details yet', 'لا بيانات بنكية معتمدة بعد') ?></span></span>
      <?php if ($p['status'] === 'pending'): ?><form method="post" action="admin_orders.php" class="acts"><?= csrfField() ?><input type="hidden" name="do" value="payout_paid"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <input name="reference" required maxlength="120" placeholder="<?= e('Bank reference · مرجع التحويل') ?>" style="max-width:200px"><button class="btn btn-accent btn-sm"><?= erBi('Mark paid', 'سجّل الدفع') ?></button></form>
      <?php else: ?><span class="pillx on"><?= e((string) $p['status']) ?></span><?php endif; ?></div><?php endforeach; ?></div>
<?php erAdminBottom();
