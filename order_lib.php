<?php
/* =====================================================================
 *  order_lib.php — orders and escrow: READY BUT SWITCHED OFF (2 Nov 2026).
 *  No payment provider is connected. Nothing here can take money.
 *
 *  Switched on ONLY when all three are true (erPaymentsOn):
 *    1. config.php on the server has define('ERTSSAM_PAYMENT_GATEWAY', 'moyasar' | 'tap' | 'hyperpay')
 *       and that provider's keys (not built yet: a gateway file must be written for it)
 *    2. the commercial registration number is set (ER_COMPANY_CR / ERTSSAM_COMPANY_CR)
 *    3. the admin setting site_settings 'payments_enabled' = '1'
 *  Until then every page that would show orders answers 404, and no buy
 *  button exists anywhere on the site.
 *
 *  How the money moves once it is on (escrow):
 *    created → paid (the provider confirms) → shipped → delivered
 *    → the collector presses "I received the artwork" (erOrderConfirm) with 1 to 3 private
 *      photos of the artwork as received and the tick "arrived in good condition"
 *      (owner, 14 Nov 2026), or the order has been "delivered" for ER_PAYOUT_ASK_DAYS (7)
 *      days with no complaint: a payout
 *      approval request goes to the owner (Admin → Waiting for approval).
 *      The collector gets one reminder after ER_PAYOUT_REMIND_DAYS (1) day.
 *      (erOrderPayoutChecks, once a day; owner, 14 Nov 2026: no fixed 7-day wait)
 *    → released ONLY when the admin approves (erOrderMove refuses anyone else)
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
require_once __DIR__ . '/gallery_lib.php';   // erSetting

const ER_ORDER_KINDS = ['artwork' => ['Artwork', 'عمل فني'], 'gift' => ['Gift', 'هدية'], 'commission' => ['Private commission', 'عمل خاص'],
                        'course' => ['Course ticket', 'تذكرة دورة'], 'workshop' => ['Workshop ticket', 'تذكرة ورشة']];
const ER_ORDER_STATUS = ['created' => ['Waiting for payment', 'بانتظار الدفع'], 'paid' => ['Paid, held by ERTSSAM', 'مدفوع، محفوظ لدى ارتسام'],
                         'shipped' => ['On its way', 'في الطريق'], 'delivered' => ['Delivered', 'تم التسليم'], 'complaint' => ['Complaint open', 'شكوى مفتوحة'],
                         'released' => ['Completed, artist paid', 'مكتمل، دُفع للفنان'], 'refunded' => ['Refunded', 'مُسترد'], 'cancelled' => ['Cancelled', 'ملغى']];
/* Which status may follow which (anything else is refused) */
const ER_ORDER_FLOW = ['created' => ['paid', 'cancelled'], 'paid' => ['shipped', 'delivered', 'refunded'], 'shipped' => ['delivered', 'refunded'],
                       'delivered' => ['released', 'complaint'], 'complaint' => ['released', 'refunded']];
const ER_PAYOUT_ASK_DAYS = 7;      // "delivered" this many days with no complaint → the payout request goes to the owner anyway
const ER_PAYOUT_REMIND_DAYS = 1;   // the collector's one reminder to send "I received the artwork"
/* Receipt photos: private (only the admin, the artist of the order and the collector who sent them, through receipt_photo.php), never public */
const ER_RECEIPT_DIR = '.private/receipts/';
const ER_RECEIPT_MAX = 3;
const ER_GATEWAYS = ['moyasar' => 'Moyasar', 'tap' => 'Tap Payments', 'hyperpay' => 'HyperPay'];

function erOrdersReady(): bool { return erHasTable('orders') && erHasTable('order_events') && erHasTable('order_complaints'); }
function erGatewayName(): string {
    $g = defined('ERTSSAM_PAYMENT_GATEWAY') ? (string) ERTSSAM_PAYMENT_GATEWAY : '';
    if (isset(ER_GATEWAYS[$g])) return $g;
    /* The Moyasar connection is written (pay_lib.php): it counts as ready once its TEST key is saved (owner, 15 Dec 2026) */
    require_once __DIR__ . '/pay_lib.php';
    return erPayTestKey(erKey('ERTSSAM_MOYASAR_SK')) ? 'moyasar' : '';
}
/* What is still missing before payments can be switched on: [[en, ar], ...] */
function erPaymentsMissing(): array {
    $m = [];
    if (!erOrdersReady()) $m[] = ['The orders tables (night_update.sql)', 'جداول الطلبات (night_update.sql)'];
    if (erGatewayName() === '') $m[] = ['The Moyasar TEST key, saved by you on a one-time locked page (the connection is written)', 'مفتاح ميسر التجريبي، تحفظه أنت في صفحة مقفلة لمرة واحدة (الربط جاهز)'];
    if (function_exists('erCompanyCr') ? erCompanyCr() === '' : true) $m[] = ['The commercial registration number (ERTSSAM_COMPANY_CR in config.php)', 'رقم السجل التجاري (ERTSSAM_COMPANY_CR في config.php)'];
    if (erSetting('payments_enabled', '0') !== '1') $m[] = ['The owner’s final "switch on" (setting payments_enabled)', 'موافقة المالك النهائية بالتشغيل (الإعداد payments_enabled)'];
    return $m;
}
function erPaymentsOn(): bool { return erPaymentsMissing() === []; }
function erCommissionRate(): float { return erCommissionPct(); }   // one number, Admin → Settings (platform_lib.php)
/* ERTSSAM's share and the artist's share of an amount (before VAT), in SAR with 2 decimals */
function erSplitAmount(float $amount, ?float $rate = null): array {
    $rate = $rate ?? erCommissionRate();
    $fee = round($amount * $rate / 100, 2);
    return ['rate' => $rate, 'commission' => $fee, 'artist' => round($amount - $fee, 2)];
}
function erOrderNewNo(): string {
    $abc = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    for ($i = 0; $i < 20; $i++) {
        $n = 'O-' . date('Y') . '-'; for ($j = 0; $j < 6; $j++) $n .= $abc[random_int(0, 31)];
        $st = getDB()->prepare('SELECT 1 FROM orders WHERE order_no = :n'); $st->execute([':n' => $n]);
        if (!$st->fetchColumn()) return $n;
    }
    throw new RuntimeException('no free order number');
}
/* Makes an order (status created). Refused (null) while payments are off. */
function erOrderCreate(string $kind, ?int $refId, array $buyer, float $amount, ?int $artistId, string $title, float $vat = 0.0): ?int {
    if (!erPaymentsOn() || !isset(ER_ORDER_KINDS[$kind]) || $amount <= 0) return null;
    /* $amount = the artist's price BEFORE VAT; the commission is worked out on it, VAT (vat_lib.php) is added on top when active (owner, 28 Nov 2026) */
    require_once __DIR__ . '/vat_lib.php';
    $split = erSplitAmount($amount);
    if ($vat <= 0) $vat = erVatOf($amount);
    $amount = round($amount + $vat, 2);
    $no = erOrderNewNo();
    getDB()->prepare('INSERT INTO orders (order_no, kind, ref_id, buyer_user_id, buyer_name, buyer_email, buyer_phone, artist_id, title, amount, vat_amount, commission_rate, commission_amount, artist_amount, gateway)
                      VALUES (:no, :k, :r, :bu, :bn, :be, :bp, :a, :t, :am, :v, :cr, :ca, :aa, :g)')
           ->execute([':no' => $no, ':k' => $kind, ':r' => $refId, ':bu' => $buyer['user_id'] ?? null, ':bn' => mb_substr((string) ($buyer['name'] ?? ''), 0, 150),
                      ':be' => mb_substr((string) ($buyer['email'] ?? ''), 0, 190), ':bp' => mb_substr((string) ($buyer['phone'] ?? ''), 0, 30), ':a' => $artistId,
                      ':t' => mb_substr($title, 0, 255), ':am' => round($amount, 2), ':v' => round($vat, 2), ':cr' => $split['rate'], ':ca' => $split['commission'],
                      ':aa' => $kind === 'course' || $kind === 'workshop' ? 0 : $split['artist'], ':g' => erGatewayName()]);
    $id = (int) getDB()->lastInsertId();
    /* the order keeps its own frozen copy of the collector's delivery address (owner, 29 Nov 2026; address_lib.php); gifts go to the recipient's address on the gift request */
    if (in_array($kind, ['artwork', 'commission'], true) && !empty($buyer['user_id'])) { require_once __DIR__ . '/address_lib.php'; erAddrAttachToOrder($id, (int) $buyer['user_id']); }
    erOrderEvent($id, '', 'created', null, 'order made');
    return $id;
}
function erOrderEvent(int $orderId, string $from, string $to, ?array $actor, string $note = ''): void {
    $actor = $actor ?? ['type' => 'system', 'id' => null];
    getDB()->prepare('INSERT INTO order_events (order_id, from_status, to_status, actor_type, actor_id, note) VALUES (:o, :f, :t, :at, :ai, :n)')
           ->execute([':o' => $orderId, ':f' => $from, ':t' => $to, ':at' => $actor['type'], ':ai' => $actor['id'], ':n' => mb_substr($note, 0, 500)]);
    erLog('order_' . $to, 'order', $orderId, $note, $actor);
}
function erOrderGet(int $id): ?array { $st = getDB()->prepare('SELECT * FROM orders WHERE id = :id'); $st->execute([':id' => $id]); return $st->fetch() ?: null; }
/* Moves an order one step, only along ER_ORDER_FLOW. Release also makes the artist's payout. */
function erOrderMove(int $id, string $to, ?array $actor, string $note = ''): bool {
    $db = getDB();
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE'); $st->execute([':id' => $id]);
        $o = $st->fetch();
        if (!$o || !in_array($to, ER_ORDER_FLOW[$o['status']] ?? [], true)) { $db->rollBack(); return false; }
        if ($to === 'released' && ($actor['type'] ?? '') !== 'admin') { $db->rollBack(); return false; }   // the artist is paid only after the owner approves (14 Nov 2026)
        $set = ['status = :s']; $args = [':s' => $to, ':id' => $id];
        if ($to === 'paid')      $set[] = 'paid_at = NOW()';
        if ($to === 'shipped')   $set[] = 'shipped_at = NOW()';
        if ($to === 'delivered') { $set[] = 'delivered_at = NOW()'; $set[] = 'release_due_at = NOW() + INTERVAL ' . ER_PAYOUT_ASK_DAYS . ' DAY'; }   // when the payout request goes to the owner if the collector says nothing
        if ($to === 'released')  $set[] = 'released_at = NOW()';
        $db->prepare('UPDATE orders SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($args);
        if ($to === 'released' && $o['artist_id'] && (float) $o['artist_amount'] > 0 && erHasColumn('payouts', 'order_id')) {
            $ex = $db->prepare('SELECT 1 FROM payouts WHERE order_id = :o'); $ex->execute([':o' => $id]);
            if (!$ex->fetchColumn()) $db->prepare("INSERT INTO payouts (artist_id, amount, currency, status, order_id, note) VALUES (:a, :m, :c, 'pending', :o, :n)")
                                       ->execute([':a' => (int) $o['artist_id'], ':m' => $o['artist_amount'], ':c' => $o['currency'], ':o' => $id, ':n' => 'Order ' . $o['order_no']]);
        }
        if (in_array($to, ['released', 'refunded'], true)) $db->prepare("UPDATE order_complaints SET status = :s, resolved_at = NOW(), resolution_note = :n WHERE order_id = :o AND status = 'open'")
                                                           ->execute([':s' => $to, ':n' => mb_substr($note, 0, 1000), ':o' => $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('erOrderMove: ' . $e->getMessage()); return false; }
    erOrderEvent($id, (string) $o['status'], $to, $actor, $note);
    if ($to === 'paid') {   // every paid order gets its invoice; an artwork also its certificate, on one email (owner, 27 Nov 2026)
        require_once __DIR__ . '/invoice_lib.php';
        if ($o['kind'] === 'artwork') erArtworkPaidMail($id); else erInvoiceSend('order', $id);
    }
    return true;
}
/* The collector: "I received the artwork" with 1 to 3 photos and the tick "arrived in good condition".
   Never pays the artist by itself: it sends the payout approval request to the owner straight away.
   Returns '' when done, else an error code: state, photo_none, photo_many, photo_type, photo_size, photo_save, condition */
function erOrderConfirm(int $id, int $buyerId, array $files = [], bool $goodCondition = false, bool $shareOk = false): string {
    $o = erOrderGet($id);
    if (!$o || (int) $o['buyer_user_id'] !== $buyerId || $o['status'] !== 'delivered' || $o['confirmed_at'] !== null) return 'state';
    if (!$goodCondition) return 'condition';
    $list = [];
    foreach ((array) ($files['tmp_name'] ?? []) as $i => $tmp) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $list[] = ['name' => $files['name'][$i] ?? '', 'type' => $files['type'][$i] ?? '', 'tmp_name' => $tmp, 'error' => $files['error'][$i] ?? 0, 'size' => $files['size'][$i] ?? 0];
    }
    if (!$list) return 'photo_none';
    if (count($list) > ER_RECEIPT_MAX) return 'photo_many';
    if (!erReceiptProtectDir()) return 'photo_save';
    require_once __DIR__ . '/artwork_lib.php';
    $saved = [];
    foreach ($list as $f) {
        $r = erStoreImage($f, ER_RECEIPT_DIR, true);   // real image check, 10 MB limit, turned upright, re-saved without GPS or other hidden data
        if (!$r['ok']) { foreach ($saved as $n) @unlink(__DIR__ . '/' . ER_RECEIPT_DIR . $n); return 'photo_' . (in_array($r['err'], ['type', 'size'], true) ? $r['err'] : 'save'); }
        $n = basename((string) $r['path']); @chmod(__DIR__ . '/' . ER_RECEIPT_DIR . $n, 0600); $saved[] = $n;
    }
    getDB()->prepare('UPDATE orders SET confirmed_at = NOW() WHERE id = :id')->execute([':id' => $id]);
    erLog('order_receipt', 'order', $id, json_encode(['photos' => $saved, 'good' => 1, 'share' => $shareOk ? 1 : 0]), ['type' => 'buyer', 'id' => $buyerId]);
    erOrderEvent($id, 'delivered', 'delivered', ['type' => 'buyer', 'id' => $buyerId], 'the collector sent "I received the artwork" with ' . count($saved) . ' photo(s)');
    erOrderPayoutAsk($o, 'the collector confirmed receipt with photos');
    require_once __DIR__ . '/collector_lib.php'; erCertLinkToCollector($o);   // the certificate now opens from My collection (owner, 24 Nov 2026)
    return '';
}
function erReceiptProtectDir(): bool {
    $dir = __DIR__ . '/' . ER_RECEIPT_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return false;
    foreach ([dirname($dir), $dir] as $d) {
        if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
        if (!is_file($d . '/index.html')) @file_put_contents($d . '/index.html', '');
    }
    return true;
}
/* The collector's receipt of one order: ['photos' => [...], 'good' => 1, 'share' => 0/1, 'at' => date] or null */
function erOrderReceipt(int $orderId): ?array {
    $st = getDB()->prepare("SELECT details, created_at FROM activity_log WHERE action = 'order_receipt' AND target_type = 'order' AND target_id = :id ORDER BY id DESC LIMIT 1");
    $st->execute([':id' => $orderId]); $r = $st->fetch();
    if (!$r) return null;
    $d = json_decode((string) $r['details'], true) ?: [];
    $d['photos'] = array_values(array_filter((array) ($d['photos'] ?? []), fn($n) => is_string($n) && preg_match('/^[a-f0-9]{16,64}\.(jpg|png|webp)$/', $n)));
    $d['at'] = $r['created_at'];
    return $d;
}
function erReceiptPhotoUrl(int $orderId, int $i): string { return 'receipt_photo.php?o=' . $orderId . '&n=' . $i; }
/* The payout approval request to the owner (Admin → Waiting for approval). Sent once per order.
   Ready for Bashro approvals later: the alert kind is 'payout' (alert_lib.php); Bashro has no type for it yet, so nothing is sent there. */
function erOrderPayoutAsk(array $o, string $why): void {
    if (erOrderLogged((int) $o['id'], 'order_payout_request')) return;
    erLog('order_payout_request', 'order', (int) $o['id'], $why, ['type' => 'system', 'id' => null]);
    try { require_once __DIR__ . '/alert_lib.php'; erAdminAlert('payout', 'Artist payout waiting for your approval: order ' . $o['order_no'], 'دفعة فنان بانتظار موافقتك: الطلب ' . $o['order_no'], 'admin.php#payouts'); } catch (Throwable $e) {}
}
function erOrderLogged(int $orderId, string $action): bool {
    $st = getDB()->prepare("SELECT 1 FROM activity_log WHERE action = :a AND target_type = 'order' AND target_id = :id LIMIT 1");
    $st->execute([':a' => $action, ':id' => $orderId]);
    return (bool) $st->fetchColumn();
}
/* Orders whose artist payout waits for the owner: delivered, no open complaint, and the collector pressed Received or 2 days have passed */
function erOrderPayoutWaiting(): array {
    if (!erOrdersReady()) return [];
    return getDB()->query("SELECT * FROM orders WHERE status = 'delivered' AND artist_id IS NOT NULL AND artist_amount > 0
                           AND (confirmed_at IS NOT NULL OR (release_due_at IS NOT NULL AND release_due_at <= NOW())) ORDER BY delivered_at LIMIT 200")->fetchAll();
}
/* The buyer: "Something is wrong" (holds the money until the admin decides) */
function erOrderComplain(int $id, int $buyerId, string $reason): bool {
    $o = erOrderGet($id);
    $reason = mb_substr(trim($reason), 0, 3000);
    if (!$o || (int) $o['buyer_user_id'] !== $buyerId || $o['status'] !== 'delivered' || mb_strlen($reason) < 5) return false;
    if (!erOrderMove($id, 'complaint', ['type' => 'buyer', 'id' => $buyerId], 'complaint')) return false;
    getDB()->prepare('INSERT INTO order_complaints (order_id, buyer_user_id, reason) VALUES (:o, :b, :r)')->execute([':o' => $id, ':b' => $buyerId, ':r' => $reason]);
    try { require_once __DIR__ . '/alert_lib.php'; erAdminAlert('order', 'Complaint on order ' . $o['order_no'], 'شكوى على الطلب ' . $o['order_no'], 'admin_orders.php?id=' . $id); } catch (Throwable $e) {}
    return true;
}
/* Once a day (theme_head.php): a reminder to collectors who have not sent "I received the artwork", and the payout
   request to the owner once an order has been delivered ER_PAYOUT_ASK_DAYS days with no complaint.
   Never pays anyone: the artist is paid only when the owner approves. */
function erOrderPayoutChecks(): int {
    if (!erPaymentsOn()) return 0;
    $db = getDB(); $n = erOrderStaleCleanup();
    $rows = $db->query("SELECT *, (release_due_at IS NOT NULL AND release_due_at <= NOW()) AS ask_due FROM orders WHERE status = 'delivered' AND confirmed_at IS NULL AND delivered_at IS NOT NULL
                        AND delivered_at <= NOW() - INTERVAL " . ER_PAYOUT_REMIND_DAYS . " DAY LIMIT 200")->fetchAll();
    foreach ($rows as $o) {
        if (!erOrderLogged((int) $o['id'], 'order_received_reminder') && filter_var($o['buyer_email'], FILTER_VALIDATE_EMAIL)) {
            erLog('order_received_reminder', 'order', (int) $o['id'], '', ['type' => 'system', 'id' => null]);
            try { require_once __DIR__ . '/request_lib.php';
                  erReqTellBuyer((string) $o['buyer_email'], 'Did your artwork arrive? · هل وصلك العمل الفني؟',
                      'Your order ' . $o['order_no'] . ' (' . $o['title'] . ') shows as delivered. If it arrived safely, please press "I received the artwork" in your dashboard and add a photo of it. If something is wrong, please tell us there.',
                      'يظهر طلبك ' . $o['order_no'] . ' (' . $o['title'] . ') على أنه تم تسليمه. إن وصلك بسلام، يرجى الضغط على «استلمت العمل» في لوحتك وإضافة صورة له. وإن كانت هناك مشكلة، أخبرنا من هناك.', 'my_orders.php'); } catch (Throwable $e) {}
            $n++;
        }
        if ((int) $o['ask_due'] === 1) { erOrderPayoutAsk($o, ER_PAYOUT_ASK_DAYS . ' days after delivery, no complaint'); $n++; }
    }
    return $n;
}
function erOrderAutoRelease(): int { return erOrderPayoutChecks(); }   // the old name, still called once a day by theme_head.php; it no longer releases anything
/* ---------------- Buying an artwork in the Gallery (owner, 15 Dec 2026) ----------------
   Built but SWITCHED OFF with payments (erPaymentsOn). The "Buy" button shows on the artwork page and in the
   Gallery window only while payments are on. Flow: checkout_address.php (delivery address) → checkout.php
   (price, VAT included when it is on, the buying and refund rules tick) → an order (created) and its payment
   (booking_payments kind 'order') → pay.php (ERTSSAM's admin-only test payment or Moyasar) → pay_return.php.
   One of a kind: when the payment is confirmed the artwork is marked sold in the same step; if someone else
   paid first, this payment is refunded at once and the owner is told (erOrderArtworkPaid).
   While one collector is paying, the artwork is held for them for ER_BUY_HOLD_MIN minutes. */
const ER_BUY_HOLD_MIN = 30;
function erArtworkBuyOn(): bool {
    try { return erPaymentsOn() && erHasTable('booking_payments'); } catch (Throwable $e) { return false; }
}
/* The artwork a collector may buy now, or null */
function erBuyableArtwork(int $aid): ?array {
    require_once __DIR__ . '/artwork_lib.php'; require_once __DIR__ . '/test_lib.php';
    $st = getDB()->prepare("SELECT a.*, " . erArtistNameSql('u') . " FROM artworks a JOIN users u ON u.id = a.artist_id
                            WHERE a.id = :id AND a.is_approved = 1 AND a.status = 'available' AND a.price > 0 AND COALESCE(u.is_banned, 0) = 0" . erNotDraftSql('a') . erNoTestSql('u.id'));
    $st->execute([':id' => $aid]);
    return $st->fetch() ?: null;
}
/* Another collector is paying for it right now (an order made in the last ER_BUY_HOLD_MIN minutes) */
function erArtworkHeldByOther(int $aid, int $uid): bool {
    $st = getDB()->prepare("SELECT 1 FROM orders WHERE kind = 'artwork' AND ref_id = :a AND status = 'created' AND COALESCE(buyer_user_id, 0) <> :u
                            AND created_at > NOW() - INTERVAL " . ER_BUY_HOLD_MIN . " MINUTE LIMIT 1");
    $st->execute([':a' => $aid, ':u' => $uid]);
    return (bool) $st->fetchColumn();
}
/* Checkout: makes (or reuses) the collector's order and its payment. Returns ['token' => …] or ['err' => code]:
   off, gone, own, held, address, rules, fail */
function erArtworkCheckout(int $aid, array $me, bool $rulesOk): array {
    if (!erArtworkBuyOn()) return ['err' => 'off'];
    if (($me['role'] ?? '') !== 'collector') return ['err' => 'own'];
    $art = erBuyableArtwork($aid);
    if (!$art) return ['err' => 'gone'];
    if ((int) $art['artist_id'] === (int) $me['id']) return ['err' => 'own'];
    if (!$rulesOk) return ['err' => 'rules'];
    require_once __DIR__ . '/address_lib.php';
    if (!erAddrReady() || !erAddrSaved((int) $me['id'])) return ['err' => 'address'];
    if (erArtworkHeldByOther($aid, (int) $me['id'])) return ['err' => 'held'];
    $uid = (int) $me['id'];
    $st = getDB()->prepare("SELECT id FROM orders WHERE kind = 'artwork' AND ref_id = :a AND buyer_user_id = :u AND status = 'created' AND amount = :am ORDER BY id DESC LIMIT 1");
    require_once __DIR__ . '/vat_lib.php';
    $st->execute([':a' => $aid, ':u' => $uid, ':am' => round((float) $art['price'] + erVatOf((float) $art['price']), 2)]);
    $oid = (int) ($st->fetchColumn() ?: 0);
    if ($oid) {   // the hold starts again, and the order takes the collector's address as it is now (it may have just been changed)
        getDB()->prepare('UPDATE orders SET created_at = NOW() WHERE id = :id')->execute([':id' => $oid]);
        getDB()->prepare('DELETE FROM shipping_addresses WHERE order_id = :o')->execute([':o' => $oid]);
        erAddrAttachToOrder($oid, $uid);
    }
    else {
        $name = trim((string) (($me['full_name_en'] ?? '') ?: ($me['full_name_ar'] ?? '')));
        $oid = (int) (erOrderCreate('artwork', $aid, ['user_id' => $uid, 'name' => $name, 'email' => (string) $me['email'], 'phone' => (string) ($me['phone'] ?? '')],
                                    (float) $art['price'], (int) $art['artist_id'], (string) ($art['title_en'] ?: $art['title_ar'])) ?? 0);
    }
    if (!$oid) return ['err' => 'fail'];
    $o = erOrderGet($oid);
    require_once __DIR__ . '/pay_lib.php';
    $pay = erPayNew('order', $oid, $uid, (float) $o['amount']);
    if (!$pay) return ['err' => 'fail'];
    erLog('order_checkout', 'order', $oid, 'artwork ' . $aid, ['type' => 'buyer', 'id' => $uid]);
    return ['token' => (string) $pay['token'], 'order' => $oid];
}
/* The payment of an artwork order is confirmed (booking_lib.php erBookingPaid): the artwork is marked sold in the same
   step, unless someone else bought it first: then the money goes back at once and the owner is told. */
function erOrderArtworkPaid(array $pay): bool {
    $o = erOrderGet((int) $pay['ref_id']);
    if (!$o || $o['kind'] !== 'artwork') return false;
    if ($o['status'] !== 'created') return in_array($o['status'], ['paid', 'shipped', 'delivered', 'released', 'complaint'], true);
    $db = getDB();
    $u = $db->prepare("UPDATE artworks SET status = 'sold'" . (erHasColumn('artworks', 'sold_at') ? ', sold_at = NOW()' : '') . " WHERE id = :a AND status = 'available'");
    $u->execute([':a' => (int) $o['ref_id']]);
    if ($u->rowCount() !== 1) {   // already sold to someone else (or taken off the Gallery): refund this payment
        require_once __DIR__ . '/pay_lib.php';
        $refunded = erPayRefund(erPayByToken((string) $pay['token']) ?? $pay);
        erOrderMove((int) $o['id'], 'cancelled', null, 'the artwork was no longer available when the payment came: ' . ($refunded ? 'refunded at once' : 'REFUND NEEDED by hand'));
        try { require_once __DIR__ . '/alert_lib.php'; erAdminAlert('order', 'Order ' . $o['order_no'] . ': paid after the artwork was sold' . ($refunded ? ', refunded' : ', REFUND NEEDED'), 'الطلب ' . $o['order_no'] . ': دُفع بعد بيع العمل' . ($refunded ? '، أُعيد المبلغ' : '، يلزم إرجاع المبلغ يدويا'), 'admin_orders.php?id=' . (int) $o['id']); } catch (Throwable $e) {}
        return false;
    }
    $db->prepare('UPDATE orders SET gateway = :g, gateway_ref = :r WHERE id = :id')->execute([':g' => (string) $pay['gateway'], ':r' => (string) $pay['gateway_ref'], ':id' => (int) $o['id']]);
    return erOrderMove((int) $o['id'], 'paid', null, 'paid by ' . $pay['gateway'] . ($pay['gateway_ref'] !== '' ? ' (' . $pay['gateway_ref'] . ')' : ''));
}
/* ---------------- Shipping tracking (owner, 15 Dec 2026; shipping_update.sql) ----------------
   The admin adds the shipping company and the tracking number to a paid order: it moves to "On its way" and
   the collector gets an email with both. The collector sees them in their dashboard; the artist sees only
   "On its way" (artist_studio.php never reads these columns). Each company links to its own official site. */
const ER_SHIP_COMPANIES = [
    'aramex' => ['Aramex', 'أرامكس', 'https://www.aramex.com/'],
    'smsa'   => ['SMSA Express', 'سمسا إكسبرس', 'https://www.smsaexpress.com/'],
    'spl'    => ['SPL (Saudi Post)', 'سبل (البريد السعودي)', 'https://splonline.com.sa/'],
    'naqel'  => ['Naqel Express', 'ناقل إكسبرس', 'https://www.naqelexpress.com/'],
    'dhl'    => ['DHL Express', 'دي إتش إل إكسبرس', 'https://www.dhl.com/sa-en/'],
    'other'  => ['Other', 'أخرى', ''],
];
function erShipReady(): bool { return erOrdersReady() && erHasColumn('orders', 'ship_company') && erHasColumn('orders', 'ship_tracking'); }
/* Cleans a tracking number: letters, digits and - only (Arabic digits turned into 0-9), 4 to 40 long; '' when wrong */
function erShipCleanNo(string $s): string {
    $s = strtoupper(preg_replace('/[\s]+/u', '', strtr($s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9'])));
    return preg_match('/^[A-Z0-9-]{4,40}$/', $s) ? $s : '';
}
/* The admin: paid → "On its way" with the company and number; on an order already on its way it corrects them.
   Returns '' when done, else: state, company, number */
function erOrderShip(int $id, string $company, string $number, array $actor): string {
    if (!erShipReady()) return 'state';
    $o = erOrderGet($id);
    if (!$o || !in_array($o['status'], ['paid', 'shipped'], true)) return 'state';
    if (!isset(ER_SHIP_COMPANIES[$company])) return 'company';
    $no = erShipCleanNo($number); if ($no === '') return 'number';
    getDB()->prepare('UPDATE orders SET ship_company = :c, ship_tracking = :n WHERE id = :id')->execute([':c' => $company, ':n' => $no, ':id' => $id]);
    $fix = $o['status'] === 'shipped';
    if (!$fix && !erOrderMove($id, 'shipped', $actor, 'shipped with ' . ER_SHIP_COMPANIES[$company][0] . ', tracking ' . $no)) return 'state';
    if ($fix) erOrderEvent($id, 'shipped', 'shipped', $actor, 'tracking corrected: ' . ER_SHIP_COMPANIES[$company][0] . ', ' . $no);
    erShipMail(erOrderGet($id) ?? $o, $fix);
    return '';
}
function erShipMail(array $o, bool $fix): void {
    $c = ER_SHIP_COMPANIES[$o['ship_company']] ?? ER_SHIP_COMPANIES['other'];
    $en = ($fix ? 'We corrected the tracking details of your order ' : 'Your artwork is on its way. Order ') . $o['order_no'] . ' (' . $o['title'] . ").\r\n"
        . 'Shipping company: ' . $c[0] . "\r\nTracking number: " . $o['ship_tracking'] . ($c[2] !== '' ? "\r\nTrack it on " . $c[2] : '')
        . "\r\nWhen it arrives, please press \"I received the artwork\" in your dashboard and add a photo of it.";
    $ar = ($fix ? 'صححنا بيانات تتبع طلبك ' : 'عملك الفني في الطريق إليك. الطلب ') . $o['order_no'] . ' (' . $o['title'] . ").\r\n"
        . 'شركة الشحن: ' . $c[1] . "\r\nرقم التتبع: " . $o['ship_tracking'] . ($c[2] !== '' ? "\r\nتتبّعه على " . $c[2] : '')
        . "\r\nحين يصلك، يرجى الضغط على «استلمت العمل» في لوحتك وإضافة صورة له.";
    try { require_once __DIR__ . '/request_lib.php'; erReqTellBuyer((string) $o['buyer_email'], 'Your artwork is on its way · عملك الفني في الطريق', $en, $ar, 'collector_dashboard.php?tab=orders'); } catch (Throwable $e) {}
}
/* What the collector sees: company (linked to its site) and tracking number, or '' */
function erShipHtml(array $o): string {
    if (empty($o['ship_tracking']) || !in_array($o['status'] ?? '', ['shipped', 'delivered', 'complaint', 'released'], true)) return '';
    $c = ER_SHIP_COMPANIES[$o['ship_company'] ?? ''] ?? ER_SHIP_COMPANIES['other'];
    $name = erBi($c[0], $c[1]);
    if ($c[2] !== '') $name = '<a href="' . e($c[2]) . '" target="_blank" rel="noopener noreferrer">' . $name . '</a>';
    return '<span class="ship-info">' . erBi('Shipping company', 'شركة الشحن') . ': ' . $name . ' · ' . erBi('Tracking number', 'رقم التتبع') . ': <bdi dir="ltr" class="ship-no">' . e((string) $o['ship_tracking']) . '</bdi></span>';
}
/* The short buying and refund rules shown at checkout (the full wording is in the Terms, section "Buying an artwork") */
function erArtworkBuyRules(): array {
    return [
        ['ERTSSAM keeps your payment safe and pays the artist only after you confirm the artwork arrived', 'يحتفظ ارتسام بدفعتك بأمان، ولا يدفع للفنان إلا بعد أن تؤكد وصول العمل'],
        ['You get an invoice and a certificate of authenticity by email', 'تصلك الفاتورة وشهادة الأصالة بالبريد'],
        ['You may cancel within 7 days of receiving the artwork, if it is unused and as you received it. You pay the return shipping, unless it arrived damaged or different from its description', 'يمكنك الإلغاء خلال 7 أيام من استلام العمل، إن لم يُستخدم وبقي كما استلمته. وتتحمل شحن الإرجاع، إلا إن وصل تالفا أو مختلفا عن وصفه'],
        ['If it arrives damaged or different from its description, tell us within 7 days with photos: we arrange the return and refund you in full', 'إن وصل تالفا أو مختلفا عن وصفه، أخبرنا خلال 7 أيام مع صور: نرتب الإرجاع ونرد لك المبلغ كاملا'],
        ['If delivery is more than 15 days later than the expected date, you may cancel and get your money back', 'إن تأخر التوصيل أكثر من 15 يوما عن الموعد المتوقع، يمكنك الإلغاء واسترداد مالك'],
    ];
}
/* Once a day: artwork orders left unpaid for 2 days are cancelled (their payment page has long expired) */
function erOrderStaleCleanup(): int {
    if (!erOrdersReady()) return 0;
    $rows = getDB()->query("SELECT id FROM orders WHERE kind = 'artwork' AND status = 'created' AND created_at < NOW() - INTERVAL 2 DAY LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $id) erOrderMove((int) $id, 'cancelled', null, 'not paid within 2 days');
    return count($rows);
}
function erOrderPill(string $s): string {
    $w = ER_ORDER_STATUS[$s] ?? [$s, $s];
    return '<span class="pillx' . (in_array($s, ['complaint', 'created'], true) ? ' warn' : (in_array($s, ['released'], true) ? ' on' : '')) . '">' . erBi($w[0], $w[1]) . '</span>';
}
