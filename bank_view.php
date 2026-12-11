<?php
/* =====================================================================
 *  bank_view.php?b=ID — one full IBAN, for the OWNER ONLY (owner, 29 Nov 2026).
 *  Sub-admins, the artist or institute itself and everyone else get 404.
 *  Never cached or indexed. Every opening is written to the activity log
 *  (bank_open). The IBAN is decrypted only here, in memory.
 *  Tables: bank_details, users, activity_log
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/bank_lib.php';
require_once __DIR__ . '/admin_shell.php';
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$nf = function () { http_response_code(404); require __DIR__ . '/404.php'; exit; };
$id = (int) ($_GET['b'] ?? 0);
if ($id <= 0 || !owBankReady() || !owIsAdmin()) $nf();
$r = owBankRow($id); if (!$r) $nf();
$iban = owBankFullIban($r); if ($iban === null) $nf();
owLog('bank_open', 'bank_details', $id, '', owAdminActor());
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>IBAN · ERTSSAM</title>'
   . '<style>body{font-family:Tahoma,Arial,sans-serif;color:#23314A;background:#fff;display:grid;place-items:center;min-height:90vh;margin:0;padding:16px}p{font-size:15px;margin:6px 0;text-align:center}b{font-size:22px;letter-spacing:1px;overflow-wrap:anywhere}@media(prefers-color-scheme:dark){body{background:#1A2538;color:#F0F4F8}}</style></head><body><div>'
   . '<p>' . $h($r['holder_name']) . ' · ' . $h($r['bank_name']) . '</p>'
   . '<p><b dir="ltr">' . $h(trim(chunk_split($iban, 4, ' '))) . '</b></p>'
   . '<p style="font-size:13px">Owner only. This opening is recorded · للمالك فقط. تم تسجيل هذا الاطلاع</p></div></body></html>';
