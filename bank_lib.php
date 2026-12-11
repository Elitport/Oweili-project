<?php
/* =====================================================================
 *  bank_lib.php — bank details for payouts (owner, 29 Nov 2026)
 *
 *  Who types them: the artist (My Studio → Sales and payouts) and the art
 *  institute (its dashboard → Earnings and payouts): the account holder name
 *  (it must match the name on their identity check), the bank name and the
 *  IBAN (SA + 22 digits, checked with the IBAN check number).
 *  Privacy (owner):
 *   - the IBAN is ENCRYPTED with the same key as the identity documents
 *     (identity_lib.php owIdEncrypt); only its last 4 digits are kept in clear
 *   - ONLY the owner sees the full IBAN (bank_view.php, every opening logged
 *     bank_open, never cached); everyone else, sub-admins and the account
 *     itself included, sees only the last 4 digits
 *   - every new or changed set waits for the owner's approval
 *     (Admin → Waiting for approval); the person gets an email when it is
 *     received and when it is approved or refused; until a change is
 *     approved, payouts keep going to the approved details
 *   - a replaced or refused IBAN is erased straight away; all of them are
 *     deleted with the account
 *  Tables: bank_details (bank_update.sql), identity_checks, institutes, users, activity_log
 * ===================================================================== */
require_once __DIR__ . '/platform_lib.php';

const OW_BANK_ERR = [
    'holder'   => ['Please write the account holder name', 'يرجى كتابة اسم صاحب الحساب'],
    'match'    => ['The account holder name must match the name on your identity check', 'يجب أن يطابق اسم صاحب الحساب الاسم في التحقق من هويتك'],
    'bank'     => ['Please write the bank name', 'يرجى كتابة اسم البنك'],
    'iban'     => ['The IBAN is SA followed by 22 digits, like SA03 8000 0000 6080 1016 7519', 'رقم الآيبان يبدأ بـ SA ثم 22 رقما، مثل SA03 8000 0000 6080 1016 7519'],
    'iban_sum' => ['This IBAN is not right. Please check every digit', 'رقم الآيبان هذا غير صحيح. يرجى مراجعة كل رقم'],
    'confirm'  => ['Please confirm the account is yours', 'يرجى تأكيد أن الحساب باسمك'],
    'save'     => ['The details could not be saved. Please try again', 'تعذّر حفظ البيانات. حاول مرة أخرى'],
];
const OW_BANKS = ['Al Rajhi Bank' => 'مصرف الراجحي', 'Saudi National Bank (SNB)' => 'البنك الأهلي السعودي', 'Riyad Bank' => 'بنك الرياض', 'Saudi Awwal Bank (SAB)' => 'البنك السعودي الأول',
                  'Banque Saudi Fransi' => 'البنك السعودي الفرنسي', 'Arab National Bank' => 'البنك العربي الوطني', 'Alinma Bank' => 'مصرف الإنماء', 'Bank AlBilad' => 'بنك البلاد',
                  'Bank AlJazira' => 'بنك الجزيرة', 'Saudi Investment Bank' => 'البنك السعودي للاستثمار', 'Gulf International Bank (GIB)' => 'بنك الخليج الدولي', 'STC Bank' => 'بنك STC', 'D360 Bank' => 'بنك دال ثلاثمائة وستين'];

function owBankReady(): bool { return owHasTable('bank_details'); }

/* ---------------- checking ---------------- */
function owBankIbanClean(string $s): string {
    $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    return strtoupper(preg_replace('/[\s\-\x{200E}\x{200F}]/u', '', $s));
}
/* The standard IBAN check (ISO 13616, mod 97) */
function owBankIbanSumOk(string $iban): bool {
    $r = substr($iban, 4) . substr($iban, 0, 4); $n = '';
    foreach (str_split($r) as $c) $n .= ctype_alpha($c) ? (string) (ord($c) - 55) : $c;
    $m = 0; foreach (str_split($n, 7) as $part) $m = (int) (($m . $part) % 97);
    return $m === 1;
}
/* a name in one comparable form: no tashkeel, one shape for alef / ya / ta marbuta, small letters, words only */
function owBankNameNorm(string $s): array {
    $s = mb_strtolower(trim($s));
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);
    $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي', '-' => ' ', '.' => ' ', ',' => ' ', "'" => '', '’' => '']);
    $w = preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s), -1, PREG_SPLIT_NO_EMPTY);
    return array_values(array_filter($w, fn($x) => !in_array($x, ['al', 'el', 'bin', 'ibn', 'bint', 'بن', 'بنت', 'ال'], true)));
}
/* The names the holder name may match: the identity check's name (artists); the legal and public names (institutes);
   accounts that joined before the identity checks (27 Nov 2026) use their account names */
function owBankIdentityNames(int $uid, string $role): array {
    $names = [];
    try {
        if (owHasTable('identity_checks')) { $st = getDB()->prepare('SELECT person_name FROM identity_checks WHERE user_id = :u'); $st->execute([':u' => $uid]); if (($n = (string) $st->fetchColumn()) !== '') $names[] = $n; }
        if ($role === 'institute') {
            $cols = 'name_en, name_ar' . (owHasColumn('institutes', 'legal_name') ? ', legal_name' : '');
            $st = getDB()->prepare("SELECT $cols FROM institutes WHERE user_id = :u ORDER BY id LIMIT 1"); $st->execute([':u' => $uid]);
            foreach ((array) $st->fetch() as $n) if ((string) $n !== '') $names[] = (string) $n;
        } elseif (!$names) {
            $st = getDB()->prepare('SELECT full_name_en, full_name_ar FROM users WHERE id = :u'); $st->execute([':u' => $uid]);
            foreach ((array) $st->fetch() as $n) if ((string) $n !== '') $names[] = (string) $n;
        }
    } catch (Throwable $e) { error_log('owBankIdentityNames: ' . $e->getMessage()); }
    return array_values(array_unique($names));
}
/* Same words in any order, or every word of the shorter name is in the longer one (at least 2 words, e.g. a middle name left out) */
function owBankNameMatches(string $holder, array $names): bool {
    $h = owBankNameNorm($holder); if (!$h) return false;
    foreach ($names as $n) {
        $w = owBankNameNorm($n); if (!$w) continue;
        $common = count(array_intersect(array_unique($h), array_unique($w)));
        if ($common === count(array_unique($h)) && $common === count(array_unique($w))) return true;
        if ($common >= 2 && ($common === count(array_unique($h)) || $common === count(array_unique($w)))) return true;
    }
    return false;
}

/* ---------------- reading ---------------- */
function owBankRow(int $id): ?array { if (!owBankReady()) return null; $st = getDB()->prepare('SELECT * FROM bank_details WHERE id = :id'); $st->execute([':id' => $id]); return $st->fetch() ?: null; }
function owBankApproved(int $uid): ?array { if (!owBankReady()) return null; $st = getDB()->prepare("SELECT * FROM bank_details WHERE user_id = :u AND status = 'approved' ORDER BY id DESC LIMIT 1"); $st->execute([':u' => $uid]); return $st->fetch() ?: null; }
function owBankPending(int $uid): ?array { if (!owBankReady()) return null; $st = getDB()->prepare("SELECT * FROM bank_details WHERE user_id = :u AND status = 'pending' ORDER BY id DESC LIMIT 1"); $st->execute([':u' => $uid]); return $st->fetch() ?: null; }
function owBankLastRefused(int $uid): ?array {
    if (!owBankReady()) return null;
    $st = getDB()->prepare("SELECT * FROM bank_details WHERE user_id = :u AND status IN ('refused','approved','pending') ORDER BY id DESC LIMIT 1"); $st->execute([':u' => $uid]);
    $r = $st->fetch(); return $r && $r['status'] === 'refused' ? $r : null;
}
function owBankMasked(?array $r): string { return $r ? '•••• ' . (string) $r['iban_last4'] : '—'; }
/* The full IBAN, decrypted in memory. The caller checks that the owner is asking */
function owBankFullIban(array $r): ?string {
    if (empty($r['iban_enc'])) return null;
    require_once __DIR__ . '/identity_lib.php';
    try { return owIdDecrypt((string) base64_decode((string) $r['iban_enc'])); } catch (Throwable $e) { error_log('owBankFullIban: ' . $e->getMessage()); return null; }
}
function owBankViewUrl(int $id): string { return 'bank_view.php?b=' . $id; }
function owBankWaiting(): array {
    if (!owBankReady()) return [];
    return getDB()->query("SELECT b.*, u.email, u.full_name_en, u.full_name_ar, u.role AS acc_role FROM bank_details b LEFT JOIN users u ON u.id = b.user_id WHERE b.status = 'pending' ORDER BY b.id")->fetchAll();
}

/* ---------------- sending and deciding ---------------- */
/* Returns '' when sent for approval, else an OW_BANK_ERR key. $old gets what was typed (never the IBAN back in clear in an error page except to its owner) */
function owBankSubmit(int $uid, string $role, array $in, ?array &$old = null): string {
    if (!owBankReady()) return 'save';
    $one = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F<>]/u', ' ', (string) ($in[$k] ?? '')))), 0, $max);
    $old = ['holder' => $one('bank_holder', 150), 'bank' => $one('bank_name', 100), 'iban' => owBankIbanClean((string) ($in['bank_iban'] ?? ''))];
    if (mb_strlen($old['holder']) < 2 || owRealName($old['holder']) === '') return 'holder';
    if (!owBankNameMatches($old['holder'], owBankIdentityNames($uid, $role))) return 'match';
    if (mb_strlen($old['bank']) < 2) return 'bank';
    if (!preg_match('/^SA\d{22}$/', $old['iban'])) return 'iban';
    if (!owBankIbanSumOk($old['iban'])) return 'iban_sum';
    if (empty($in['bank_confirm'])) return 'confirm';
    require_once __DIR__ . '/identity_lib.php';
    try {
        $enc = base64_encode(owIdEncrypt($old['iban']));
        $db = getDB();
        $db->prepare("UPDATE bank_details SET status = 'withdrawn', iban_enc = NULL, decided_at = NOW() WHERE user_id = :u AND status = 'pending'")->execute([':u' => $uid]);
        $db->prepare("INSERT INTO bank_details (user_id, role, holder_name, bank_name, iban_enc, iban_last4, status) VALUES (:u, :r, :h, :b, :e, :l, 'pending')")
           ->execute([':u' => $uid, ':r' => $role === 'institute' ? 'institute' : 'artist', ':h' => $old['holder'], ':b' => $old['bank'], ':e' => $enc, ':l' => substr($old['iban'], -4)]);
        $id = (int) $db->lastInsertId();
    } catch (Throwable $e) { error_log('owBankSubmit: ' . $e->getMessage()); return 'save'; }
    owLog('bank_submit', 'bank_details', $id, 'last 4 ' . substr($old['iban'], -4), ['type' => $role === 'institute' ? 'institute' : 'artist', 'id' => $uid]);
    require_once __DIR__ . '/alert_lib.php';
    owAdminAlert('bank', 'Bank details waiting for your approval', 'بيانات بنكية بانتظار موافقتك', 'admin.php#bank');
    owBankMail($uid, 'received');
    $old['iban'] = '';   // never shown again on the page
    return '';
}
/* The owner approves or refuses. A refused or replaced IBAN is erased straight away */
function owBankDecide(int $id, bool $approve, string $reason, array $actor): bool {
    $r = owBankRow($id);
    if (!$r || $r['status'] !== 'pending') return false;
    $db = getDB();
    if ($approve) {
        $db->prepare("UPDATE bank_details SET status = 'replaced', iban_enc = NULL, decided_at = NOW() WHERE user_id = :u AND status = 'approved'")->execute([':u' => (int) $r['user_id']]);
        $db->prepare("UPDATE bank_details SET status = 'approved', reason = '', decided_at = NOW() WHERE id = :id")->execute([':id' => $id]);
    } else {
        $db->prepare("UPDATE bank_details SET status = 'refused', iban_enc = NULL, reason = :r, decided_at = NOW() WHERE id = :id")->execute([':id' => $id, ':r' => mb_substr($reason, 0, 500)]);
    }
    owLog($approve ? 'bank_approve' : 'bank_refuse', 'bank_details', $id, $approve ? '' : mb_substr($reason, 0, 300), $actor);
    owBankMail((int) $r['user_id'], $approve ? 'approved' : 'refused', $reason);
    return true;
}
function owBankMail(int $uid, string $what, string $reason = ''): void {
    if (defined('OW_PREVIEW') && OW_PREVIEW) return;
    try {
        $st = getDB()->prepare('SELECT email, role FROM users WHERE id = :u'); $st->execute([':u' => $uid]); $u = $st->fetch();
        if (!$u || (string) $u['email'] === '') return;
        require_once __DIR__ . '/mail_lib.php';
        $page = OW_SITE_URL . '/' . ($u['role'] === 'institute' ? 'institute_dashboard.php?tab=money' : 'artist_studio.php?tab=earnings');
        if ($what === 'received') { $s = 'We received your bank details · وصلتنا بياناتك البنكية';
            $en = "We received your bank details for payouts. The ERTSSAM team checks them before they are used. Until then, payouts go to your earlier approved details, if you have any.";
            $ar = 'وصلتنا بياناتك البنكية لاستلام المستحقات. يراجعها فريق ارتسام قبل استخدامها. وحتى ذلك الحين تُحوَّل المستحقات إلى بياناتك المعتمدة السابقة إن وُجدت.'; }
        elseif ($what === 'approved') { $s = 'Your bank details are approved · تم اعتماد بياناتك البنكية';
            $en = 'Your bank details for payouts are approved. Your next payouts go to this account.';
            $ar = 'تم اعتماد بياناتك البنكية لاستلام المستحقات. تُحوَّل مستحقاتك القادمة إلى هذا الحساب.'; }
        else { $s = 'Your bank details were not approved · لم تُعتمد بياناتك البنكية';
            $en = 'Your bank details for payouts were not approved. Reason: ' . $reason . "\r\nPlease send them again from your dashboard.";
            $ar = 'لم تُعتمد بياناتك البنكية لاستلام المستحقات. السبب: ' . $reason . "\r\nيرجى إرسالها مجددا من لوحتك."; }
        owSendMail((string) $u['email'], $s, $en . "\r\n" . $page . "\r\n\r\n" . $ar . "\r\n" . $page);
    } catch (Throwable $e) { error_log('owBankMail: ' . $e->getMessage()); }
}
function owBankDeleteUser(int $uid): void { if (owBankReady()) getDB()->prepare('DELETE FROM bank_details WHERE user_id = :u')->execute([':u' => $uid]); }

/* ---------------- the box (My Studio, institute dashboard) ---------------- */
function owBankBoxHtml(int $uid, string $role, string $action, string $err = '', ?array $old = null, bool $sent = false): string {
    if (!owBankReady()) return '';
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $ar = function_exists('owIsAr') && owIsAr();
    $ok = owBankApproved($uid); $wait = owBankPending($uid); $ref = owBankLastRefused($uid);
    $o = '<section class="o-t bank-box" id="bank"><h2 class="c-sec" style="margin-top:0">' . owBi('Bank details for payouts', 'البيانات البنكية للمستحقات') . '</h2>';
    $o .= '<p class="o-note">' . owBi('ERTSSAM pays you by bank transfer. The IBAN is encrypted: only the ERTSSAM owner sees it in full, and every change waits for the owner’s approval',
                                    'يدفع ارتسام مستحقاتك بالتحويل البنكي. رقم الآيبان مشفّر: لا يراه كاملا إلا مالك ارتسام، وينتظر كل تغيير موافقة المالك') . '</p>';
    if ($sent) $o .= '<p class="ok-box" role="status">' . owBi('Sent. We emailed you, and the owner checks them before they are used', 'تم الإرسال. أرسلنا لك بريدا، ويراجعها المالك قبل استخدامها') . '</p>';
    $row = fn(string $label, ?array $r, string $state) => '<div class="bank-now"><b>' . $label . '</b><span>' . $h($r['holder_name']) . ' · ' . $h($r['bank_name']) . ' · <span dir="ltr">' . owBankMasked($r) . '</span></span><span class="c-pill">' . $state . '</span></div>';
    if ($ok) $o .= $row(owBi('In use', 'المعتمدة'), $ok, owBi('Approved', 'معتمدة'));
    if ($wait) $o .= $row(owBi('Waiting', 'بانتظار الموافقة'), $wait, owBi('Waiting for approval', 'بانتظار الموافقة'));
    if ($ref && !$wait) $o .= '<p class="err-box">' . owBi('Your last bank details were not approved: ', 'لم تُعتمد بياناتك البنكية الأخيرة: ') . '<span dir="auto">' . $h($ref['reason']) . '</span></p>';
    if (!$ok && !$wait) $o .= '<p class="o-sm">' . owBi('No bank details yet', 'لا توجد بيانات بنكية بعد') . '</p>';
    if ($err !== '') { [$en, $arE] = OW_BANK_ERR[$err] ?? OW_BANK_ERR['save']; $o .= '<p class="err-box" role="alert">' . owBi($en, $arE) . '</p>'; }
    $open = $err !== '' || (!$ok && !$wait);
    $banks = ''; foreach (OW_BANKS as $en => $arB) $banks .= '<option value="' . $h($ar ? $arB : $en) . '">';
    $bad = fn(array $keys) => in_array($err, $keys, true) ? ' has-error' : '';
    $o .= '<details class="bank-form"' . ($open ? ' open' : '') . '><summary class="btn btn-secondary btn-sm">' . ($ok || $wait ? owBi('Change the bank details', 'غيّر البيانات البنكية') : owBi('Add bank details', 'أضف البيانات البنكية')) . '</summary>';
    $o .= '<form method="post" action="' . $h($action) . '#bank" novalidate autocomplete="off">' . (function_exists('csrfField') ? csrfField() : '') . '<input type="hidden" name="do" value="bank">';
    $o .= '<div class="field' . $bad(['holder', 'match']) . '"><label for="bk-holder">' . owBi('Account holder name', 'اسم صاحب الحساب') . '</label><input id="bk-holder" name="bank_holder" type="text" required maxlength="150" dir="auto" value="' . $h($old['holder'] ?? '') . '">'
        . '<p class="hint">' . ($role === 'institute' ? owBi('The same as your institute’s legal name', 'مطابق للاسم النظامي لمعهدك') : owBi('The same as the name on your identity document', 'مطابق للاسم في وثيقة هويتك')) . '</p></div>';
    $o .= '<div class="field' . $bad(['bank']) . '"><label for="bk-bank">' . owBi('Bank name', 'اسم البنك') . '</label><input id="bk-bank" name="bank_name" type="text" required maxlength="100" list="bk-banks" dir="auto" value="' . $h($old['bank'] ?? '') . '"><datalist id="bk-banks">' . $banks . '</datalist></div>';
    $o .= '<div class="field' . $bad(['iban', 'iban_sum']) . '"><label for="bk-iban">' . owBi('IBAN', 'رقم الآيبان') . '</label><input id="bk-iban" name="bank_iban" type="text" required maxlength="34" dir="ltr" inputmode="text" autocapitalize="characters" spellcheck="false" placeholder="SA00 0000 0000 0000 0000 0000" value="' . $h($old['iban'] ?? '') . '">'
        . '<p class="hint">' . owBi('SA followed by 22 digits, from your bank app or statement', 'SA ثم 22 رقما، من تطبيق البنك أو كشف الحساب') . '</p></div>';
    $o .= '<label class="chk' . $bad(['confirm']) . '"><input type="checkbox" name="bank_confirm" value="1" required> ' . owBi('This account is mine and in my name', 'هذا الحساب لي وباسمي') . '</label>';
    $o .= '<button class="btn btn-primary" type="submit">' . owBi('Send for approval', 'أرسل للموافقة') . '</button></form></details></section>';
    static $css = false;
    if (!$css) { $css = true; $o .= '<style>.bank-box{margin-top:var(--space-md)}.bank-now{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;padding:10px 0;border-top:1px solid var(--calm-line,#ECECEC)}.bank-now b{min-width:110px}.bank-form summary{list-style:none;cursor:pointer;display:inline-flex;margin:8px 0}.bank-form summary::-webkit-details-marker{display:none}.bank-form form{margin-top:var(--space-sm);max-width:560px}.bank-box .chk{display:flex;gap:8px;align-items:flex-start;margin:8px 0 16px}</style>'; }
    return $o;
}
