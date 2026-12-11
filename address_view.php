<?php
/* =====================================================================
 *  address_view.php?o=ORDER | ?u=USER — one collector's delivery address
 *  (owner, 29 Nov 2026). ?o= the frozen copy kept with that order;
 *  ?u= the collector's saved address (Profile).
 *  Only the owner, and the sub-admins the owner ticks ("Delivery addresses"
 *  in Owner settings and team). Everyone else, the artist and the collector
 *  included, gets 404. Never cached or indexed. Every opening is written to
 *  the activity log (address_open).
 *  Tables: shipping_addresses, orders, users, activity_log
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/address_lib.php';
require_once __DIR__ . '/lang_lib.php';
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$nf = function () { http_response_code(404); require __DIR__ . '/404.php'; exit; };
$oid = (int) ($_GET['o'] ?? 0); $uid = (int) ($_GET['u'] ?? 0);
if (($oid <= 0 && $uid <= 0) || !owAddrReady() || !owAddrAllowed()) $nf();
$order = null;
if ($oid > 0) {
    $st = getDB()->prepare('SELECT id, order_no, title, buyer_user_id, buyer_name, buyer_email, status FROM orders WHERE id = :id'); $st->execute([':id' => $oid]);
    $order = $st->fetch() ?: null;
    $a = $order ? owAddrForOrder($oid) : null;
} else $a = owAddrSaved($uid);
if (!$a) $nf();
$who = getDB()->prepare('SELECT full_name_en, full_name_ar, email FROM users WHERE id = :id'); $who->execute([':id' => (int) $a['user_id']]); $who = $who->fetch() ?: [];
owLog('address_open', $order ? 'order' : 'user', $order ? $oid : (int) $a['user_id'], $order ? 'order ' . $order['order_no'] : 'saved address', owAddrActor());
$ar = owIsAr(); $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html <?php owHtmlAttrs(); ?>><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<title><?= $ar ? 'عنوان التوصيل · ارتسام' : 'Delivery address · ERTSSAM' ?></title>
<style>
body{font-family:Tahoma,Arial,sans-serif;color:#23314A;background:#fff;margin:0;padding:24px 16px;line-height:1.7}
.w{max-width:560px;margin:0 auto}h1{font-size:22px;margin:0 0 4px}p{margin:4px 0;font-size:15px}.m{color:#4A5568;font-size:13px}
dl{display:grid;grid-template-columns:max-content 1fr;gap:6px 16px;margin:16px 0;padding:16px;border:1px solid #ECECEC;border-radius:12px;font-size:15px}
dt{font-weight:700}dd{margin:0;overflow-wrap:anywhere}.n{direction:ltr;unicode-bidi:isolate}
@media(prefers-color-scheme:dark){body{background:#1A2538;color:#F0F4F8}.m{color:#CBD5E0}dl{border-color:#33415c}}
@media(max-width:480px){dl{grid-template-columns:1fr;gap:2px}dd{margin-bottom:8px}}
</style></head><body><div class="w">
<h1><?= $ar ? 'عنوان التوصيل' : 'Delivery address' ?></h1>
<p><?= $h(($ar ? ($who['full_name_ar'] ?: $who['full_name_en']) : ($who['full_name_en'] ?: $who['full_name_ar'])) ?? '') ?> · <span class="n"><?= $h($who['email'] ?? '') ?></span></p>
<p class="m"><?= $order ? ($ar ? 'نسخة الطلب ' : 'Kept with order ') . '<span class="n">' . $h($order['order_no']) . '</span> · ' . $h($order['title']) : ($ar ? 'العنوان المحفوظ في الملف الشخصي' : 'The address saved in the collector’s profile') ?></p>
<dl><?php foreach (owAddrLines($a) as [$en, $arL, $val]): $isNum = in_array($en, ['Mobile', 'Building number', 'Additional number', 'Postal code', 'Short address'], true); ?>
<dt><?= $h($ar ? $arL : $en) ?></dt><dd<?= $isNum ? ' class="n"' : ' dir="auto"' ?>><?= $h($val) ?></dd><?php endforeach; ?></dl>
<p class="m"><?= $ar ? 'للفريق فقط، ولا يراه الفنان أبدا. تم تسجيل هذا الاطلاع' : 'ERTSSAM team only, never the artist. This opening is recorded' ?></p>
</div></body></html>
