<?php
/* =====================================================================
 *  pay_lib.php — payments for course bookings and museum tickets
 *  (owner, 14 Nov 2026). TEST MODE ONLY. No real money can move here.
 *
 *  Providers:
 *    test     our own test page (pay_test.php): always there in test mode
 *    moyasar  mada, cards, Apple Pay (Moyasar hosted invoice page)
 *    tabby    Tabby, pay in 4
 *    tamara   Tamara, pay in instalments
 *  A provider shows only when its TEST keys are in config.php on the server
 *  (never in GitHub, never in chat):
 *    define('ERTSSAM_MOYASAR_SK', 'sk_test_…');       // Moyasar secret key, test
 *    define('ERTSSAM_TABBY_PK', 'pk_test_…');         // Tabby public key, test
 *    define('ERTSSAM_TABBY_SK', 'sk_test_…');         // Tabby secret key, test
 *    define('ERTSSAM_TABBY_MERCHANT', '…');           // Tabby merchant code
 *    define('ERTSSAM_TAMARA_TOKEN', '…');             // Tamara sandbox API token
 *  Live keys are refused (a Moyasar or Tabby key that does not say "test"),
 *  and Tamara always talks to its sandbox.
 *  The amount is always checked again with the provider before a booking
 *  is marked paid. Nothing here has been tried against the providers yet:
 *  that needs their test keys.
 *  Tables: booking_payments
 * ===================================================================== */
require_once __DIR__ . '/booking_lib.php';

const ER_PAY_NAMES = [
    'test'    => ['Test payment (no real money)', 'دفع تجريبي (بلا مال حقيقي)'],
    'moyasar' => ['mada, card or Apple Pay (Moyasar)', 'مدى أو البطاقة أو Apple Pay (ميسر)'],
    'tabby'   => ['Tabby: split in 4', 'تابي: قسّمها على 4'],
    'tamara'  => ['Tamara: pay in instalments', 'تمارا: ادفع على دفعات'],
];
const ER_TAMARA_HOST = 'https://api-sandbox.tamara.co';
const ER_TABBY_HOST  = 'https://api.tabby.sa';
const ER_MOYASAR_HOST = 'https://api.moyasar.com/v1';

function erKey(string $name): string {
    if (defined($name) && trim((string) constant($name)) !== '') return trim((string) constant($name));
    /* The Moyasar TEST key can also be saved by the owner on a one-time locked page (15 Dec 2026): a small file in the
       private folder next to the website (outside public_html, 0600), never in GitHub, never shown again */
    $file = erPayKeysFile(); $map = ['ERTSSAM_MOYASAR_SK' => 'moyasar_sk'];
    if (!isset($map[$name])) return '';
    static $keys = null;
    if ($keys === null) { $keys = []; if ($file !== '' && is_file($file)) { $k = @include $file; if (is_array($k)) $keys = $k; } }
    return trim((string) ($keys[$map[$name]] ?? ''));
}
function erPayKeysFile(): string { require_once __DIR__ . '/identity_lib.php'; return erIdBase() . 'pay-keys.php'; }
function erPayTestKey(string $k): bool { return $k !== '' && stripos($k, 'test') !== false; }
/* Which providers can be offered right now (artwork orders: only ERTSSAM's test payment and Moyasar, owner 15 Dec 2026) */
function erPayGatewaysFor(string $kind): array { $g = erPayGateways(); return $kind === 'order' ? array_values(array_intersect($g, ['test', 'moyasar'])) : $g; }
function erPayGateways(): array {
    $g = erIsAdmin() ? ['test'] : [];   // ERTSSAM's own test payment: only for the signed-in admin (owner, 14 Nov 2026), never for visitors
    if (erPayTestKey(erKey('ERTSSAM_MOYASAR_SK'))) $g[] = 'moyasar';
    if (erPayTestKey(erKey('ERTSSAM_TABBY_PK')) && erPayTestKey(erKey('ERTSSAM_TABBY_SK')) && erKey('ERTSSAM_TABBY_MERCHANT') !== '') $g[] = 'tabby';
    if (erKey('ERTSSAM_TAMARA_TOKEN') !== '') $g[] = 'tamara';
    return $g;
}
/* What each provider still needs (for Admin) */
function erPayKeysStatus(): array {
    return [
        'moyasar' => erPayTestKey(erKey('ERTSSAM_MOYASAR_SK')) ? '' : (erKey('ERTSSAM_MOYASAR_SK') !== '' ? 'live key refused' : 'ERTSSAM_MOYASAR_SK'),
        'tabby'   => (erPayTestKey(erKey('ERTSSAM_TABBY_PK')) && erPayTestKey(erKey('ERTSSAM_TABBY_SK')) && erKey('ERTSSAM_TABBY_MERCHANT') !== '') ? '' : 'ERTSSAM_TABBY_PK, ERTSSAM_TABBY_SK, ERTSSAM_TABBY_MERCHANT',
        'tamara'  => erKey('ERTSSAM_TAMARA_TOKEN') !== '' ? '' : 'ERTSSAM_TAMARA_TOKEN',
    ];
}

/* A payment row for one booking. Reuses the open one if there is one. */
function erPayNew(string $kind, int $refId, int $userId, float $amount): array {
    $db = getDB();
    $st = $db->prepare("SELECT * FROM booking_payments WHERE kind = :k AND ref_id = :r AND status = 'created' ORDER BY id DESC LIMIT 1");
    $st->execute([':k' => $kind, ':r' => $refId]);
    if ($p = $st->fetch()) {
        if ((float) $p['amount'] === round($amount, 2)) return $p;
        $db->prepare("UPDATE booking_payments SET status = 'cancelled' WHERE id = :id")->execute([':id' => $p['id']]);
    }
    $tok = bin2hex(random_bytes(16));
    $db->prepare('INSERT INTO booking_payments (token, kind, ref_id, user_id, amount, test_mode) VALUES (:t, :k, :r, :u, :a, 1)')
       ->execute([':t' => $tok, ':k' => $kind, ':r' => $refId, ':u' => $userId, ':a' => round($amount, 2)]);
    return erPayByToken($tok);
}
function erPayByToken(string $tok): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/', $tok)) return null;
    $st = getDB()->prepare('SELECT * FROM booking_payments WHERE token = :t'); $st->execute([':t' => $tok]);
    return $st->fetch() ?: null;
}
/* What the payment is for: title, buyer, the booking row */
function erPayWhat(array $pay): ?array {
    if ($pay['kind'] === 'order') {   // an artwork bought in the Gallery (owner, 15 Dec 2026; order_lib.php)
        require_once __DIR__ . '/order_lib.php';
        $o = erOrderGet((int) $pay['ref_id']); if (!$o) return null;
        $st = getDB()->prepare('SELECT title_en, title_ar, status FROM artworks WHERE id = :id'); $st->execute([':id' => (int) $o['ref_id']]); $a = $st->fetch() ?: [];
        $o['ref_no'] = $o['order_no'];
        return ['row' => $o, 'title_en' => (string) ($a['title_en'] ?? $o['title']), 'title_ar' => (string) (($a['title_ar'] ?? '') ?: ($a['title_en'] ?? $o['title'])),
                'name' => $o['buyer_name'], 'email' => $o['buyer_email'], 'phone' => $o['buyer_phone'], 'back' => 'checkout.php?artwork=' . (int) $o['ref_id'],
                'ok' => $o['status'] === 'created' && ($a['status'] ?? '') === 'available'];
    }
    if ($pay['kind'] === 'course') {
        $st = getDB()->prepare('SELECT * FROM course_registrations WHERE id = :id'); $st->execute([':id' => (int) $pay['ref_id']]); $r = $st->fetch();
        if (!$r) return null;
        $c = erCourseGet((int) $r['course_id']);
        return ['row' => $r, 'title_en' => (string) ($c['title_en'] ?? ''), 'title_ar' => (string) ($c['title_ar'] ?? ''), 'name' => $r['student_name'], 'email' => $r['student_email'], 'phone' => $r['student_phone'],
                'back' => 'course.php?id=' . (int) $r['course_id'], 'ok' => in_array($r['status'], ['pending', 'confirmed'], true)];
    }
    $st = getDB()->prepare('SELECT * FROM museum_tickets WHERE id = :id'); $st->execute([':id' => (int) $pay['ref_id']]); $t = $st->fetch();
    if (!$t) return null;
    $p = erMuseumGet((int) $t['place_id']);
    return ['row' => $t, 'title_en' => 'Tickets: ' . ($p['name_en'] ?? ''), 'title_ar' => 'تذاكر: ' . ($p['name_ar'] ?? ''), 'name' => $t['buyer_name'], 'email' => $t['buyer_email'], 'phone' => $t['buyer_phone'],
            'back' => 'ticket_buy.php?p=' . (int) $t['place_id'], 'ok' => in_array($t['status'], ['pending', 'paid'], true)];
}
function erPayReturnUrl(array $pay, string $g): string { return erSiteBase() . '/pay_return.php?t=' . $pay['token'] . '&g=' . $g; }

/* ---------------- calling a provider ---------------- */
function erPayHttp(string $method, string $url, array $headers, ?array $body = null, ?string $basicUser = null): array {
    if (!function_exists('curl_init')) return [0, null];
    $ch = curl_init($url);
    $h = array_merge(['Accept: application/json'], $headers);
    if ($body !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE)); }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8]);
    if ($basicUser !== null) curl_setopt($ch, CURLOPT_USERPWD, $basicUser . ':');
    $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$code, is_string($raw) ? json_decode($raw, true) : null];
}
function erPayNote(array $pay, string $note): void {
    getDB()->prepare('UPDATE booking_payments SET note = :n WHERE id = :id')->execute([':n' => mb_substr($note, 0, 500), ':id' => (int) $pay['id']]);
}

/* Starts the payment: returns the address to send the visitor to, or null (with a note saved) */
function erPayStart(array $pay, string $g): ?string {
    if (!in_array($g, erPayGatewaysFor((string) $pay['kind']), true) || $pay['status'] !== 'created') return null;
    $what = erPayWhat($pay); if (!$what || !$what['ok']) return null;
    getDB()->prepare('UPDATE booking_payments SET gateway = :g WHERE id = :id')->execute([':g' => $g, ':id' => (int) $pay['id']]);
    $halalas = (int) round((float) $pay['amount'] * 100);
    $ret = erPayReturnUrl($pay, $g);
    if ($g === 'test') return erBase() . 'pay_test.php?t=' . $pay['token'];
    if ($g === 'moyasar') {
        [$code, $j] = erPayHttp('POST', ER_MOYASAR_HOST . '/invoices', [], ['amount' => $halalas, 'currency' => 'SAR', 'description' => mb_substr($what['title_en'] . ' (' . $what['row']['ref_no'] . ')', 0, 250),
                                    'callback_url' => $ret . '&x=notify', 'success_url' => $ret, 'back_url' => erSiteBase() . '/' . $what['back'], 'metadata' => ['booking' => $pay['token']]], erKey('ERTSSAM_MOYASAR_SK'));
        if ($code >= 200 && $code < 300 && !empty($j['url']) && !empty($j['id'])) { erPaySetRef($pay, (string) $j['id']); return (string) $j['url']; }
        erPayNote($pay, 'moyasar start failed: HTTP ' . $code); return null;
    }
    $first = trim(strtok((string) $what['name'], ' ') ?: 'Customer'); $last = trim(substr((string) $what['name'], strlen($first))) ?: $first;
    $item = ['title' => mb_substr($what['title_en'], 0, 120), 'quantity' => 1, 'unit_price' => number_format((float) $pay['amount'], 2, '.', ''), 'reference_id' => $what['row']['ref_no'], 'category' => $pay['kind'] === 'course' ? 'Education' : 'Tickets'];
    if ($g === 'tabby') {
        [$code, $j] = erPayHttp('POST', ER_TABBY_HOST . '/api/v2/checkout', ['Authorization: Bearer ' . erKey('ERTSSAM_TABBY_PK')], [
            'payment' => ['amount' => number_format((float) $pay['amount'], 2, '.', ''), 'currency' => 'SAR', 'description' => $item['title'],
                          'buyer' => ['name' => $what['name'], 'email' => $what['email'], 'phone' => $what['phone']],
                          'order' => ['reference_id' => $what['row']['ref_no'], 'items' => [$item]],
                          'shipping_address' => ['city' => 'Jeddah', 'address' => 'Digital service, no shipping', 'zip' => '00000']],
            'lang' => erIsAr() ? 'ar' : 'en', 'merchant_code' => erKey('ERTSSAM_TABBY_MERCHANT'),
            'merchant_urls' => ['success' => $ret, 'cancel' => $ret . '&x=cancel', 'failure' => $ret . '&x=fail']]);
        $url = $j['configuration']['available_products']['installments'][0]['web_url'] ?? '';
        if ($code >= 200 && $code < 300 && $url !== '' && ($j['status'] ?? '') !== 'rejected' && !empty($j['payment']['id'])) { erPaySetRef($pay, (string) $j['payment']['id']); return (string) $url; }
        erPayNote($pay, 'tabby start failed: HTTP ' . $code . ' ' . (string) ($j['status'] ?? '')); return null;
    }
    if ($g === 'tamara') {
        $addr = ['first_name' => $first, 'last_name' => $last, 'line1' => 'Digital service, no shipping', 'city' => 'Jeddah', 'country_code' => 'SA', 'phone_number' => $what['phone']];
        $money = fn(float $v) => ['amount' => round($v, 2), 'currency' => 'SAR'];
        [$code, $j] = erPayHttp('POST', ER_TAMARA_HOST . '/checkout', ['Authorization: Bearer ' . erKey('ERTSSAM_TAMARA_TOKEN')], [
            'order_reference_id' => $what['row']['ref_no'], 'total_amount' => $money((float) $pay['amount']), 'description' => $item['title'], 'country_code' => 'SA',
            'payment_type' => 'PAY_BY_INSTALMENTS', 'instalments' => 3, 'locale' => erIsAr() ? 'ar_SA' : 'en_US',
            'items' => [['name' => $item['title'], 'type' => 'Digital', 'reference_id' => $what['row']['ref_no'], 'sku' => $what['row']['ref_no'], 'quantity' => 1,
                         'unit_price' => $money((float) $pay['amount']), 'total_amount' => $money((float) $pay['amount'])]],
            'consumer' => ['first_name' => $first, 'last_name' => $last, 'phone_number' => $what['phone'], 'email' => $what['email']],
            'shipping_address' => $addr, 'billing_address' => $addr, 'tax_amount' => $money(0), 'shipping_amount' => $money(0),
            'merchant_url' => ['success' => $ret, 'failure' => $ret . '&x=fail', 'cancel' => $ret . '&x=cancel', 'notification' => $ret . '&x=notify'], 'is_mobile' => false]);
        if ($code >= 200 && $code < 300 && !empty($j['checkout_url']) && !empty($j['order_id'])) { erPaySetRef($pay, (string) $j['order_id']); return (string) $j['checkout_url']; }
        erPayNote($pay, 'tamara start failed: HTTP ' . $code); return null;
    }
    return null;
}
function erPaySetRef(array $pay, string $ref): void {
    getDB()->prepare('UPDATE booking_payments SET gateway_ref = :r WHERE id = :id')->execute([':r' => mb_substr($ref, 0, 120), ':id' => (int) $pay['id']]);
}

/* Back from the provider: asks the provider itself whether the full amount was paid. Returns 'paid', 'failed' or 'waiting'. */
function erPayCheck(array $pay): string {
    $pay = erPayByToken((string) $pay['token']) ?? $pay;
    if ($pay['status'] === 'paid') return 'paid';
    if ($pay['status'] !== 'created') return 'failed';
    $g = (string) $pay['gateway']; $ref = (string) $pay['gateway_ref'];
    $halalas = (int) round((float) $pay['amount'] * 100); $amt = round((float) $pay['amount'], 2);
    $ok = false; $fail = false;
    if ($g === 'moyasar' && $ref !== '') {
        [$code, $j] = erPayHttp('GET', ER_MOYASAR_HOST . '/invoices/' . rawurlencode($ref), [], null, erKey('ERTSSAM_MOYASAR_SK'));
        $ok = $code === 200 && ($j['status'] ?? '') === 'paid' && (int) ($j['amount'] ?? 0) === $halalas && ($j['currency'] ?? '') === 'SAR';
        $fail = $code === 200 && in_array($j['status'] ?? '', ['failed', 'canceled', 'expired'], true);
    } elseif ($g === 'tabby' && $ref !== '') {
        [$code, $j] = erPayHttp('GET', ER_TABBY_HOST . '/api/v2/payments/' . rawurlencode($ref), ['Authorization: Bearer ' . erKey('ERTSSAM_TABBY_SK')]);
        $st = strtoupper((string) ($j['status'] ?? ''));
        if ($code === 200 && round((float) ($j['amount'] ?? 0), 2) === $amt && ($j['currency'] ?? '') === 'SAR') {
            if ($st === 'AUTHORIZED') {   // capture the full amount, as Tabby asks
                [$cc] = erPayHttp('POST', ER_TABBY_HOST . '/api/v2/payments/' . rawurlencode($ref) . '/captures', ['Authorization: Bearer ' . erKey('ERTSSAM_TABBY_SK')], ['amount' => number_format($amt, 2, '.', '')]);
                $ok = $cc >= 200 && $cc < 300;
            } elseif ($st === 'CLOSED') $ok = true;
        }
        $fail = in_array($st, ['REJECTED', 'EXPIRED'], true);
    } elseif ($g === 'tamara' && $ref !== '') {
        $auth = ['Authorization: Bearer ' . erKey('ERTSSAM_TAMARA_TOKEN')];
        [$code, $j] = erPayHttp('GET', ER_TAMARA_HOST . '/orders/' . rawurlencode($ref), $auth);
        $st = strtolower((string) ($j['status'] ?? ''));
        if ($code === 200 && round((float) ($j['total_amount']['amount'] ?? 0), 2) === $amt) {
            if ($st === 'approved') { [$ac] = erPayHttp('POST', ER_TAMARA_HOST . '/orders/' . rawurlencode($ref) . '/authorise', $auth, []); $st = $ac >= 200 && $ac < 300 ? 'authorised' : $st; }
            if ($st === 'authorised') {
                [$cc] = erPayHttp('POST', ER_TAMARA_HOST . '/payments/capture', $auth, ['order_id' => $ref, 'total_amount' => ['amount' => $amt, 'currency' => 'SAR'], 'shipping_info' => ['shipped_at' => gmdate('c'), 'shipping_company' => 'None (digital)']]);
                $ok = $cc >= 200 && $cc < 300;
            } elseif ($st === 'fully_captured') $ok = true;
        }
        $fail = in_array($st, ['declined', 'expired', 'canceled'], true);
    }
    if ($ok) return erBookingPaid($pay) ? 'paid' : 'failed';
    if ($fail) { erPayFail($pay, $g . ' said: not paid'); return 'failed'; }
    return 'waiting';
}
/* The test page: "Pay (test)" */
function erPayTestApprove(array $pay): bool {
    if ($pay['gateway'] !== 'test' || $pay['status'] !== 'created' || !erIsAdmin()) return false;   // admin only
    erPaySetRef($pay, 'TEST-' . strtoupper(bin2hex(random_bytes(4))));
    return erBookingPaid($pay);
}
function erPayFail(array $pay, string $note): void {
    getDB()->prepare("UPDATE booking_payments SET status = 'failed', note = :n WHERE id = :id AND status = 'created'")->execute([':n' => mb_substr($note, 0, 500), ':id' => (int) $pay['id']]);
}
/* Refund the whole amount. Test payments: nothing to call. */
function erPayRefund(array $pay): bool {
    if ($pay['status'] === 'refunded') return true;
    if ($pay['status'] !== 'paid') return false;
    $g = (string) $pay['gateway']; $ref = (string) $pay['gateway_ref']; $amt = round((float) $pay['amount'], 2); $ok = false;
    if ($g === 'test') $ok = true;
    elseif ($g === 'moyasar') {
        [$code, $inv] = erPayHttp('GET', ER_MOYASAR_HOST . '/invoices/' . rawurlencode($ref), [], null, erKey('ERTSSAM_MOYASAR_SK'));
        $pid = '';
        foreach (($inv['payments'] ?? []) as $p) if (($p['status'] ?? '') === 'paid') $pid = (string) $p['id'];
        if ($pid !== '') { [$rc] = erPayHttp('POST', ER_MOYASAR_HOST . '/payments/' . rawurlencode($pid) . '/refund', [], ['amount' => (int) round($amt * 100)], erKey('ERTSSAM_MOYASAR_SK')); $ok = $rc >= 200 && $rc < 300; }
    } elseif ($g === 'tabby') {
        [$rc] = erPayHttp('POST', ER_TABBY_HOST . '/api/v2/payments/' . rawurlencode($ref) . '/refunds', ['Authorization: Bearer ' . erKey('ERTSSAM_TABBY_SK')], ['amount' => number_format($amt, 2, '.', '')]);
        $ok = $rc >= 200 && $rc < 300;
    } elseif ($g === 'tamara') {
        [$rc] = erPayHttp('POST', ER_TAMARA_HOST . '/payments/simplified-refund/' . rawurlencode($ref), ['Authorization: Bearer ' . erKey('ERTSSAM_TAMARA_TOKEN')], ['total_amount' => ['amount' => $amt, 'currency' => 'SAR'], 'comment' => 'Booking cancelled']);
        $ok = $rc >= 200 && $rc < 300;
    }
    if ($ok) getDB()->prepare("UPDATE booking_payments SET status = 'refunded', refunded_at = NOW() WHERE id = :id")->execute([':id' => (int) $pay['id']]);
    else erPayNote($pay, $g . ' refund failed');
    return $ok;
}
