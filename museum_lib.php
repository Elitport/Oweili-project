<?php
/* =====================================================================
 *  museum_lib.php — museums join ERTSSAM themselves (owner, 11 Dec 2026)
 *  Shared by register_museum.php, museum_doc.php, museum_dashboard.php,
 *  admin.php, admin_bookings.php, subadmin_dashboard.php, owner.php and
 *  approval_lib.php.
 *    - the sign-up: names, legal name, city, contact person, the registration
 *      (Commercial Register OR an official letter / licence, with its number
 *      and a private upload), the National Address certificate and 2 to 5
 *      photos (encrypted, identity_lib.php, role 'museum'), the link for the
 *      owner's review only, the Art Map place (or "not listed yet")
 *    - the private documents open only for the owner and the sub-admins the
 *      owner ticks ("Museum documents" in Owner settings and team); every
 *      opening is logged (museum_doc.php)
 *    - the owner approves or refuses with a reason; approved = the account
 *      is linked to its Art Map place (a new DRAFT place when not listed yet)
 *    - the museum's own place details (description, photo, opening hours,
 *      entry): every change waits for the owner's approval
 *  Museum tickets stay a separate switch (booking_lib.php), never touched here.
 *  Tables: museum_signups, art_places, users, identity_checks, pending_changes,
 *          site_settings, activity_log
 * ===================================================================== */
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/artwork_lib.php';
require_once __DIR__ . '/gallery_lib.php';    // owSetting
require_once __DIR__ . '/inst_lib.php';       // OW_SA_CITIES, owInstDocStore / owInstDocPath / owInstDocDelete (the same private folder)
require_once __DIR__ . '/artmap_lib.php';     // owMapRegionKey, OW_ENTRY_KINDS, owPlaceReadUpload, owPlaceSaveGd, owPlaceWriteImage

const OW_MUSEUM_REG_TYPES = ['cr' => ['Commercial Register', 'السجل التجاري'], 'letter' => ['Official letter or licence', 'خطاب رسمي أو ترخيص']];
const OW_MUSEUM_PHOTO_DIR = '.private/museum-photos/';   // a museum's new photo waits here until the owner approves it

function owMuseumSignupReady(): bool { return owHasTable('museum_signups') && owHasColumn('art_places', 'user_id'); }
function owMuseumHoursReady(): bool { return owHasColumn('art_places', 'hours_en') && owHasColumn('art_places', 'hours_ar'); }

/* Published Art Map museums that have no account yet (the place a museum may choose at sign-up) */
function owMuseumPlaceChoices(): array {
    if (!owMuseumSignupReady()) return [];
    try {
        return getDB()->query("SELECT id, name_en, name_ar, city_en, city_ar FROM art_places
                               WHERE kind = 'museum' AND status = 'published' AND (user_id IS NULL OR user_id = 0)
                               ORDER BY name_en LIMIT 500")->fetchAll();
    } catch (Throwable $e) { return []; }
}

/* ---------------- who may open the private documents ---------------- */
function owMuseumDocsSubadmins(): array {
    $j = json_decode((string) owSetting('subadmin_museum_docs', '[]'), true);
    return is_array($j) ? array_values(array_map('intval', $j)) : [];
}
function owMuseumDocsAllowed(): bool {
    require_once __DIR__ . '/admin_shell.php';
    if (owIsAdmin()) return true;
    if (function_exists('isLoggedIn') && isLoggedIn() && ($u = currentUser()) && ($u['role'] ?? '') === 'sub_admin' && empty($u['is_banned']))
        return in_array((int) $u['id'], owMuseumDocsSubadmins(), true);
    return false;
}

/* ---------------- the sign-ups ---------------- */
function owMuseumSignupOf(int $userId): ?array {
    if (!owMuseumSignupReady()) return null;
    $st = getDB()->prepare('SELECT * FROM museum_signups WHERE user_id = :u'); $st->execute([':u' => $userId]);
    return $st->fetch() ?: null;
}
/* Museums that joined and wait for the owner */
function owMuseumWaiting(): array {
    if (!owMuseumSignupReady()) return [];
    try {
        return getDB()->query("SELECT m.*, u.email, u.is_verified, u.created_at AS joined, p.name_en AS place_en, p.name_ar AS place_ar
                               FROM museum_signups m JOIN users u ON u.id = m.user_id LEFT JOIN art_places p ON p.id = m.place_id
                               WHERE m.status = 'pending' AND u.role = 'museum' AND u.is_approved = 0 ORDER BY m.id")->fetchAll();
    } catch (Throwable $e) { return []; }
}
function owMuseumDocUrl(int $signupId): string { return 'museum_doc.php?m=' . $signupId . '&d=reg'; }

/* The block the owner (and allowed sub-admins) see under each waiting museum */
function owMuseumDocsHtml(array $m): string {
    static $css = false;
    $o = $css ? '' : '<style>.mus-docs{display:grid;grid-template-columns:max-content 1fr;gap:4px 12px;margin:8px 0 0;font-size:14px;line-height:1.6}.mus-docs dt{font-weight:700;color:var(--color-dark)}.mus-docs dd{margin:0;overflow-wrap:anywhere}.mus-docs a{font-weight:700}@media(max-width:700px){.mus-docs{grid-template-columns:1fr}.mus-docs dd{margin-bottom:6px}}</style>';
    $css = true;
    $allowed = owMuseumDocsAllowed();
    $rt = OW_MUSEUM_REG_TYPES[$m['reg_type'] ?? ''] ?? null;
    $o .= '<dl class="mus-docs">';
    $o .= '<dt>' . owBi('Registration', 'التسجيل') . '</dt><dd>' . ($rt ? owBi($rt[0], $rt[1]) . ' · <bdi dir="ltr">' . e((string) $m['reg_number']) . '</bdi>' : owBi('Not given', 'لم يُذكر'))
        . ((string) ($m['reg_file'] ?? '') !== '' ? ' · ' . ($allowed ? '<a href="' . e(owMuseumDocUrl((int) $m['id'])) . '" target="_blank" rel="noopener" data-no-prefetch>' . owBi('Open the document', 'افتح المستند') . '</a>' : owBi('Uploaded', 'مرفوع')) : '') . '</dd>';
    $o .= '<dt>' . owBi('Art Map place', 'المكان على وجهات') . '</dt><dd>' . (!empty($m['place_id']) && ($m['place_en'] ?? '') !== ''
        ? owBi((string) $m['place_en'], (string) (($m['place_ar'] ?? '') ?: $m['place_en'])) . ' · <a href="admin_art_map.php?k=museum&amp;s=' . e(rawurlencode((string) $m['place_en'])) . '" target="_blank" rel="noopener">' . owBi('See it in Admin → Art Map', 'اعرضه في الإدارة ← وجهات') . '</a>'
        : owBi('Not listed yet: a new draft place is made when you approve', 'غير مدرج بعد: يُنشأ مكان جديد كمسودة عند موافقتك')) . '</dd>';
    if ($allowed && (string) ($m['review_link'] ?? '') !== '') $o .= '<dt>' . owBi('Website or social link (only for you)', 'الموقع أو رابط التواصل (لك فقط)') . '</dt><dd><a href="' . e((string) $m['review_link']) . '" target="_blank" rel="noopener noreferrer nofollow" dir="ltr">' . e((string) $m['review_link']) . '</a></dd>';
    if (!empty($m['docs_confirmed_at'])) { [$en, $ar] = owDateBi((string) $m['docs_confirmed_at'], true); $o .= '<dt>' . owBi('Confirmed the documents are valid and theirs', 'أكد أن المستندات سارية وتخصه') . '</dt><dd>' . owBi($en, $ar) . '</dd>'; }
    if (!$allowed) $o .= '<dt></dt><dd class="mini">' . owBi('Only the owner, and the sub-admins the owner allows, can open museum documents', 'لا يفتح مستندات المتاحف إلا المالك ومن يسمح له من المشرفين') . '</dd>';
    return $o . '</dl>';
}

/* ---------------- the owner's decision ---------------- */
/* $placeChoice: '' = the museum's own choice, 'new' = a new draft place, or an art_places id. Returns errorBi or null */
function owMuseumDecide(int $signupId, bool $approve, string $reason, array $actor, string $placeChoice = ''): ?array {
    if (!owMuseumSignupReady()) return ['Not ready', 'غير جاهز'];
    $db = getDB();
    $st = $db->prepare("SELECT m.*, u.email, u.role FROM museum_signups m JOIN users u ON u.id = m.user_id WHERE m.id = :id"); $st->execute([':id' => $signupId]);
    $m = $st->fetch();
    if (!$m || $m['role'] !== 'museum') return ['Not found', 'غير موجود'];
    if ($m['status'] !== 'pending') return ['This museum was already decided', 'تم البت في هذا المتحف من قبل'];
    $reason = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $reason)), 0, 500);
    $uid = (int) $m['user_id'];
    require_once __DIR__ . '/request_lib.php';
    require_once __DIR__ . '/identity_lib.php';
    if (!$approve) {
        if (mb_strlen($reason) < 3) return ['Please write the reason', 'يرجى كتابة السبب'];
        $db->prepare("UPDATE museum_signups SET status = 'refused', reject_reason = :r, decided_at = NOW() WHERE id = :id")->execute([':r' => $reason, ':id' => $signupId]);
        $db->prepare('UPDATE users SET is_approved = 0 WHERE id = :u')->execute([':u' => $uid]);
        owIdDecide($uid, 'refused', $reason);
        owLog('museum_reject', 'museum_signup', $signupId, $reason, $actor);
        owReqTellBuyer((string) $m['email'], 'About your museum · بخصوص متحفك', 'We could not approve your museum yet. Reason: ' . $reason, 'لم نتمكن من اعتماد متحفك بعد. السبب: ' . $reason);
        return null;
    }
    /* which Art Map place: the chosen one (only when it is a museum with no account yet), or a new draft */
    $choice = $placeChoice === '' ? (string) ($m['place_id'] ?? '') : $placeChoice;
    $placeId = 0;
    if ($choice !== '' && $choice !== 'new') {
        $p = $db->prepare("SELECT id, user_id FROM art_places WHERE id = :id AND kind = 'museum'"); $p->execute([':id' => (int) $choice]); $pr = $p->fetch();
        if (!$pr) return ['That Art Map place was not found. Choose another or "a new draft place"', 'لم يُعثر على هذا المكان في وجهات. اختر غيره أو «مكان جديد كمسودة»'];
        if (!empty($pr['user_id']) && (int) $pr['user_id'] !== $uid) return ['That Art Map place already has a museum account. Choose another or "a new draft place"', 'لهذا المكان حساب متحف بالفعل. اختر غيره أو «مكان جديد كمسودة»'];
        $placeId = (int) $pr['id'];
    }
    $db->beginTransaction();
    try {
        if ($placeId) {
            $db->prepare('UPDATE art_places SET user_id = :u WHERE id = :id')->execute([':u' => $uid, ':id' => $placeId]);
        } else {
            /* not listed yet: a new DRAFT place (visitors never see it until the owner publishes it in Admin → Art Map) */
            $db->prepare("INSERT INTO art_places (kind, status, name_en, name_ar, city_en, city_ar, region, desc_en, desc_ar, phone, confidence, src_ref, user_id)
                          VALUES ('museum', 'draft', :ne, :na, :ce, :ca, :rg, '', '', :ph, 'medium', :src, :u)")
               ->execute([':ne' => $m['name_en'], ':na' => $m['name_ar'], ':ce' => $m['city_en'], ':ca' => $m['city_ar'], ':rg' => owMapRegionKey((string) $m['city_en']),
                          ':ph' => mb_substr((string) $m['phone'], 0, 40), ':src' => 'mus-signup-' . $signupId, ':u' => $uid]);
            $placeId = (int) $db->lastInsertId();
        }
        $db->prepare("UPDATE museum_signups SET status = 'approved', reject_reason = '', place_id = :p, decided_at = NOW() WHERE id = :id")->execute([':p' => $placeId, ':id' => $signupId]);
        $db->prepare('UPDATE users SET is_approved = 1 WHERE id = :u')->execute([':u' => $uid]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('owMuseumDecide: ' . $e->getMessage());
        return ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.'];
    }
    owIdDecide($uid, 'approved');
    owLog('museum_approve', 'museum_signup', $signupId, 'place ' . $placeId, $actor);
    owReqTellBuyer((string) $m['email'], 'Your museum is approved · تم اعتماد متحفك',
        'Welcome to ERTSSAM! Your museum is approved and linked to its place on the Art Map. Keep its details up to date from your dashboard. Every change is checked by our team before visitors see it.',
        'أهلا بك في ارتسام! تم اعتماد متحفك وربطه بمكانه على وجهات. حدّث بياناته من لوحتك. يراجع فريقنا كل تعديل قبل أن يراه الزوار.', 'museum_dashboard.php');
    return null;
}

/* ---------------- the museum's own place details (they wait for approval) ---------------- */
const OW_MUSEUM_PLACE_FIELDS = ['desc_en', 'desc_ar', 'hours_en', 'hours_ar', 'entry_kind', 'entry_price', 'entry_source'];
const OW_MUSEUM_PLACE_WORDS = [
    'desc_en' => ['Description (English)', 'الوصف (بالإنجليزية)'], 'desc_ar' => ['Description (Arabic)', 'الوصف (بالعربية)'],
    'hours_en' => ['Opening hours (English)', 'أوقات الزيارة (بالإنجليزية)'], 'hours_ar' => ['Opening hours (Arabic)', 'أوقات الزيارة (بالعربية)'],
    'entry_kind' => ['Entry', 'الدخول'], 'entry_price' => ['Entry price (SAR)', 'سعر الدخول (ريال)'], 'entry_source' => ['Official source link', 'رابط المصدر الرسمي'],
    'photo' => ['Photo', 'الصورة'],
];
/* Checks what the museum sent. Returns [data (only what changed), errorBi|null] */
function owMuseumPlaceClean(array $place, array $post): array {
    $t = fn(string $k, int $max) => mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) ($post[$k] ?? ''))), 0, $max);
    $v = ['desc_en' => $t('desc_en', 1500), 'desc_ar' => $t('desc_ar', 1500), 'hours_en' => $t('hours_en', 400), 'hours_ar' => $t('hours_ar', 400)];
    if ($v['desc_en'] === '' && $v['desc_ar'] === '') return [[], ['Please write a short description (Arabic or English)', 'يرجى كتابة وصف قصير (بالعربية أو الإنجليزية)']];
    if (owEntryReady()) {
        $k = (string) ($post['entry_kind'] ?? '');
        if ($k !== '' && !isset(OW_ENTRY_KINDS[$k])) return [[], ['Please choose the entry', 'يرجى اختيار نوع الدخول']];
        $price = strtr(trim((string) ($post['entry_price'] ?? '')), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']);
        $src = $t('entry_source', 500);
        if (in_array($k, ['paid', 'paid_from'], true) && (!is_numeric($price) || (float) $price <= 0 || (float) $price > 100000)) return [[], ['Please write the entry price in SAR', 'يرجى كتابة سعر الدخول بالريال']];
        if ($src !== '' && !preg_match('#^https://[^\s<>"]{4,}$#i', $src)) return [[], ['The official source must be a full https:// link', 'يجب أن يكون المصدر الرسمي رابطا كاملا يبدأ بـ https://']];
        $v += ['entry_kind' => $k, 'entry_price' => in_array($k, ['paid', 'paid_from'], true) ? number_format((float) $price, 2, '.', '') : null, 'entry_source' => $k === '' ? '' : $src];
    }
    $data = [];
    foreach ($v as $k => $val) {
        if (!owHasColumn('art_places', $k)) continue;
        $now = $place[$k] ?? null;
        $same = $k === 'entry_price' ? ((float) $now === (float) $val && ($now === null) === ($val === null)) : (string) $now === (string) $val;
        if (!$same) $data[$k] = $val;
    }
    return [$data, null];
}
/* A new photo from the museum: redrawn (no hidden data), kept privately until approved. ['ok', 'name'] or an error */
function owMuseumPhotoStore(array $file): array {
    $r = owPlaceReadUpload($file);
    if (!$r['ok']) return $r;
    $dir = __DIR__ . '/' . OW_MUSEUM_PHOTO_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return ['ok' => false, 'err' => ['The photo could not be saved', 'تعذّر حفظ الصورة']];
    if (!is_file($dir . '.htaccess')) @file_put_contents($dir . '.htaccess', "Require all denied\nDeny from all\n");
    $name = bin2hex(random_bytes(16));
    if (!owPlaceSaveGd($r['img'], $dir . $name, 1600, false)) return ['ok' => false, 'err' => ['The photo could not be saved', 'تعذّر حفظ الصورة']];
    @chmod($dir . $name . '.jpg', 0600);
    return ['ok' => true, 'name' => $name];
}
function owMuseumPhotoPath(string $name): string { return preg_match('/^[a-f0-9]{32}$/', $name) ? __DIR__ . '/' . OW_MUSEUM_PHOTO_DIR . $name . '.jpg' : ''; }
function owMuseumPhotoDelete(string $name): void { $p = owMuseumPhotoPath($name); if ($p !== '' && is_file($p)) @unlink($p); }
/* Approved: the details go live (called inside the approval, approval_lib.php) */
function owMuseumPlaceApply(array $mus, array $d): void {
    $db = getDB(); $set = []; $args = [':id' => (int) $mus['id']];
    foreach (OW_MUSEUM_PLACE_FIELDS as $f) if (array_key_exists($f, $d) && owHasColumn('art_places', $f)) { $set[] = "$f = :$f"; $args[":$f"] = $d[$f]; }
    if (array_key_exists('entry_kind', $d) && owHasColumn('art_places', 'entry_checked')) $set[] = 'entry_checked = ' . ((string) $d['entry_kind'] === '' ? 'NULL' : 'CURDATE()');
    $photo = (string) ($d['photo'] ?? '');
    if ($photo !== '' && ($pp = owMuseumPhotoPath($photo)) !== '' && is_file($pp) && ($img = @imagecreatefromjpeg($pp))) {
        $w = owPlaceWriteImage($img, (int) $mus['id']);
        if ($w['ok']) {
            $GLOBALS['OW_MUSEUM_OLD_PHOTO'] = (string) ($mus['photo_path'] ?? '');
            $set[] = 'photo_path = :pb'; $args[':pb'] = $w['base'];
            $set[] = 'photo_credit = :pc'; $args[':pc'] = mb_substr((string) $mus['name_en'], 0, 300);
            $set[] = "photo_page = ''"; $set[] = "photo_license = ''";
        }
    }
    if ($set) $db->prepare('UPDATE art_places SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($args);
}
/* After the approval is saved: the pending photo and the replaced upload are removed */
function owMuseumPlaceAfter(array $d): void {
    if (($p = (string) ($d['photo'] ?? '')) !== '') owMuseumPhotoDelete($p);
    if (!empty($GLOBALS['OW_MUSEUM_OLD_PHOTO'])) { owPlaceDropUpload((string) $GLOBALS['OW_MUSEUM_OLD_PHOTO']); unset($GLOBALS['OW_MUSEUM_OLD_PHOTO']); }
}
/* One value in plain words for Admin (Now / Asked for) */
function owMuseumPlaceShow(string $k, $v): string {
    if ($k === 'entry_kind') { $w = OW_ENTRY_KINDS[(string) $v] ?? null; return $w ? owBi($w[0], $w[1]) : owBi('Not set', 'غير محدد'); }
    if ($k === 'entry_price') return $v === null || $v === '' ? '—' : e(rtrim(rtrim((string) $v, '0'), '.')) . ' ' . owBi('SAR', 'ريال');
    $s = trim((string) $v);
    return $s === '' ? '<span class="mini">' . owBi('(empty)', '(فارغ)') . '</span>' : nl2br(e(mb_substr($s, 0, 600)));
}
