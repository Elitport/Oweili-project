<?php
/* =====================================================================
 *  order_lib.php — orders and escrow: READY BUT SWITCHED OFF (2 Nov 2026).
 *  No payment provider is connected. Nothing here can take money.
 *
 *  Switched on ONLY when all three are true (owPaymentsOn):
 *    1. config.php on the server has define('ERTSSAM_PAYMENT_GATEWAY', 'moyasar' | 'tap' | 'hyperpay')
 *       and that provider's keys (not built yet: a gateway file must be written for it)
 *    2. the commercial registration number is set (OW_COMPANY_CR / ERTSSAM_COMPANY_CR)
 *    3. the admin setting site_settings 'payments_enabled' = '1'
 *  Until then every page that would show orders answers 404, and no buy
 *  button exists anywhere on the site.
 *
 *  How the money moves once it is on (escrow):
 *    created → paid (the provider confirms) → shipped → delivered
 *    → the collector presses "I received the artwork" (owOrderConfirm) with 1 to 3 private
 *      photos of the artwork as received and the tick "arrived in good condition"
 *      (owner, 14 Nov 2026), or the order has been "delivered" for OW_PAYOUT_ASK_DAYS (7)
 *      days with no complaint: a payout
 *      approval request goes to the owner (Admin → Waiting for approval).
 *      The collector gets one reminder after OW_PAYOUT_REMIND_DAYS (1) day.
 *      (owOrderPayoutChecks, once a day; owner, 14 Nov 2026: no fixed 7-day wait)
 *    → released ONLY when the admin approves (owOrderMove refuses anyone else)
 *    → a payout row for the artist: amount minus ERTSSAM's commission
 *      (site_settings 'commission_rate', 15 by default, before VAT)
 *    delivered → complaint (the buyer's complaint button, before release)
 *      → the admin decides: released (pay the artist) or refunded
 *    created → cancelled; paid → refunded (the admin)
 *  Orders can be for: artwork, gift, commission, course, workshop.
 *  Every change is an order_events row (who, when, from, to, note).
 *  Tables: orders, order_events, order_complaints, payouts, site_settings
 * ===================================================================== */
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/gallery_lib.php';   // owSetting

const OW_ORDER_KINDS = ['artwork' => ['Artwork', 'عمل فني'], 'gift' => ['Gift', 'هدية'], 'commission' => ['Private commission', 'عمل خاص'],
                        'course' => ['Course ticket', 'تذكرة دورة'], 'workshop' => ['Workshop ticket', 'تذكرة ورشة']];
const OW_ORDER_STATUS = ['created' => ['Waiting for payment', 'بانتظار الدفع'], 'paid' => ['Paid, held by ERTSSAM', 'مدفوع، محفوظ لدى ارتسام'],
                         'shipped' => ['On its way', 'في الطريق'], 'delivered' => ['Delivered', 'تم التسليم'], 'complaint' => ['Complaint open', 'شكوى مفتوحة'],
                         'released' => ['Completed, artist paid', 'مكتمل، دُفع للفنان'], 'refunded' => ['Refunded', 'مُسترد'], 'cancelled' => ['Cancelled', 'ملغى']];
/* Which status may follow which (anything else is refused) */
const OW_ORDER_FLOW = ['created' => ['paid', 'cancelled'], 'paid' => ['shipped', 'delivered', 'refunded'], 'shipped' => ['delivered', 'refunded'],
                       'delivered' => ['released', 'complaint'], 'complaint' => ['released', 'refunded']];
const OW_PAYOUT_ASK_DAYS = 7;      // "delivered" this many days with no complaint → the payout request goes to the owner anyway
const OW_PAYOUT_REMIND_DAYS = 1;   // the collector's one reminder to send "I received the artwork"
/* Receipt photos: private (only the admin, the artist of the order and the collector who sent them, through receipt_photo.php), never public */
const OW_RECEIPT_DIR = '.private/receipts/';
const OW_RECEIPT_MAX = 3;
const OW_GATEWAYS = ['moyasar' => 'Moyasar', 'tap' => 'Tap Payments', 'hyperpay' => 'HyperPay'];

function owOrdersReady(): bool { return owHasTable('orders') && owHasTable('order_events') && owHasTable('order_complaints'); }
function owGatewayName(): string { $g = defined('ERTSSAM_PAYMENT_GATEWAY') ? (string) ERTSSAM_PAYMENT_GATEWAY : ''; return isset(OW_GATEWAYS[$g]) ? $g : ''; }
/* What is still missing before payments can be switched on: [[en, ar], ...] */
function owPaymentsMissing(): array {
    $m = [];
    if (!owOrdersReady()) $m[] = ['The orders tables (night_update.sql)', 'جداول الطلبات (night_update.sql)'];
    if (owGatewayName() === '') $m[] = ['A payment provider account (Moyasar, Tap or HyperPay), its keys in config.php, and its connection file written and tested', 'حساب لدى مزوّد دفع (Moyasar أو Tap أو HyperPay)، ومفاتيحه في config.php، وكتابة ملف الربط واختباره'];
    if (function_exists('owCompanyCr') ? owCompanyCr() === '' : true) $m[] = ['The commercial registration number (ERTSSAM_COMPANY_CR in config.php)', 'رقم السجل التجاري (ERTSSAM_COMPANY_CR في config.php)'];
    if (owSetting('payments_enabled', '0') !== '1') $m[] = ['The owner’s final "switch on" (setting payments_enabled)', 'موافقة المالك النهائية بالتشغيل (الإعداد payments_enabled)'];
    return $m;
}
function owPaymentsOn(): bool { return owPaymentsMissing() === []; }
function owCommissionRate(): float { return owCommissionPct(); }   // one number, Admin → Settings (platform_lib.php)
/* ERTSSAM's share and the artist's share of an amount (before VAT), in SAR with 2 decimals */
function owSplitAmount(float $amount, ?float $rate = null): array {
    $rate = $rate ?? owCommissionRate();
    $fee = round($amount * $rate / 100, 2);
    return ['rate' => $rate, 'commission' => $fee, 'artist' => round($amount - $fee, 2)];
}
function owOrderNewNo(): string {
    $abc = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    for ($i = 0; $i < 20; $i++) {
        $n = 'O-' . date('Y') . '-'; for ($j = 0; $j < 6; $j++) $n .= $abc[random_int(0, 31)];
        $st = getDB()->prepare('SELECT 1 FROM orders WHERE order_no = :n'); $st->execute([':n' => $n]);
        if (!$st->fetchColumn()) return $n;
    }
    throw new RuntimeException('no free order number');
}
/* Makes an order (status created). Refused (null) while payments are off. */
function owOrderCreate(string $kind, ?int $refId, array $buyer, float $amount, ?int $artistId, string $title, float $vat = 0.0): ?int {
    if (!owPaymentsOn() || !isset(OW_ORDER_KINDS[$kind]) || $amount <= 0) return null;
    /* $amount = the artist's price BEFORE VAT; the commission is worked out on it, VAT (vat_lib.php) is added on top when active (owner, 28 Nov 2026) */
    require_once __DIR__ . '/vat_lib.php';
    $split = owSplitAmount($amount);
    if ($vat <= 0) $vat = owVatOf($amount);
    $amount = round($amount + $vat, 2);
    $no = owOrderNewNo();
    getDB()->prepare('INSERT INTO orders (order_no, kind, ref_id, buyer_user_id, buyer_name, buyer_email, buyer_phone, artist_id, title, amount, vat_amount, commission_rate, commission_amount, artist_amount, gateway)
                      VALUES (:no, :k, :r, :bu, :bn, :be, :bp, :a, :t, :am, :v, :cr, :ca, :aa, :g)')
           ->execute([':no' => $no, ':k' => $kind, ':r' => $refId, ':bu' => $buyer['user_id'] ?? null, ':bn' => mb_substr((string) ($buyer['name'] ?? ''), 0, 150),
                      ':be' => mb_substr((string) ($buyer['email'] ?? ''), 0, 190), ':bp' => mb_substr((string) ($buyer['phone'] ?? ''), 0, 30), ':a' => $artistId,
                      ':t' => mb_substr($title, 0, 255), ':am' => round($amount, 2), ':v' => round($vat, 2), ':cr' => $split['rate'], ':ca' => $split['commission'],
                      ':aa' => $kind === 'course' || $kind === 'workshop' ? 0 : $split['artist'], ':g' => owGatewayName()]);
    $id = (int) getDB()->lastInsertId();
    /* the order keeps its own frozen copy of the collector's delivery address (owner, 29 Nov 2026; address_lib.php); gifts go to the recipient's address on the gift request */
    if (in_array($kind, ['artwork', 'commission'], true) && !empty($buyer['user_id'])) { require_once __DIR__ . '/address_lib.php'; owAddrAttachToOrder($id, (int) $buyer['user_id']); }
    owOrderEvent($id, '', 'created', null, 'order made');
    return $id;
}
function owOrderEvent(int $orderId, string $from, string $to, ?array $actor, string $note = ''): void {
    $actor = $actor ?? ['type' => 'system', 'id' => null];
    getDB()->prepare('INSERT INTO order_events (order_id, from_status, to_status, actor_type, actor_id, note) VALUES (:o, :f, :t, :at, :ai, :n)')
           ->execute([':o' => $orderId, ':f' => $from, ':t' => $to, ':at' => $actor['type'], ':ai' => $actor['id'], ':n' => mb_substr($note, 0, 500)]);
    owLog('order_' . $to, 'order', $orderId, $note, $actor);
}
function owOrderGet(int $id): ?array { $st = getDB()->prepare('SELECT * FROM orders WHERE id = :id'); $st->execute([':id' => $id]); return $st->fetch() ?: null; }
/* Moves an order one step, only along OW_ORDER_FLOW. Release also makes the artist's payout. */
function owOrderMove(int $id, string $to, ?array $actor, string $note = ''): bool {
    $db = getDB();
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE'); $st->execute([':id' => $id]);
        $o = $st->fetch();
        if (!$o || !in_array($to, OW_ORDER_FLOW[$o['status']] ?? [], true)) { $db->rollBack(); return false; }
        if ($to === 'released' && ($actor['type'] ?? '') !== 'admin') { $db->rollBack(); return false; }   // the artist is paid only after the owner approves (14 Nov 2026)
        $set = ['status = :s']; $args = [':s' => $to, ':id' => $id];
        if ($to === 'paid')      $set[] = 'paid_at = NOW()';
        if ($to === 'shipped')   $set[] = 'shipped_at = NOW()';
        if ($to === 'delivered') { $set[] = 'delivered_at = NOW()'; $set[] = 'release_due_at = NOW() + INTERVAL ' . OW_PAYOUT_ASK_DAYS . ' DAY'; }   // when the payout request goes to the owner if the collector says nothing
        if ($to === 'released')  $set[] = 'released_at = NOW()';
        $db->prepare('UPDATE orders SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($args);
        if ($to === 'released' && $o['artist_id'] && (float) $o['artist_amount'] > 0 && owHasColumn('payouts', 'order_id')) {
            $ex = $db->prepare('SELECT 1 FROM payouts WHERE order_id = :o'); $ex->execute([':o' => $id]);
            if (!$ex->fetchColumn()) $db->prepare("INSERT INTO payouts (artist_id, amount, currency, status, order_id, note) VALUES (:a, :m, :c, 'pending', :o, :n)")
                                       ->execute([':a' => (int) $o['artist_id'], ':m' => $o['artist_amount'], ':c' => $o['currency'], ':o' => $id, ':n' => 'Order ' . $o['order_no']]);
        }
        if (in_array($to, ['released', 'refunded'], true)) $db->prepare("UPDATE order_complaints SET status = :s, resolved_at = NOW(), resolution_note = :n WHERE order_id = :o AND status = 'open'")
                                                           ->execute([':s' => $to, ':n' => mb_substr($note, 0, 1000), ':o' => $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('owOrderMove: ' . $e->getMessage()); return false; }
    owOrderEvent($id, (string) $o['status'], $to, $actor, $note);
    if ($to === 'paid') {   // every paid order gets its invoice; an artwork also its certificate, on one email (owner, 27 Nov 2026)
        require_once __DIR__ . '/invoice_lib.php';
        if ($o['kind'] === 'artwork') owArtworkPaidMail($id); else owInvoiceSend('order', $id);
    }
    return true;
}
/* The collector: "I received the artwork" with 1 to 3 photos and the tick "arrived in good condition".
   Never pays the artist by itself: it sends the payout approval request to the owner straight away.
   Returns '' when done, else an error code: state, photo_none, photo_many, photo_type, photo_size, photo_save, condition */
function owOrderConfirm(int $id, int $buyerId, array $files = [], bool $goodCondition = false, bool $shareOk = false): string {
    $o = owOrderGet($id);
    if (!$o || (int) $o['buyer_user_id'] !== $buyerId || $o['status'] !== 'delivered' || $o['confirmed_at'] !== null) return 'state';
    if (!$goodCondition) return 'condition';
    $list = [];
    foreach ((array) ($files['tmp_name'] ?? []) as $i => $tmp) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $list[] = ['name' => $files['name'][$i] ?? '', 'type' => $files['type'][$i] ?? '', 'tmp_name' => $tmp, 'error' => $files['error'][$i] ?? 0, 'size' => $files['size'][$i] ?? 0];
    }
    if (!$list) return 'photo_none';
    if (count($list) > OW_RECEIPT_MAX) return 'photo_many';
    if (!owReceiptProtectDir()) return 'photo_save';
    require_once __DIR__ . '/artwork_lib.php';
    $saved = [];
    foreach ($list as $f) {
        $r = owStoreImage($f, OW_RECEIPT_DIR, true);   // real image check, 10 MB limit, turned upright, re-saved without GPS or other hidden data
        if (!$r['ok']) { foreach ($saved as $n) @unlink(__DIR__ . '/' . OW_RECEIPT_DIR . $n); return 'photo_' . (in_array($r['err'], ['type', 'size'], true) ? $r['err'] : 'save'); }
        $n = basename((string) $r['path']); @chmod(__DIR__ . '/' . OW_RECEIPT_DIR . $n, 0600); $saved[] = $n;
    }
    getDB()->prepare('UPDATE orders SET confirmed_at = NOW() WHERE id = :id')->execute([':id' => $id]);
    owLog('order_receipt', 'order', $id, json_encode(['photos' => $saved, 'good' => 1, 'share' => $shareOk ? 1 : 0]), ['type' => 'buyer', 'id' => $buyerId]);
    owOrderEvent($id, 'delivered', 'delivered', ['type' => 'buyer', 'id' => $buyerId], 'the collector sent "I received the artwork" with ' . count($saved) . ' photo(s)');
    owOrderPayoutAsk($o, 'the collector confirmed receipt with photos');
    require_once __DIR__ . '/collector_lib.php'; owCertLinkToCollector($o);   // the certificate now opens from My collection (owner, 24 Nov 2026)
    return '';
}
function owReceiptProtectDir(): bool {
    $dir = __DIR__ . '/' . OW_RECEIPT_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return false;
    foreach ([dirname($dir), $dir] as $d) {
        if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
        if (!is_file($d . '/index.html')) @file_put_contents($d . '/index.html', '');
    }
    return true;
}
/* The collector's receipt of one order: ['photos' => [...], 'good' => 1, 'share' => 0/1, 'at' => date] or null */
function owOrderReceipt(int $orderId): ?array {
    $st = getDB()->prepare("SELECT details, created_at FROM activity_log WHERE action = 'order_receipt' AND target_type = 'order' AND target_id = :id ORDER BY id DESC LIMIT 1");
    $st->execute([':id' => $orderId]); $r = $st->fetch();
    if (!$r) return null;
    $d = json_decode((string) $r['details'], true) ?: [];
    $d['photos'] = array_values(array_filter((array) ($d['photos'] ?? []), fn($n) => is_string($n) && preg_match('/^[a-f0-9]{16,64}\.(jpg|png|webp)$/', $n)));
    $d['at'] = $r['created_at'];
    return $d;
}
function owReceiptPhotoUrl(int $orderId, int $i): string { return 'receipt_photo.php?o=' . $orderId . '&n=' . $i; }
/* The payout approval request to the owner (Admin → Waiting for approval). Sent once per order.
   Ready for Bashro approvals later: the alert kind is 'payout' (alert_lib.php); Bashro has no type for it yet, so nothing is sent there. */
function owOrderPayoutAsk(array $o, string $why): void {
    if (owOrderLogged((int) $o['id'], 'order_payout_request')) return;
    owLog('order_payout_request', 'order', (int) $o['id'], $why, ['type' => 'system', 'id' => null]);
    try { require_once __DIR__ . '/alert_lib.php'; owAdminAlert('payout', 'Artist payout waiting for your approval: order ' . $o['order_no'], 'دفعة فنان بانتظار موافقتك: الطلب ' . $o['order_no'], 'admin.php#payouts'); } catch (Throwable $e) {}
}
function owOrderLogged(int $orderId, string $action): bool {
    $st = getDB()->prepare("SELECT 1 FROM activity_log WHERE action = :a AND target_type = 'order' AND target_id = :id LIMIT 1");
    $st->execute([':a' => $action, ':id' => $orderId]);
    return (bool) $st->fetchColumn();
}
/* Orders whose artist payout waits for the owner: delivered, no open complaint, and the collector pressed Received or 2 days have passed */
function owOrderPayoutWaiting(): array {
    if (!owOrdersReady()) return [];
    return getDB()->query("SELECT * FROM orders WHERE status = 'delivered' AND artist_id IS NOT NULL AND artist_amount > 0
                           AND (confirmed_at IS NOT NULL OR (release_due_at IS NOT NULL AND release_due_at <= NOW())) ORDER BY delivered_at LIMIT 200")->fetchAll();
}
/* The buyer: "Something is wrong" (holds the money until the admin decides) */
function owOrderComplain(int $id, int $buyerId, string $reason): bool {
    $o = owOrderGet($id);
    $reason = mb_substr(trim($reason), 0, 3000);
    if (!$o || (int) $o['buyer_user_id'] !== $buyerId || $o['status'] !== 'delivered' || mb_strlen($reason) < 5) return false;
    if (!owOrderMove($id, 'complaint', ['type' => 'buyer', 'id' => $buyerId], 'complaint')) return false;
    getDB()->prepare('INSERT INTO order_complaints (order_id, buyer_user_id, reason) VALUES (:o, :b, :r)')->execute([':o' => $id, ':b' => $buyerId, ':r' => $reason]);
    try { require_once __DIR__ . '/alert_lib.php'; owAdminAlert('order', 'Complaint on order ' . $o['order_no'], 'شكوى على الطلب ' . $o['order_no'], 'admin_orders.php?id=' . $id); } catch (Throwable $e) {}
    return true;
}
/* Once a day (theme_head.php): a reminder to collectors who have not sent "I received the artwork", and the payout
   request to the owner once an order has been delivered OW_PAYOUT_ASK_DAYS days with no complaint.
   Never pays anyone: the artist is paid only when the owner approves. */
function owOrderPayoutChecks(): int {
    if (!owPaymentsOn()) return 0;
    $db = getDB(); $n = 0;
    $rows = $db->query("SELECT *, (release_due_at IS NOT NULL AND release_due_at <= NOW()) AS ask_due FROM orders WHERE status = 'delivered' AND confirmed_at IS NULL AND delivered_at IS NOT NULL
                        AND delivered_at <= NOW() - INTERVAL " . OW_PAYOUT_REMIND_DAYS . " DAY LIMIT 200")->fetchAll();
    foreach ($rows as $o) {
        if (!owOrderLogged((int) $o['id'], 'order_received_reminder') && filter_var($o['buyer_email'], FILTER_VALIDATE_EMAIL)) {
            owLog('order_received_reminder', 'order', (int) $o['id'], '', ['type' => 'system', 'id' => null]);
            try { require_once __DIR__ . '/request_lib.php';
                  owReqTellBuyer((string) $o['buyer_email'], 'Did your artwork arrive? · هل وصلك العمل الفني؟',
                      'Your order ' . $o['order_no'] . ' (' . $o['title'] . ') shows as delivered. If it arrived safely, please press "I received the artwork" in your dashboard and add a photo of it. If something is wrong, please tell us there.',
                      'يظهر طلبك ' . $o['order_no'] . ' (' . $o['title'] . ') على أنه تم تسليمه. إن وصلك بسلام، يرجى الضغط على «استلمت العمل» في لوحتك وإضافة صورة له. وإن كانت هناك مشكلة، أخبرنا من هناك.', 'my_orders.php'); } catch (Throwable $e) {}
            $n++;
        }
        if ((int) $o['ask_due'] === 1) { owOrderPayoutAsk($o, OW_PAYOUT_ASK_DAYS . ' days after delivery, no complaint'); $n++; }
    }
    return $n;
}
function owOrderAutoRelease(): int { return owOrderPayoutChecks(); }   // the old name, still called once a day by theme_head.php; it no longer releases anything
function owOrderPill(string $s): string {
    $w = OW_ORDER_STATUS[$s] ?? [$s, $s];
    return '<span class="pillx' . (in_array($s, ['complaint', 'created'], true) ? ' warn' : (in_array($s, ['released'], true) ? ' on' : '')) . '">' . owBi($w[0], $w[1]) . '</span>';
}
