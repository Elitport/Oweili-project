<?php
/* =====================================================================
 *  address_lib.php — the collector's delivery address (owner, 29 Nov 2026)
 *
 *  Where the collector types it: Collector dashboard → Profile, and the
 *  address step of checkout (checkout_address.php, shown only once online
 *  payments are switched on). Full name, mobile, city (Saudi cities list),
 *  district, street, building number, additional number, postal code,
 *  optional Saudi National Address short code, optional notes.
 *  Each order keeps its OWN frozen copy (shipping_addresses.order_id), so a
 *  later change in Profile never changes where an open order goes.
 *  ENCRYPTED (owner, 29 Nov 2026): the whole address is kept in addr_enc,
 *  encrypted like the identity documents (identity_lib.php owIdEncrypt, the
 *  same key); the other address columns stay empty.
 *
 *  Who sees it: ONLY the ERTSSAM team: the owner, and the sub-admins the owner
 *  ticks ("Delivery addresses" in Owner settings and team). NEVER the artist.
 *  Staff open it through address_view.php; every opening is logged
 *  (address_open); never cached.
 *
 *  How long: kept while the collector has an open order; deleted
 *  automatically (once a day, address_purged) when there is no open order
 *  and the last delivery is older than the years in Owner settings →
 *  "Delivery addresses: how long they are kept" (site_settings
 *  addr_keep_years, default 2). An address that never went with a delivered
 *  order is deleted the same number of years after it was last changed.
 *  Tables: shipping_addresses, orders (address_id), site_settings, activity_log
 * ===================================================================== */
require_once __DIR__ . '/platform_lib.php';

const OW_ADDR_KEEP_DEFAULT = 2;
const OW_ADDR_OPEN = ['created', 'paid', 'shipped', 'delivered', 'complaint'];   // an order in one of these still needs the address
const OW_ADDR_ERR = [
    'name'     => ['Please write the full name of the person who receives the artwork', 'يرجى كتابة الاسم الكامل لمن يستلم العمل'],
    'mobile'   => ['Please write a Saudi mobile number, like 05X XXX XXXX', 'يرجى كتابة رقم جوال سعودي، مثل 05X XXX XXXX'],
    'city'     => ['Please choose the city', 'يرجى اختيار المدينة'],
    'district' => ['Please write the district', 'يرجى كتابة الحي'],
    'street'   => ['Please write the street', 'يرجى كتابة الشارع'],
    'building' => ['The building number has 4 digits', 'رقم المبنى من 4 أرقام'],
    'extra'    => ['The additional number has 4 digits', 'الرقم الإضافي من 4 أرقام'],
    'postal'   => ['The postal code has 5 digits', 'الرمز البريدي من 5 أرقام'],
    'short'    => ['The short address is 4 letters and 4 numbers, like RRRD2929', 'العنوان المختصر 4 أحرف و4 أرقام، مثل RRRD2929'],
];

function owAddrReady(): bool { return owHasTable('shipping_addresses') && owHasColumn('shipping_addresses', 'building_no') && owHasColumn('shipping_addresses', 'order_id') && owHasColumn('shipping_addresses', 'addr_enc'); }
const OW_ADDR_FIELDS = ['full_name', 'phone', 'city', 'district', 'street', 'building_no', 'additional_no', 'postal_code', 'short_code', 'notes'];
/* The row with its address decrypted in memory (null when it cannot be read) */
function owAddrDecode($r): ?array {
    if (!$r) return null;
    require_once __DIR__ . '/identity_lib.php';
    try { $j = $r['addr_enc'] ? owIdDecrypt((string) base64_decode((string) $r['addr_enc'])) : null; } catch (Throwable $e) { error_log('owAddrDecode: ' . $e->getMessage()); $j = null; }
    $a = $j !== null ? json_decode($j, true) : null;
    if (!is_array($a)) return null;
    foreach (OW_ADDR_FIELDS as $f) $r[$f] = (string) ($a[$f] ?? '');
    return $r;
}
function owAddrCities(): array { require_once __DIR__ . '/inst_lib.php'; return OW_SA_CITIES; }

/* ---------------- settings and who may see ---------------- */
function owAddrKeepYears(): int {
    require_once __DIR__ . '/gallery_lib.php';
    $y = (int) owSetting('addr_keep_years', (string) OW_ADDR_KEEP_DEFAULT);
    return $y >= 1 && $y <= 10 ? $y : OW_ADDR_KEEP_DEFAULT;
}
function owAddrSubadmins(): array {
    require_once __DIR__ . '/gallery_lib.php';
    $j = json_decode((string) owSetting('subadmin_addresses', '[]'), true);
    return is_array($j) ? array_values(array_map('intval', $j)) : [];
}
/* The owner, and the sub-admins the owner ticked. Never an artist, a collector or an institute */
function owAddrAllowed(): bool {
    require_once __DIR__ . '/admin_shell.php';
    if (owIsAdmin()) return true;
    if (function_exists('isLoggedIn') && isLoggedIn() && ($u = currentUser()) && ($u['role'] ?? '') === 'sub_admin' && empty($u['is_banned']))
        return in_array((int) $u['id'], owAddrSubadmins(), true);
    return false;
}
function owAddrActor(): array {
    if (!empty($_SESSION['user_id']) && function_exists('currentUser') && ($u = currentUser()) && ($u['role'] ?? '') === 'sub_admin') return ['type' => 'sub_admin', 'id' => (int) $u['id']];
    require_once __DIR__ . '/admin_shell.php';
    return owAdminActor();
}

/* ---------------- checking what the collector typed ---------------- */
function owAddrDigits(string $s): string { return strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']); }
/* +9665XXXXXXXX, or '' when it is not a Saudi mobile number */
function owAddrMobile(string $s): string {
    $d = preg_replace('/\D/', '', owAddrDigits($s));
    if (strpos($d, '00966') === 0) $d = substr($d, 5); elseif (strpos($d, '966') === 0) $d = substr($d, 3);
    if (strlen($d) === 10 && $d[0] === '0') $d = substr($d, 1);
    return preg_match('/^5\d{8}$/', $d) ? '+966' . $d : '';
}
/* [$data, $errKey]: $errKey '' when everything is right */
function owAddrClean(array $in): array {
    $one = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F<>]/u', ' ', (string) ($in[$k] ?? '')))), 0, $max);
    $num = fn(string $k) => preg_replace('/\D/', '', owAddrDigits((string) ($in[$k] ?? '')));
    $a = ['full_name' => $one('addr_name', 150), 'phone_raw' => $one('addr_mobile', 30), 'city' => $one('addr_city', 100), 'district' => $one('addr_district', 100),
          'street' => $one('addr_street', 150), 'building_no' => $num('addr_building'), 'additional_no' => $num('addr_extra'), 'postal_code' => $num('addr_postal'),
          'short_code' => strtoupper(preg_replace('/[\s\-]/', '', owAddrDigits((string) ($in['addr_short'] ?? '')))), 'notes' => $one('addr_notes', 300)];
    $a['phone'] = owAddrMobile($a['phone_raw']);
    $err = '';
    if (mb_strlen($a['full_name']) < 2 || owRealName($a['full_name']) === '') $err = 'name';
    elseif ($a['phone'] === '')                                  $err = 'mobile';
    elseif (!isset(owAddrCities()[$a['city']]))                  $err = 'city';
    elseif (mb_strlen($a['district']) < 2)                       $err = 'district';
    elseif (mb_strlen($a['street']) < 2)                         $err = 'street';
    elseif (!preg_match('/^\d{4}$/', $a['building_no']))         $err = 'building';
    elseif (!preg_match('/^\d{4}$/', $a['additional_no']))       $err = 'extra';
    elseif (!preg_match('/^\d{5}$/', $a['postal_code']))         $err = 'postal';
    elseif ($a['short_code'] !== '' && !preg_match('/^[A-Z]{4}\d{4}$/', $a['short_code'])) $err = 'short';
    return [$a, $err];
}

/* ---------------- reading and saving ---------------- */
function owAddrSaved(int $uid): ?array {
    if (!owAddrReady()) return null;
    $st = getDB()->prepare('SELECT * FROM shipping_addresses WHERE user_id = :u AND order_id IS NULL ORDER BY id DESC LIMIT 1');
    $st->execute([':u' => $uid]);
    return owAddrDecode($st->fetch());
}
/* The collector's own saved address (Profile, checkout). $data comes from owAddrClean */
function owAddrSave(int $uid, array $a): bool {
    if (!owAddrReady()) return false;
    require_once __DIR__ . '/identity_lib.php';
    $plain = []; foreach (OW_ADDR_FIELDS as $f) $plain[$f] = (string) ($a[$f] ?? '');
    try { $enc = base64_encode(owIdEncrypt(json_encode($plain, JSON_UNESCAPED_UNICODE))); } catch (Throwable $e) { error_log('owAddrSave: ' . $e->getMessage()); return false; }
    /* only the encrypted copy is kept; the clear columns stay empty */
    $cols = ['full_name' => '', 'phone' => '', 'country' => 'Saudi Arabia', 'city' => '', 'district' => '', 'street' => '',
             'building_no' => '', 'additional_no' => '', 'postal_code' => '', 'short_code' => '', 'notes' => '', 'addr_enc' => $enc];
    $st = getDB()->prepare('SELECT id FROM shipping_addresses WHERE user_id = :u AND order_id IS NULL ORDER BY id DESC LIMIT 1'); $st->execute([':u' => $uid]);
    $old = ($oid = $st->fetchColumn()) ? ['id' => $oid] : null;
    if ($old) {
        $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($cols)));
        getDB()->prepare("UPDATE shipping_addresses SET $set, updated_at = NOW() WHERE id = :id")->execute(array_merge(array_combine(array_map(fn($k) => ":$k", array_keys($cols)), array_values($cols)), [':id' => (int) $old['id']]));
    } else {
        getDB()->prepare('INSERT INTO shipping_addresses (user_id, ' . implode(', ', array_keys($cols)) . ', is_default) VALUES (:u, :' . implode(', :', array_keys($cols)) . ', 1)')
               ->execute(array_merge([':u' => $uid], array_combine(array_map(fn($k) => ":$k", array_keys($cols)), array_values($cols))));
    }
    owLog('address_save', 'user', $uid, '', ['type' => 'buyer', 'id' => $uid]);
    return true;
}
/* An order keeps its own frozen copy of the collector's saved address (called by owOrderCreate) */
function owAddrAttachToOrder(int $orderId, int $uid): ?int {
    $a = owAddrSaved($uid);
    if (!$a || !owHasColumn('orders', 'address_id')) return null;
    $db = getDB();
    $db->prepare('INSERT INTO shipping_addresses (user_id, order_id, full_name, phone, country, city, district, street, building_no, additional_no, postal_code, short_code, notes, addr_enc, status)
                  SELECT user_id, :o, full_name, phone, country, city, district, street, building_no, additional_no, postal_code, short_code, notes, addr_enc, \'archived\' FROM shipping_addresses WHERE id = :id')
       ->execute([':o' => $orderId, ':id' => (int) $a['id']]);
    $new = (int) $db->lastInsertId();
    $db->prepare('UPDATE orders SET address_id = :a WHERE id = :o')->execute([':a' => $new, ':o' => $orderId]);
    return $new;
}
function owAddrForOrder(int $orderId): ?array {
    if (!owAddrReady()) return null;
    $st = getDB()->prepare('SELECT * FROM shipping_addresses WHERE order_id = :o ORDER BY id DESC LIMIT 1'); $st->execute([':o' => $orderId]);
    return owAddrDecode($st->fetch());
}

/* ---------------- automatic deleting (once a day, theme_head.php) ---------------- */
function owAddrPurgeDue(): int {
    if (!owAddrReady()) return 0;
    $db = getDB(); $n = 0; $y = owAddrKeepYears();
    try {
        $hasOrders = owHasTable('orders');
        $users = $db->query('SELECT user_id, MAX(updated_at) AS changed FROM shipping_addresses GROUP BY user_id LIMIT 500')->fetchAll();
        foreach ($users as $r) {
            $uid = (int) $r['user_id']; $last = null;
            if ($hasOrders) {
                $o = $db->prepare("SELECT SUM(status IN ('" . implode("','", OW_ADDR_OPEN) . "')) AS open_n, MAX(delivered_at) AS last_del FROM orders WHERE buyer_user_id = :u");
                $o->execute([':u' => $uid]); $o = $o->fetch();
                if ((int) ($o['open_n'] ?? 0) > 0) continue;   // kept while an order is open
                $last = $o['last_del'] ?? null;
            }
            $since = $last ?: (string) $r['changed'];   // never delivered: counted from the last change
            if (strtotime($since . ' +' . $y . ' years') > time()) continue;
            if ($hasOrders && owHasColumn('orders', 'address_id')) $db->prepare('UPDATE orders SET address_id = NULL WHERE buyer_user_id = :u')->execute([':u' => $uid]);
            $d = $db->prepare('DELETE FROM shipping_addresses WHERE user_id = :u'); $d->execute([':u' => $uid]);
            owLog('address_purged', 'user', $uid, $d->rowCount() . ' address(es), ' . $y . ' years after ' . ($last ? 'the last delivery' : 'the last change'), ['type' => 'system', 'id' => null]);
            $n++;
        }
    } catch (Throwable $e) { error_log('owAddrPurgeDue: ' . $e->getMessage()); }
    return $n;
}

/* ---------------- the form (Profile and checkout) ---------------- */
function owAddrFormHtml(?array $a, string $err = ''): string {
    $v = fn(string $k) => htmlspecialchars((string) ($a[$k] ?? ''), ENT_QUOTES, 'UTF-8');
    $bad = fn(string $k) => $err === $k ? ' has-error' : '';
    $ex = $a && isset($a['phone']) ? preg_replace('/^\+966/', '0', (string) $a['phone']) : '';
    $mob = htmlspecialchars((string) ($a['phone_raw'] ?? $ex), ENT_QUOTES, 'UTF-8');
    $city = (string) ($a['city'] ?? '');
    $opts = '<option value="">' . owBi('Choose the city', 'اختر المدينة') . '</option>';
    foreach (owAddrCities() as $en => $ar) $opts .= '<option value="' . htmlspecialchars($en, ENT_QUOTES, 'UTF-8') . '"' . ($city === $en ? ' selected' : '') . '>' . htmlspecialchars(function_exists('owIsAr') && owIsAr() ? $ar : $en, ENT_QUOTES, 'UTF-8') . '</option>';
    $f = fn(string $id, string $name, string $en, string $ar, string $attrs, string $key, string $val, string $hint = '') =>
        '<div class="field' . $bad($key) . '"><label for="' . $id . '">' . owBi($en, $ar) . '</label><input id="' . $id . '" name="' . $name . '" ' . $attrs . ' value="' . $val . '">' . $hint . '</div>';
    $o = '<div class="addr-form">';
    $o .= $f('ad-name', 'addr_name', 'Full name of the person who receives it', 'الاسم الكامل لمن يستلم العمل', 'type="text" required maxlength="150" autocomplete="name"', 'name', $v('full_name'));
    $o .= $f('ad-mob', 'addr_mobile', 'Mobile', 'الجوال', 'type="tel" required maxlength="20" autocomplete="tel" inputmode="tel" dir="ltr" placeholder="05X XXX XXXX"', 'mobile', $mob);
    $o .= '<div class="form-grid"><div class="field' . $bad('city') . '"><label for="ad-city">' . owBi('City', 'المدينة') . '</label><select id="ad-city" name="addr_city" required>' . $opts . '</select></div>';
    $o .= $f('ad-dist', 'addr_district', 'District', 'الحي', 'type="text" required maxlength="100"', 'district', $v('district')) . '</div>';
    $o .= $f('ad-street', 'addr_street', 'Street', 'الشارع', 'type="text" required maxlength="150" autocomplete="address-line1"', 'street', $v('street'));
    $o .= '<div class="form-grid addr-nums">';
    $o .= $f('ad-bld', 'addr_building', 'Building number', 'رقم المبنى', 'type="text" required maxlength="4" inputmode="numeric" dir="ltr" placeholder="1234"', 'building', $v('building_no'));
    $o .= $f('ad-extra', 'addr_extra', 'Additional number', 'الرقم الإضافي', 'type="text" required maxlength="4" inputmode="numeric" dir="ltr" placeholder="5678"', 'extra', $v('additional_no'));
    $o .= $f('ad-post', 'addr_postal', 'Postal code', 'الرمز البريدي', 'type="text" required maxlength="5" inputmode="numeric" autocomplete="postal-code" dir="ltr" placeholder="12345"', 'postal', $v('postal_code'));
    $o .= '</div>';
    $o .= $f('ad-short', 'addr_short', 'Short address (optional)', 'العنوان المختصر (اختياري)', 'type="text" maxlength="9" dir="ltr" placeholder="RRRD2929" autocapitalize="characters"', 'short', $v('short_code'),
             '<p class="hint">' . owBi('From your Saudi National Address, 4 letters and 4 numbers', 'من عنوانك الوطني السعودي، 4 أحرف و4 أرقام') . '</p>');
    $o .= '<div class="field"><label for="ad-notes">' . owBi('Notes for delivery (optional)', 'ملاحظات للتوصيل (اختياري)') . '</label><textarea id="ad-notes" name="addr_notes" maxlength="300" rows="2" dir="auto">' . $v('notes') . '</textarea></div>';
    $o .= '<p class="hint">' . owBi('Only the ERTSSAM team sees your address, never the artist. We keep it while an order is open, and delete it ' . owAddrKeepYears() . ' years after your last delivery',
                                 'لا يرى عنوانك إلا فريق ارتسام، ولا يراه الفنان أبدا. نحتفظ به ما دام لديك طلب مفتوح، ونحذفه بعد ' . owAddrYearsAr(owAddrKeepYears()) . ' من آخر توصيل') . '</p>';
    return $o . '</div>';
}
function owAddrYearsAr(int $y): string { return $y === 1 ? 'سنة' : ($y === 2 ? 'سنتين' : ($y <= 10 ? $y . ' سنوات' : $y . ' سنة')); }
function owAddrErrText(string $err): array { return OW_ADDR_ERR[$err] ?? ['Please check the address', 'يرجى مراجعة العنوان']; }

/* ---------------- what the staff see (address_view.php) ---------------- */
function owAddrViewUrl(string $what, int $id): string { return 'address_view.php?' . ($what === 'o' ? 'o' : 'u') . '=' . $id; }
function owAddrLines(array $a): array {
    $cities = owAddrCities();
    $c = (string) $a['city']; $cAr = $cities[$c] ?? $c;
    return [
        ['Receiver', 'المستلم', (string) $a['full_name']],
        ['Mobile', 'الجوال', (string) $a['phone']],
        ['City', 'المدينة', $c . ' · ' . $cAr],
        ['District', 'الحي', (string) $a['district']],
        ['Street', 'الشارع', (string) $a['street']],
        ['Building number', 'رقم المبنى', (string) $a['building_no']],
        ['Additional number', 'الرقم الإضافي', (string) $a['additional_no']],
        ['Postal code', 'الرمز البريدي', (string) $a['postal_code']],
        ['Short address', 'العنوان المختصر', (string) $a['short_code'] !== '' ? (string) $a['short_code'] : '—'],
        ['Notes', 'ملاحظات', (string) $a['notes'] !== '' ? (string) $a['notes'] : '—'],
    ];
}
