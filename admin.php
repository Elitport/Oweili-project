<?php
require_once 'config.php';
require_once __DIR__ . '/artwork_lib.php';
/* An article title for the admin: the page's language big, the other language small under it (owner, 13 Nov 2026) */
if (!function_exists('erTitleStack')) {
function erTitleStack(string $en, string $ar): string {
    $en = $en !== '' ? $en : $ar; $ar = $ar !== '' ? $ar : $en;
    return '<span class="bi-en" lang="en"><span class="ttl-big">' . e($en) . '</span><span class="ttl-sub" lang="ar" dir="rtl">' . e($ar) . '</span></span>'
         . '<span class="bi-ar" lang="ar"><span class="ttl-big">' . e($ar) . '</span><span class="ttl-sub" lang="en" dir="ltr">' . e($en) . '</span></span>';
}
}
require_once __DIR__ . '/mail_lib.php';
require_once __DIR__ . '/inquiry_lib.php';
require_once __DIR__ . '/admin_lib.php';
require_once __DIR__ . '/approval_lib.php';
require_once __DIR__ . '/cert_lib.php';

/* =====================================================================
 *  ERTSSAM · admin.php — approve / ban artists
 *  Simple password gate (no user account needed). The password is stored
 *  as a BCRYPT hash in config.php (on the server only, never on GitHub):
 *     define('ADMIN_HASH', '$2y$12$...');
 *  To change it, create a new hash with
 *     php -r "echo password_hash('NEW_PASS', PASSWORD_BCRYPT, ['cost'=>12]);"
 *  and replace the value in config.php. Changing it signs out every admin.
 * ===================================================================== */
$adminHash = defined('ADMIN_HASH') ? (string) ADMIN_HASH : '';
$adminSig  = $adminHash !== '' ? hash('sha256', $adminHash) : '';

$loginError = '';

/* ---- Handle login ---- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['admin_pass'])) {
    if ($adminHash === '') {
        $loginError = 'Admin password is not set up yet. Add ADMIN_HASH to config.php.';
    } elseif (erAdminGateBlocked()) {
        /* 5 wrong passwords in 10 minutes from one real address (visitor_lib.php) */
        $loginError = 'Too many attempts. Please wait 10 minutes.';
    } elseif (verifyCsrf($_POST['csrf_token'] ?? null) && password_verify((string) $_POST['admin_pass'], $adminHash)) {
        erAdminGateRecord(true);
        session_regenerate_id(true);
        $_SESSION['is_admin'] = true;
        $_SESSION['admin_sig'] = $adminSig;   // ties the login to the current password
        erLog('admin_login', null, null, '', ['type' => 'admin', 'id' => null]);
    } else {
        if (verifyCsrf($_POST['csrf_token'] ?? null)) erAdminGateRecord(false);
        $loginError = 'Incorrect password';
    }
}

/* ---- Handle logout ---- */
if (isset($_GET['logout'])) {
    unset($_SESSION['is_admin'], $_SESSION['admin_sig']);
    header('Location: admin.php');
    exit;
}

/* Logged in only if the login was made with the current password —
   after the password changes, older admin sessions are signed out. */
$isAdmin = !empty($_SESSION['is_admin']) && $adminSig !== '' && hash_equals($adminSig, (string) ($_SESSION['admin_sig'] ?? ''));
/* this browser is the owner's: never count it in the visitor statistics (geo_lib.php) */
if ($isAdmin && empty($_COOKIE['er_nostat']) && !headers_sent()) setcookie('er_nostat', '1', ['expires' => time() + 5 * 365 * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => false, 'samesite' => 'Lax']);

/* ---- Auctions waiting list as a CSV file (opens in Excel; admin only) ---- */
if ($isAdmin && isset($_GET['auctions_csv'])) {
    require_once __DIR__ . '/auction_lib.php';
    erLog('auction_export', 'auction_waitlist', null, erAuctionCount() . ' rows', ['type' => 'admin', 'id' => null]);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="ertssam-auctions-waiting-list-' . gmdate('Y-m-d') . '.csv"');
    header('Cache-Control: private, no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // so Excel reads Arabic names correctly
    $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;   // never a formula
    fputcsv($out, ['Signed up (UTC)', 'Email', 'Name', 'Language', 'Account']);
    foreach (erAuctionList() as $r) fputcsv($out, [$r['created_at'], $cell($r['email']), $cell($r['name']), $r['lang'], $r['user_id'] ? '#' . $r['user_id'] : '']);
    fclose($out);
    exit;
}
/* ---- Photo check: can the server make the phone-sized photo copies? ---- */
if ($isAdmin && isset($_GET['photo_check'])) {
    define('ER_ADMIN_OK', true);
    require __DIR__ . '/photo_check.php';
    exit;
}
/* ---- Error log: the private PHP error log (visitors never see errors) ---- */
if ($isAdmin && isset($_GET['error_log'])) {
    define('ER_ADMIN_OK', true);
    require __DIR__ . '/error_log_view.php';
    exit;
}
/* ---- One person (artist or buyer): profile, works, requests, favorites, activity ---- */
if ($isAdmin && isset($_GET['person'])) {
    define('ER_ADMIN_OK', true);
    require __DIR__ . '/admin_person.php';
    exit;
}
/* ---- Settings: what is switched on, checks, the Bashro connection ---- */
if ($isAdmin && isset($_GET['settings'])) {
    define('ER_ADMIN_OK', true);
    require __DIR__ . '/admin_settings.php';
    exit;
}
/* ---- Email check: can the site send reset / welcome emails? ---- */
if ($isAdmin && isset($_GET['mail_check'])) {
    define('ER_ADMIN_OK', true);
    require __DIR__ . '/mail_check.php';
    exit;
}

/* ---- Handle approve / ban actions (admin only, CSRF-checked) ---- */
$flash = '';
if ($isAdmin && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }
    $uid    = (int) ($_POST['user_id'] ?? 0);
    $action = $_POST['action'];

    /* --- Artwork moderation --- */
    if ($action === 'approve_art' || $action === 'reject_art') {
        $awId = (int) ($_POST['artwork_id'] ?? 0);
        if ($awId > 0) {
            if ($action === 'approve_art') {
                erApproveArtwork($awId);
            } elseif (erHasColumn('artworks', 'rejected_at')) {
                /* Not approved: kept with the reason, so the artist can fix it */
                if (!erRejectArtwork($awId, (string) ($_POST['reason'] ?? ''))) {
                    $_SESSION['admin_err'] = 'Please write the reason, so the artist knows what to fix';
                }
            } else {
                // Reject = remove the pending artwork and its uploaded image file.
                $row = getDB()->prepare('SELECT image_url FROM artworks WHERE id = :id');
                $row->execute([':id' => $awId]);
                $img = $row->fetchColumn();
                erDeleteAllStageFiles($awId);
                getDB()->prepare('DELETE FROM artworks WHERE id = :id')->execute([':id' => $awId]);
                if ($img && strpos($img, 'uploads/') === 0) {
                    $path = __DIR__ . '/' . $img;
                    if (is_file($path)) { @unlink($path); }
                }
            }
        }
        header('Location: admin.php' . (empty($_SESSION['admin_err']) ? '?ok=1' : '') . '#' . (in_array($_POST['back'] ?? '', ['artworks', 'photos'], true) ? $_POST['back'] : 'pending'));
        exit;
    }

    /* --- "Waiting for approval": changes, new artist accounts --- */
    if (in_array($action, ['approve_change', 'reject_change', 'approve_account', 'reject_account'], true)) {
        $actor = ['type' => 'admin', 'id' => null];
        $cid = (int) ($_POST['change_id'] ?? 0);
        $ok = match ($action) {
            'approve_change'  => erApproveChange($cid, $actor),
            'reject_change'   => erRejectChange($cid, (string) ($_POST['reason'] ?? ''), $actor),
            'approve_account' => erApproveArtistAccount($uid, $actor),
            'reject_account'  => erRejectArtistAccount($uid, (string) ($_POST['reason'] ?? ''), $actor),
        };
        if (!$ok) {
            $_SESSION['admin_err'] = ($GLOBALS['ER_APPROVE_ERR'] ?? '') === 'consent'
                ? 'This spotlight has photos but no active photo consent. Add the consent in Articles first, then approve.'
                : (str_starts_with($action, 'reject') && trim((string) ($_POST['reason'] ?? '')) === ''
                    ? 'Please write the reason, so the artist knows what to fix' : 'This was already decided or no longer exists');
        }
        header('Location: admin.php' . ($ok ? '?ok=1' : '') . '#pending');
        exit;
    }

    /* --- Certificate of Authenticity: cancel (with a reason), or make one now --- */
    if ($action === 'cert_cancel') {
        if (!erCancelCertificate((int) ($_POST['cert_id'] ?? 0), (string) ($_POST['reason'] ?? ''), null)) {
            $_SESSION['admin_err'] = trim((string) ($_POST['reason'] ?? '')) === '' ? 'Please write the reason for cancelling the certificate' : 'This certificate was already cancelled';
        }
        header('Location: admin.php' . (empty($_SESSION['admin_err']) ? '?ok=1' : '') . '#certs');
        exit;
    }
    if ($action === 'cert_issue') {
        if (erIssueCertificate((int) ($_POST['artwork_id'] ?? 0)) === '') $_SESSION['admin_err'] = 'No certificate yet: the artwork must be approved and have all its details and the artist’s declaration';
        header('Location: admin.php' . (empty($_SESSION['admin_err']) ? '?ok=1' : '') . '#certs');
        exit;
    }

    /* --- "Photo changed, needs a look": the new photo is fine --- */
    if ($action === 'photo_ok') {
        erPhotoOk((int) ($_POST['artwork_id'] ?? 0));
        header('Location: admin.php?ok=1#photos');
        exit;
    }

    /* --- The owner's name on a certificate (after a sale or a resale) --- */
    if ($action === 'cert_owner') {
        erSetCertificateOwner((int) ($_POST['cert_id'] ?? 0), (string) ($_POST['owner_name'] ?? ''));
        header('Location: admin.php?ok=1#certs');
        exit;
    }

    /* --- Publish an article draft written for the ERTSSAM team (owner, 9 Nov 2026) --- */
    if ($action === 'publish_team_article') {
        $aid = (int) ($_POST['article_id'] ?? 0);
        $st = getDB()->prepare("UPDATE articles SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id = :id AND status = 'draft' AND author_user_id IS NULL");
        $st->execute([':id' => $aid]);
        if ($st->rowCount() > 0) erLog('article_publish', 'article', $aid, 'team draft', ['type' => 'admin', 'id' => null]);
        header('Location: admin.php?ok=1#pending');
        exit;
    }

    /* --- Mark an artwork as sold / back to available --- */
    if ($action === 'sell_art' || $action === 'unsell_art') {
        $saleId = (int) ($_POST['artwork_id'] ?? 0);
        erSetArtworkSale($saleId, $action === 'sell_art');
        /* the buyer's name goes on the certificate as "Owner" (never on the public verify page) */
        $buyer = trim((string) ($_POST['buyer_name'] ?? ''));
        if ($action === 'sell_art' && $buyer !== '' && ($sc = erCertForArtwork($saleId))) erSetCertificateOwner((int) $sc['id'], $buyer);
        header('Location: admin.php?ok=1#artworks');
        exit;
    }

    /* --- "I'm Interested" request: status + private note --- */
    if ($action === 'inquiry_update') {
        erSetInquiry((int) ($_POST['inquiry_id'] ?? 0), (string) ($_POST['status'] ?? ''), isset($_POST['admin_notes']) ? (string) $_POST['admin_notes'] : null);
        header('Location: admin.php?ok=1#inquiries');
        exit;
    }

    /* --- Delete a test or spam account / one "I'm Interested" request (owner, 8 Nov 2026; the page asks "Are you sure?" first) --- */
    if ($action === 'delete_user' && $uid > 0) {
        $why = erAdminDeleteUser($uid);
        if ($why !== '') {
            $_SESSION['admin_err'] = ['staff' => 'Staff accounts cannot be deleted here. · لا يمكن حذف حسابات الفريق من هنا.',
                                      'linked' => 'This account is part of real records (gifts, commissions, orders, articles…), so it was not deleted. Suspend it instead. · هذا الحساب مرتبط بسجلات حقيقية، لذا لم يُحذف. أوقفه بدلا من ذلك.',
                                      'not_found' => 'This account no longer exists. · هذا الحساب غير موجود.'][$why] ?? 'Not deleted';
            header('Location: admin.php');
            exit;
        }
        header('Location: admin.php?ok=1');
        exit;
    }
    if ($action === 'delete_inquiry') {
        erAdminDeleteInquiry((int) ($_POST['inquiry_id'] ?? 0));
        header('Location: admin.php?ok=1#inquiries');
        exit;
    }

    /* --- Change a user's role --- */
    if ($action === 'set_role' && $uid > 0) {
        $newRole = $_POST['role'] ?? '';
        if (in_array($newRole, ['collector','artist','sub_admin'], true)) {   // "admin" can never be given here (owner, 24 Nov 2026)
            getDB()->prepare('UPDATE users SET role = :r WHERE id = :id')->execute([':r'=>$newRole, ':id'=>$uid]);
        }
        header('Location: admin.php?ok=1');
        exit;
    }

    $map = [
        'approve'   => 'UPDATE users SET is_approved = 1 WHERE id = :id',
        'unapprove' => 'UPDATE users SET is_approved = 0 WHERE id = :id',
        'ban'       => 'UPDATE users SET is_banned = 1 WHERE id = :id',
        'unban'     => 'UPDATE users SET is_banned = 0 WHERE id = :id',
    ];
    if (isset($map[$action]) && $uid > 0) {
        getDB()->prepare($map[$action])->execute([':id' => $uid]);
        erLog(['approve' => 'user_approve', 'unapprove' => 'user_unapprove', 'ban' => 'user_suspend', 'unban' => 'user_unsuspend'][$action], 'user', $uid, '', ['type' => 'admin', 'id' => null]);
        if ($action === 'approve') { require_once __DIR__ . '/identity_lib.php'; erIdDecide($uid, 'approved'); }
        if ($action === 'ban') getDB()->prepare('DELETE FROM sessions WHERE user_id = :id')->execute([':id' => $uid]);   // a suspended account is signed out everywhere at once (security review, 15 Dec 2026)
        $flash = 'Updated';
    }
    $backTo = in_array($_POST['back'] ?? '', ['collectors', 'artists'], true) ? '#' . $_POST['back'] : '';
    if (($_POST['back'] ?? '') === 'person') $backTo = '';
    header('Location: ' . (($_POST['back'] ?? '') === 'person' ? 'admin.php?person=' . $uid . '&ok=1' : 'admin.php' . ($flash ? '?ok=1' : '') . $backTo));
    exit;
}

/* ---- Load pending artworks (only when authed) ---- */
$pendingArt = [];
if ($isAdmin) {
    $pendingArt = getDB()->query(
        "SELECT a.*, a.id, a.title_en, a.title_ar, a.price, a.type, a.image_url, a.created_at,
                u.full_name_en AS artist_name
         FROM artworks a
         LEFT JOIN users u ON u.id = a.artist_id
         WHERE a.is_approved = 0" . erNotDraftSql('a') . (erHasColumn('artworks', 'rejected_at') ? ' AND a.rejected_at IS NULL' : '') . "
         ORDER BY a.created_at DESC"
    )->fetchAll();
/* Proof of Process for each pending artwork (stage photos + colors) */
$ART_TYPES     = require __DIR__ . '/art_types.php';
$pendingIds    = array_map(fn($r) => (int) $r['id'], $pendingArt);
$pendingStages = erGetStagesFor($pendingIds);
$pendingColors = erGetColorsFor($pendingIds);
}

/* Older schemas may lack last_active — detect once so queries don't fatal. */
$hasLastActive = false;
if ($isAdmin) {
    try {
        getDB()->query('SELECT last_active FROM users LIMIT 1');
        $hasLastActive = true;
    } catch (\Throwable $e) { $hasLastActive = false; }
}
$activeSel = $hasLastActive ? 'last_active' : 'NULL AS last_active';

/* ---- Online now (active within 15 minutes) ---- */
$onlineCount = 0;
if ($isAdmin && $hasLastActive) {
    $onlineCount = (int) getDB()->query(
        "SELECT COUNT(*) FROM users WHERE last_active >= (NOW() - INTERVAL 15 MINUTE)" . erNoTestSql('id')
    )->fetchColumn();
}

/* ---- Load artists (only when authed) ---- */
$artists = [];
if ($isAdmin) {
    $artists = getDB()->query(
        "SELECT id, email, phone, full_name_en, full_name_ar, artist_name, city,
                is_verified, is_approved, profile_picture, art_video,
                COALESCE(is_banned,0) AS is_banned, created_at, last_login_at, role, $activeSel
         FROM users
         WHERE role = 'artist'
         ORDER BY is_approved ASC, created_at DESC"
    )->fetchAll();
}

/* ---- Load collectors (only when authed) ---- */
$collectors = [];
if ($isAdmin) {
    $collectors = getDB()->query(
        "SELECT id, email, phone, full_name_en, full_name_ar, city,
                is_verified, COALESCE(is_banned,0) AS is_banned, created_at, last_login_at, role, $activeSel
         FROM users
         WHERE role = 'collector'
         ORDER BY created_at DESC"
    )->fetchAll();
}

/* ---- Portfolio images per artist (id => [urls]) ---- */
$portfolio = [];
if ($isAdmin) {
    try {
        foreach (getDB()->query('SELECT artist_id, image_url FROM portfolio_images ORDER BY sort_order ASC') as $r) {
            $portfolio[(int)$r['artist_id']][] = $r['image_url'];
        }
    } catch (\Throwable $e) { /* table may not exist yet */ }
}

/* Is a user online (active within 15 min)? */
function isOnline(?string $lastActive): bool {
    return $lastActive !== null && strtotime($lastActive) >= (time() - 15 * 60);
}
function fmtDateTime(?string $v): string {
    return $v ? date('Y-m-d H:i', strtotime($v)) : '—';
}

/* ---- Load "I'm Interested" inquiries, newest first (only when authed) ---- */
$inquiries = [];
if ($isAdmin) {
    try { $inquiries = erListInquiries(); } catch (\Throwable $e) { error_log('admin inquiries: ' . $e->getMessage()); }
}


/* ---- Overview numbers and every artwork (with its status) ---- */
$overview = $isAdmin ? erAdminOverview() : [];
/* Today summary and visitor statistics (owner, 9 Nov 2026) */
$today = ['visitors' => 0, 'signups' => 0, 'interest' => 0];
$geo = [];
if ($isAdmin) {
    require_once __DIR__ . '/geo_lib.php';
    require_once __DIR__ . '/gallery_lib.php';
    try {
        $db = getDB();
        $today['visitors'] = erVisitorsToday();
        $today['signups']  = (int) $db->query("SELECT COUNT(*) FROM users WHERE role IN ('artist','collector') AND created_at >= CURDATE()" . erNoTestSql('id'))->fetchColumn();
        $today['interest'] = erHasTable('artwork_inquiries') ? (int) $db->query('SELECT COUNT(*) FROM artwork_inquiries WHERE created_at >= CURDATE()')->fetchColumn() : 0;
        foreach ([1, 7, 30] as $d) $geo[$d] = erGeoStats($d);
    } catch (Throwable $e) { error_log('admin today: ' . $e->getMessage()); }
}
$allArt = [];
if ($isAdmin) {
    try {
        $allArt = getDB()->query(
            "SELECT a.id, a.title_en, a.title_ar, a.price, a.status, a.image_url, a.created_at, a.artist_id,
                    " . erArtworkStatusSql('a') . " AS state, " . (erHasColumn('artworks', 'rejected_reason') ? 'a.rejected_reason' : 'NULL') . " AS reason,
                    " . (erHasColumn('artworks', 'view_count') ? 'a.view_count' : '0') . " AS views, " . erArtistNameSql('u') . "
             FROM artworks a LEFT JOIN users u ON u.id = a.artist_id
             WHERE 1" . erNotDraftSql('a') . " ORDER BY a.created_at DESC, a.id DESC LIMIT 1000")->fetchAll();
    } catch (Throwable $e) { error_log('admin all artworks: ' . $e->getMessage()); }
}
/* "Photo changed, needs a look" is switched off (owner, 16 Nov 2026): a live artwork's new photo now waits in
   Waiting for approval like every other change. The code is kept; set ER_PHOTO_CHANGES_ON to true to bring it back */
if (!defined('ER_PHOTO_CHANGES_ON')) define('ER_PHOTO_CHANGES_ON', false);
$photoChanges = $isAdmin && ER_PHOTO_CHANGES_ON ? erPhotoChangesPending() : [];
/* "Waiting for approval": changes to public things + new artist accounts */
/* Certificates of Authenticity, and approved artworks still waiting for theirs */
$allCerts = $isAdmin ? erAllCerts() : [];
$noCertYet = [];
if ($isAdmin && erCertReady()) {
    $q = getDB()->query("SELECT a.*, " . erArtistNameSql('u') . " FROM artworks a JOIN users u ON u.id = a.artist_id
                          WHERE a.is_approved = 1" . erNotDraftSql('a') . " AND NOT EXISTS (SELECT 1 FROM certificates c WHERE c.artwork_id = a.id AND c.status = 'valid')
                          ORDER BY a.id DESC LIMIT 200");
    $noCertYet = $q->fetchAll();
}
$waitChanges  = $isAdmin ? erWaitingChanges() : [];
$waitArtists  = $isAdmin ? erWaitingArtists() : [];
/* Article drafts written for the ERTSSAM team (no author account), waiting for the owner to read and publish (owner, 9 Nov 2026) */
$teamDrafts = [];
if ($isAdmin && erHasTable('articles')) {
    try { $teamDrafts = getDB()->query("SELECT id, type, slug, title_en, title_ar, created_at FROM articles WHERE status = 'draft' AND author_user_id IS NULL ORDER BY id")->fetchAll(); }
    catch (Throwable $e) { error_log('team drafts: ' . $e->getMessage()); }
}
/* Art Map museums and galleries saved as drafts, waiting for the owner to publish (owner, 12 Nov 2026) */
$mapDrafts = 0;
$mapClaims = 0;   // "Is this your place?" messages from the Art Map (owner, 13 Nov 2026)
if ($isAdmin) { require_once __DIR__ . '/artmap_lib.php'; $mapDrafts = erArtPlacesDrafts(); $mapClaims = erClaimsWaiting(); }
/* Institutes and courses waiting for approval (course booking, owner, 14 Nov 2026; booking_lib.php) */
$bookWait = 0;
if ($isAdmin && erHasColumn('courses', 'bookable') && erHasColumn('institutes', 'via_signup')) {
    try { $bookWait = (int) getDB()->query("SELECT COUNT(*) FROM courses WHERE bookable = 1 AND status = 'pending'")->fetchColumn(); }
    catch (Throwable $e) { $bookWait = 0; }
}
/* Institutes that signed themselves up, with their documents (owner, 25 Nov 2026; inst_lib.php). Refused ones no longer wait */
$instWait = [];
if ($isAdmin) { require_once __DIR__ . '/inst_lib.php'; $instWait = erInstWaiting(); }
/* Artist payouts waiting for the owner's approval (owner, 14 Nov 2026; order_lib.php erOrderPayoutWaiting). Empty while payments are off */
$payWait = [];
if ($isAdmin) { try { require_once __DIR__ . '/order_lib.php'; $payWait = erOrderPayoutWaiting(); } catch (Throwable $e) { $payWait = []; } }
/* Bank details for payouts waiting for the owner's approval (owner, 29 Nov 2026; bank_lib.php). Owner only: the full IBAN opens on its own page and the opening is recorded */
$bankWait = [];
if ($isAdmin) { try { require_once __DIR__ . '/bank_lib.php'; $bankWait = erBankWaiting(); } catch (Throwable $e) { $bankWait = []; } }
/* Museums that joined themselves, with their documents (owner, 11 Dec 2026; museum_lib.php) */
$musWait = [];
if ($isAdmin) { require_once __DIR__ . '/museum_lib.php'; $musWait = erMuseumWaiting(); }
$waitTotal    = count($pendingArt) + count($waitChanges) + count($waitArtists) + count($teamDrafts) + $mapDrafts + $mapClaims + $bookWait + count($instWait) + count($payWait) + count($bankWait) + count($musWait);
$SALE_WORDS   = ['available' => ['Available', 'متاح'], 'sold' => ['Sold', 'مباع'], 'auction' => ['Auction', 'مزاد']];
/* one value, as the admin should read it */
$showVal = function (string $field, $v) use ($SALE_WORDS): string {
    $ART_TYPES = $GLOBALS['ART_TYPES'] ?? [];
    $v = (string) ($v ?? '');
    if ($v === '') return '<span class="mini">' . erBi('(empty)', '(فارغ)') . '</span>';
    if ($field === 'type') { $t = $ART_TYPES[$v] ?? null; return $t ? erBi($t['en'], $t['ar']) : e($v); }
    if ($field === 'status') { $w = $SALE_WORDS[$v] ?? null; return $w ? erBi($w[0], $w[1]) : e($v); }
    if ($field === 'price') return e(number_format((float) $v)) . ' ' . erBi('SAR', 'ر.س');
    if ($field === 'edition_type') { [$a1, $a2] = erCertEdition($v); return erBi($v === 'limited' ? 'Limited print' : $a1, $v === 'limited' ? 'نسخة مطبوعة محدودة' : $a2); }
    if ($field === 'image_url') { $src = erImgSrc($v); return $src !== '' ? '<a href="' . e($src) . '" target="_blank" rel="noopener"><img class="wc-pic" src="' . e($src) . '" alt="Artwork photo · صورة العمل"></a>' : e($v); }   /* a live artwork's new photo (16 Nov 2026) */
    if (in_array($field, ['website_url'], true)) return '<span dir="ltr">' . e($v) . '</span>';
    if ($field === 'profile_picture') { $src = erImgSrc($v); return $src !== '' ? '<a href="' . e($src) . '" target="_blank" rel="noopener"><img class="wc-pic" src="' . e($src) . '" alt="Photo · صورة"></a>' : e($v); }
    if (in_array($field, ['instagram', 'twitter', 'website'], true)) return '<span dir="ltr">' . e($v) . '</span>';
    return '<span dir="auto">' . nl2br(e(mb_strimwidth($v, 0, 600, '…'))) . '</span>';
};
$ART_STATE = ['draft' => ['Draft', 'مسودة'], 'pending' => ['In review', 'قيد المراجعة'], 'approved' => ['In the Gallery', 'في المعرض'],
              'rejected' => ['Not approved', 'لم تتم الموافقة'], 'sold' => ['Sold', 'مباع']];
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin · ERTSSAM</title>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
.ov-grid{grid-template-columns:repeat(auto-fit,minmax(150px,1fr));}
.adm-sec{margin:var(--space-md) 0 var(--space-xs);font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--color-body);}
.today-grid{grid-template-columns:repeat(4,minmax(0,1fr));}
.today-grid .stat-card{text-decoration:none;}
.today-grid .stat-num{font-size:32px;}
.stat-wait.has{border-color:var(--color-primary);box-shadow:0 0 0 2px rgba(var(--rgb-primary),.35);}
.ov-small .stat-card{padding:12px 16px;}
.ov-small .stat-num{font-size:20px;}
@media (max-width:640px){.today-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
.adm-main{margin-top:var(--space-lg);}
.pill.hot{background:var(--color-primary);color:var(--color-on-primary);}
.adm-sub{display:none;flex-wrap:wrap;gap:8px;margin:0 0 var(--space-md);}
.adm-sub.show{display:flex;}
.sub-btn{display:inline-flex;align-items:center;gap:6px;min-height:36px;padding:6px 14px;border-radius:999px;border:1px solid var(--color-border-strong);background:var(--color-surface);color:var(--color-dark);font:inherit;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;}
.sub-btn:hover,.sub-btn:focus-visible{border-color:var(--color-accent);}
.sub-btn.on{background:var(--color-accent);border-color:var(--color-accent);color:#fff;}
.adm-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:var(--space-sm);}
.adm-cards .card{display:flex;flex-direction:column;gap:6px;text-decoration:none;color:var(--color-dark);}
.adm-cards .card span{font-size:14px;color:var(--color-body);}
.stat-range{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 var(--space-sm);}
.stat-total{font-size:16px;margin:0 0 var(--space-sm);}
.stat-total strong{font-size:28px;}
.stat-cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:var(--space-sm);margin-bottom:var(--space-sm);}
.stat-cols h3{font-size:16px;margin:0 0 var(--space-xs);}
.stat-cols>.card{margin:0;}
.adm-main{flex-wrap:wrap;overflow-x:visible;}
.stat-cols td.num{text-align:end;font-weight:700;width:60px;}
.bars{list-style:none;margin:0;padding:0;display:grid;gap:8px;}
.bars li{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr) 40px;gap:8px;align-items:center;font-size:14px;}
.b-bar{height:10px;border-radius:5px;background:var(--color-border);overflow:hidden;}
.b-bar i{display:block;height:100%;background:var(--color-accent);}
.b-n{text-align:end;font-weight:700;}
.adm-search{max-width:420px;margin-bottom:var(--space-sm);}
.rej-box{display:inline-block;}
.rej-box summary{list-style:none;cursor:pointer;}
.rej-box summary::-webkit-details-marker{display:none;}
.rej-box[open]{display:block;width:100%;margin-top:var(--space-xs);padding:var(--space-sm);border:1px solid var(--color-border);border-radius:var(--radius-input);background:var(--color-surface);}
.rej-box textarea,.inq-edit textarea{width:100%;min-height:0;}
.inq-edit form{display:grid;gap:6px;min-width:220px;}
.inq-edit select{min-height:40px;}
.acard-head{flex-wrap:wrap;}
.pc-list{display:grid;gap:var(--space-md);}
.pc-item{border:1px solid var(--color-border);border-radius:var(--radius-card);padding:var(--space-sm);}
.pc-photos{display:grid;grid-template-columns:1fr 1fr;gap:var(--space-sm);margin:var(--space-sm) 0;}
.pc-photos figure{margin:0;}
.pc-photos figcaption{font-size:var(--fs-label);font-weight:700;margin-bottom:4px;}
.pc-photos img{width:100%;aspect-ratio:4/3;object-fit:contain;background:var(--color-frame);border:1px solid var(--color-border);border-radius:var(--radius-input);display:block;}
.acard-view{margin-inline-start:auto;align-self:flex-start;white-space:normal;max-width:100%;}
/* Admin panel — staff layout only; buttons, tabs, tables, cards, forms and stat cards come from ertssam.css (role color: admin dark) */
.wrap{max-width:1100px;margin:0 auto;padding:var(--space-lg);}
.sub{font-size:var(--fs-body);color:var(--color-body);margin:4px 0 var(--space-sm);}
.login-card{max-width:400px;margin:8vh auto 0;}
.login-card h1{font-size:var(--fs-card);margin-bottom:var(--space-sm);}
.err{color:var(--color-dark);font-size:var(--fs-label);font-weight:600;margin-bottom:var(--space-sm);}
.top{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:var(--space-sm);margin-bottom:var(--space-md);}
.top h1{font-size:var(--fs-section);margin:0;}
.top-actions{display:flex;flex-wrap:wrap;gap:var(--space-xs);align-items:center;}
/* staff bar (top corner) and the grouped tools row */
.adm-bar{position:sticky;top:0;z-index:50;height:64px;display:flex;align-items:center;justify-content:space-between;gap:var(--space-sm);padding:0 var(--space-lg);background:rgba(var(--rgb-surface),.85);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);border-bottom:1px solid var(--color-border);}
.adm-brand{display:inline-flex;align-items:center;gap:8px;font-weight:700;letter-spacing:3px;color:var(--color-dark);text-decoration:none;font-size:16px;}
.adm-brand-sub{letter-spacing:0;font-weight:600;font-size:var(--fs-caption);color:var(--color-body);padding-inline-start:8px;border-inline-start:1px solid var(--color-border-strong);}
.adm-corner{display:flex;align-items:center;gap:var(--space-xs);}
/* phones in English (owner, 29 Nov 2026): "Owner dashboard" and "Log out" may take two short lines, so the bar is never wider than the screen (it was 23 px wider). Arabic unchanged */
@media(max-width:480px){html:not([dir="rtl"]) .adm-corner{gap:4px;min-width:0;}html:not([dir="rtl"]) .adm-corner .btn-sm{padding-inline:8px;white-space:normal;line-height:1.15;max-width:92px;text-align:center;}}
/* the same in Arabic on the smallest phones (owner, 29 Nov 2026: the Arabic bar was 38 px too wide at 320 px; from 360 px it already fits) */
@media(max-width:359px){html[dir="rtl"] .adm-corner{gap:4px;min-width:0;}html[dir="rtl"] .adm-corner .btn-sm{padding-inline:8px;white-space:normal;line-height:1.15;max-width:92px;text-align:center;}}
.adm-sep{width:1px;height:24px;background:var(--color-border-strong);margin:0 4px;}
.adm-tools{display:flex;flex-wrap:wrap;gap:var(--space-sm) var(--space-md);align-items:center;padding:var(--space-sm);margin:0 0 var(--space-md);background:var(--color-surface);border:1px solid var(--color-border);border-radius:var(--radius-card);}
.adm-group{display:flex;flex-wrap:wrap;gap:var(--space-xs);align-items:center;}
.adm-group + .adm-group{padding-inline-start:var(--space-md);border-inline-start:1px solid var(--color-border);}
.adm-glabel{font-size:var(--fs-min);font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--color-body);margin-inline-end:2px;}
@media(max-width:700px){.adm-bar{padding:0 var(--space-sm);}.adm-brand-sub{display:none;}.adm-corner{gap:6px;}.adm-sep{display:none;}
  .adm-brand .adm-word{display:none;}
  .adm-tools{flex-direction:column;align-items:stretch;}
  .adm-group{display:grid;grid-template-columns:1fr 1fr;}
  .adm-group .adm-glabel{grid-column:1 / -1;}
  .adm-group + .adm-group{padding-inline-start:0;border-inline-start:0;padding-top:var(--space-sm);border-top:1px solid var(--color-border);}}
.stat-grid{margin-bottom:var(--space-lg);}
.pill.on{background:rgba(var(--rgb-accent),0.1);color:var(--color-accent-dark);}
.pill.off{background:rgba(var(--rgb-ink),0.06);color:var(--color-dark);}
.pill.ban{background:var(--color-tint-pink);border:1px solid rgba(var(--rgb-primary),0.3);color:var(--color-dark);}
.pill.role-artist{background:var(--color-tint-pink);color:var(--color-dark);}
.pill.role-collector,.pill.role-admin{background:rgba(var(--rgb-accent),0.1);color:var(--color-accent-dark);}
.acts{display:flex;gap:var(--space-xs);flex-wrap:wrap;}
.name-ar{font-size:var(--fs-caption);color:var(--color-body);}
.ttl-big{display:block;}.ttl-sub{display:block;font-size:var(--fs-caption);font-weight:400;color:var(--color-body);}
.empty{padding:var(--space-lg);text-align:center;color:var(--color-body);}
.sec-head{margin-bottom:var(--space-sm);}
.sec-head h2{font-size:var(--fs-subtitle);display:flex;align-items:center;gap:var(--space-xs);margin:0;}
.count{background:var(--color-dark);color:var(--color-on-dark);font-size:var(--fs-min);font-weight:700;padding:2px 9px;border-radius:var(--radius-pill);}
.tab .count{background:rgba(var(--rgb-ink),0.07);color:var(--color-dark);}
.tab.active .count{background:rgba(var(--rgb-surface),0.22);color:var(--color-on-dark);}
.wc-h{font-size:18px;margin:var(--space-md) 0 var(--space-sm);display:flex;align-items:center;gap:8px;}
.wc-list{display:flex;flex-direction:column;gap:var(--space-sm);}
.wc-item{border:1px solid var(--color-border);border-radius:12px;padding:var(--space-sm);background:var(--color-surface);}
.wc-top{display:flex;justify-content:space-between;align-items:flex-start;gap:var(--space-sm);margin-bottom:var(--space-xs);}
.wc-top .pill{margin-inline-end:6px;}
.wc-table td{vertical-align:top;word-break:break-word;}
.wc-new{background:rgba(var(--rgb-accent),.06);}
.wc-pic{width:72px;height:72px;object-fit:cover;border-radius:50%;border:1px solid var(--color-border);}
.wc-sig{display:block;max-width:220px;max-height:80px;background:#fff;border:1px solid var(--color-border);border-radius:8px;padding:6px;}
.wc-lbl{display:none;font-weight:700;}
.art-cert{display:flex;flex-direction:column;gap:4px;margin-top:var(--space-xs);font-size:var(--fs-caption);color:var(--color-body);}
.art-cert .warn{color:var(--color-dark);background:var(--color-tint-pink);padding:4px 8px;border-radius:var(--radius-input);}
@media(max-width:640px){
  .wc-table thead{display:none;}
  .wc-table tr{display:block;border-bottom:1px solid var(--color-border);padding:8px 0;}
  .wc-table td{display:block;border:0;padding:4px 12px;}
  .wc-table td.wc-f{font-weight:700;}
  .wc-lbl{display:inline;}
}
.wc-note{margin:var(--space-xs) 0;padding:8px 12px;border-radius:var(--radius-input);background:var(--color-tint-pink);}
.wc-item .acts{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;margin-top:var(--space-xs);}
.tab-panel{display:none;}
.tab-panel.active{display:block;}
.art-list{display:flex;flex-direction:column;gap:var(--space-sm);}
.art-item{display:flex;flex-wrap:wrap;align-items:center;gap:var(--space-sm);padding:var(--space-sm);border:1px solid var(--color-border);border-radius:var(--radius-card);background:var(--color-surface);}
.art-thumb{width:72px;height:72px;border-radius:var(--radius-input);background-size:contain;background-repeat:no-repeat;background-position:center;background-color:var(--color-surface);border:1px solid var(--color-border);flex-shrink:0;}
.art-meta{flex:1;min-width:0;}
.art-proof{flex-basis:100%;min-width:0;}
.sw-box{flex-basis:100%;min-width:0;display:grid;gap:8px;padding:12px 14px;border:1px solid rgba(var(--rgb-primary),.45);background:var(--color-tint-pink);border-radius:var(--radius-input);font-size:var(--fs-caption);color:var(--color-dark);}
.sw-box .warn{font-weight:700;}
.sw-pics{display:flex;gap:12px;flex-wrap:wrap;margin-top:6px;}
.sw-pics figure{margin:0;width:160px;}
.sw-pics img{width:160px;height:120px;object-fit:contain;background:var(--color-frame);border:1px solid var(--color-border);border-radius:8px;display:block;}
.sw-pics figcaption{font-size:var(--fs-min);margin-top:4px;overflow-wrap:anywhere;}
.art-proof .pj{margin-top:4px;}
.art-meta strong{font-size:var(--fs-body);color:var(--color-dark);}
.art-info{font-size:var(--fs-caption);color:var(--color-body);margin-top:3px;}
.verify-cell{display:flex;flex-direction:column;gap:6px;align-items:flex-start;min-width:150px;}
[dir="rtl"] .verify-cell{align-items:flex-end;}
.verify-photo{width:52px;height:52px;border-radius:var(--radius-input);object-fit:cover;border:1px solid var(--color-border);}
.verify-video{width:150px;max-width:100%;border-radius:var(--radius-input);background:#000;}
.video-link{font-size:var(--fs-label);font-weight:600;}
.no-media{font-size:var(--fs-label);color:var(--color-body);font-style:italic;}
.status-pills{display:flex;gap:5px;flex-wrap:wrap;}
.style-item{display:flex;gap:var(--space-sm);padding:var(--space-sm);border:1px solid var(--color-border);border-radius:var(--radius-card);margin-bottom:var(--space-sm);align-items:flex-start;}
.style-thumb{width:80px;height:80px;border-radius:var(--radius-input);background-size:cover;background-position:center;background-color:var(--color-surface-2);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:24px;color:var(--color-light);}
.style-body{flex:1;min-width:0;}
.style-body h3{font-size:var(--fs-body);margin:0 0 2px;}
.style-desc{font-size:var(--fs-caption);color:var(--color-body);line-height:1.6;margin:4px 0 6px;}
.tag-pill{display:inline-block;padding:3px 10px;border-radius:var(--radius-pill);font-size:var(--fs-min);font-weight:700;background:rgba(var(--rgb-accent),0.1);color:var(--color-accent-dark);}
.edit-form{display:none;margin-top:var(--space-sm);padding-top:var(--space-sm);border-top:1px solid var(--color-border);}
.edit-form.open{display:block;}
.online-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--color-light);vertical-align:middle;}
.online-dot.on{background:var(--color-subadmin);}
.port-thumbs{display:flex;gap:4px;flex-wrap:wrap;max-width:150px;}
.port-thumbs a{display:block;}
.port-thumbs img{width:34px;height:34px;border-radius:6px;object-fit:cover;border:1px solid var(--color-border);}
.role-select{min-height:var(--btn-h-sm);padding:4px 8px;border-radius:var(--radius-input);border:1px solid var(--color-border-strong);font-size:var(--fs-label);background:var(--color-surface);}
.role-form{display:flex;gap:4px;align-items:center;margin-top:4px;}
.mini{font-size:var(--fs-label);color:var(--color-body);}
.acards{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:var(--space-md);}
.acard{border:1px solid var(--color-border);border-radius:var(--radius-card);padding:var(--space-md);background:var(--color-surface);box-shadow:var(--shadow-card);display:flex;flex-direction:column;gap:var(--space-sm);}
.acard-head{display:flex;gap:var(--space-sm);align-items:center;}
.acard-photo{width:56px;height:56px;border-radius:50%;background-size:cover;background-position:center;background-color:var(--color-artist);display:flex;align-items:center;justify-content:center;color:var(--color-on-primary);font-size:22px;font-weight:700;flex-shrink:0;}
.acard-id{flex:1;min-width:0;}
.acard-id .nm{font-size:var(--fs-body);font-weight:700;color:var(--color-dark);display:flex;align-items:center;gap:6px;}
.acard-id .an{font-size:var(--fs-caption);color:var(--color-body);}
.acard-badges{display:flex;gap:5px;flex-wrap:wrap;}
.acard-info{font-size:var(--fs-caption);color:var(--color-body);line-height:1.7;}
.acard-info b{color:var(--color-dark);font-weight:600;}
.acard-media{display:flex;gap:var(--space-xs);flex-wrap:wrap;align-items:flex-start;}
.acard-media video{width:100%;border-radius:var(--radius-input);background:#000;}
.acard-foot{display:flex;flex-direction:column;gap:var(--space-xs);border-top:1px solid var(--color-border);padding-top:var(--space-sm);margin-top:auto;}
.card + .card{margin-top:var(--space-md);}
@media(max-width:768px){.wrap{padding:var(--space-sm);}}
@media(max-width:640px){.style-item{flex-direction:column;}.acards{grid-template-columns:1fr;}}
</style>
<link rel="stylesheet" href="<?= erAsset('assets/css/proof.css') ?>">
</head>
<body class="staff-page">
<!-- Staff bar: brand on one side; language, dark mode and Log out in the corner, apart from the tools (like the site menu) -->
<header class="adm-bar">
  <a class="adm-brand" href="admin.php" aria-label="ERTSSAM admin · إدارة ارتسام"><svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><g style="fill:var(--color-primary)"><path d="M11 1A10 10 0 0 0 1 11h10z"/><path d="M13 1v10h10A10 10 0 0 0 13 1z"/><path d="M1 13a10 10 0 0 0 10 10V13z"/><path d="M13 13v10a10 10 0 0 0 10-10z"/></g></svg><span class="adm-word">ERTSSAM</span> <span class="adm-brand-sub"><?= erBi('Admin', 'الإدارة') ?></span></a>
  <div class="adm-corner">
    <?php erCornerControls('tglLang()'); ?>
    <?php if ($isAdmin): ?><span class="adm-sep" aria-hidden="true"></span><a class="btn btn-primary btn-sm" href="owner.php"><?= erBi('Owner dashboard', 'لوحة المالك') ?></a><a class="btn btn-secondary btn-sm" href="admin.php?logout=1"><?= erBi('Log out', 'تسجيل الخروج') ?></a><?php endif; ?>
  </div>
</header>
<div class="wrap">
<?php if ($isAdmin) { require_once __DIR__ . '/identity_lib.php'; echo erIdKeyAlertHtml(); } ?>
<?php if (!$isAdmin): ?>

  <?php /* after signing in, open the page an alert email pointed to (admin.php?person=N or admin.php#pending) */ ?>
  <form class="card login-card" method="post" action="admin.php<?= isset($_GET['person']) ? '?person=' . (int) $_GET['person'] : '' ?>"
        onsubmit="if (/^#[a-z]+$/.test(location.hash)) this.action += location.hash;">
    <h1>Admin Login</h1>
    <?php if ($loginError): ?><div class="err"><?= e($loginError) ?></div><?php endif; ?>
    <?= csrfField() ?>
    <div class="field"><label for="admin_pass">Password</label>
    <input type="password" id="admin_pass" name="admin_pass" required autofocus></div>
    <button class="btn btn-primary btn-block" type="submit">Sign In</button>
  </form>

<?php else: ?>

  <div class="dash role-admin">
  <div class="top">
    <div>
      <h1>Admin Dashboard</h1>
      <div class="sub">Manage artists, collectors, artworks and requests</div>
    </div>
  </div>
  <p class="adm-sec"><?= erBi('Today', 'اليوم') ?></p>
  <div class="stat-grid today-grid">
    <a class="stat-card" href="#stats" onclick="showTab('stats');return false;"><span class="stat-num"><?= (int) $today['visitors'] ?></span><span class="stat-lbl"><?= erBi('Visitors', 'الزوار') ?></span></a>
    <a class="stat-card" href="#artists" onclick="showTab('artists');return false;"><span class="stat-num"><?= (int) $today['signups'] ?></span><span class="stat-lbl"><?= erBi('New sign-ups', 'تسجيلات جديدة') ?></span></a>
    <a class="stat-card" href="#inquiries" onclick="showTab('inquiries');return false;"><span class="stat-num"><?= (int) $today['interest'] ?></span><span class="stat-lbl"><?= erBi('“I’m interested” requests', 'طلبات «أنا مهتم»') ?></span></a>
    <a class="stat-card stat-wait<?= $waitTotal ? ' has' : '' ?>" href="#pending" onclick="showTab('pending');return false;"><span class="stat-num"><?= (int) $waitTotal ?></span><span class="stat-lbl"><?= erBi('Waiting for my approval', 'بانتظار موافقتي') ?></span></a>
  </div>
  <p class="adm-sec"><?= erBi('All time', 'منذ البداية') ?></p>
  <div class="stat-grid ov-grid ov-small">
    <div class="stat-card"><span class="stat-num"><?= (int) $overview['artists'] ?></span><span class="stat-lbl"><?= erBi('Artists', 'الفنانون') ?></span></div>
    <div class="stat-card"><span class="stat-num"><?= (int) $overview['buyers'] ?></span><span class="stat-lbl"><?= erBi('Collectors', 'المقتنون') ?></span></div>
    <div class="stat-card"><span class="stat-num"><?= (int) $overview['artworks'] ?></span><span class="stat-lbl"><?= erBi('Artworks (' . (int) $overview['in_gallery'] . ' in the Gallery)', 'الأعمال (' . (int) $overview['in_gallery'] . ' في المعرض)') ?></span></div>
    <div class="stat-card"><span class="stat-num"><?= (int) $overview['inquiries'] ?></span><span class="stat-lbl"><?= erBi('Interest requests (' . (int) $overview['new_inq'] . ' new)', 'طلبات الاهتمام (' . (int) $overview['new_inq'] . ' جديد)') ?></span></div>
    <div class="stat-card"><span class="stat-num"><?= (int) $overview['week'] ?></span><span class="stat-lbl"><?= erBi('New sign-ups this week', 'تسجيلات هذا الأسبوع') ?></span></div>
    <?php if ($photoChanges): ?><a class="stat-card" href="#photos" onclick="showTab('photos',document.querySelector('.tab-btn[data-tab=photos]'));return false;" style="text-decoration:none"><span class="stat-num"><?= count($photoChanges) ?></span><span class="stat-lbl"><?= erBi('Photo changed, needs a look', 'صورة تغيّرت، تحتاج نظرة') ?></span></a><?php endif; ?>
    <div class="stat-card"><span class="stat-num"><span class="online-dot on" aria-hidden="true"></span> <?= (int) $onlineCount ?></span><span class="stat-lbl">Online Now</span></div>
  </div>
  </div>

  <?php if (!empty($_SESSION['admin_err'])): ?>
    <div class="alert alert-error">
      <strong>⚠ Could not save</strong> <?= e($_SESSION['admin_err']) ?>
      <div class="mini" style="margin-top:6px;">If this mentions a missing table, run <code>discover_setup.sql</code> in phpMyAdmin</div>
    </div>
    <?php unset($_SESSION['admin_err']); ?>
  <?php elseif (isset($_GET['ok'])): ?>
    <div class="alert alert-ok"><strong>✓ Saved</strong></div>
  <?php endif; ?>

  <!-- TABS (owner, 9 Nov 2026): Waiting for approval first, then grouped -->
  <?php require_once __DIR__ . '/auction_lib.php'; $auOn = function_exists('erAuctionsPageOn') && erAuctionsPageOn(); $auList = erAuctionList();
        $giftsOn = function_exists('erGiftsPageOn') && erGiftsPageOn(); $commOn = function_exists('erCommissionsPageOn') && erCommissionsPageOn(); ?>
  <div class="tabs adm-main" role="tablist">
    <button class="tab tab-btn active" data-tab="pending" onclick="showTab('pending')"><?= erBi('Waiting for approval', 'بانتظار الموافقة') ?> <span class="pill count<?= $waitTotal ? ' hot' : '' ?>"><?= (int) $waitTotal ?></span></button>
    <button class="tab tab-btn" data-tab="g-people" onclick="showTab('artists')"><?= erBi('Artists', 'الفنانون') ?></button>
    <button class="tab tab-btn" data-tab="g-art" onclick="showTab('artworks')"><?= erBi('Artworks', 'الأعمال') ?><?php if ($photoChanges): ?> <span class="pill count hot"><?= count($photoChanges) ?></span><?php endif; ?></button>
    <button class="tab tab-btn" data-tab="g-req" onclick="showTab('inquiries')"><?= erBi('Requests', 'الطلبات') ?></button>
    <button class="tab tab-btn" data-tab="articles" onclick="showTab('articles')"><?= erBi('Articles', 'المقالات') ?></button>
    <button class="tab tab-btn" data-tab="stats" onclick="showTab('stats')"><?= erBi('Statistics', 'الإحصاءات') ?></button>
    <button class="tab tab-btn" data-tab="settings" onclick="showTab('settings')"><?= erBi('Settings', 'الإعدادات') ?></button>
  </div>
  <div class="adm-sub" data-group="g-people">
    <button class="sub-btn" data-tab="artists" onclick="showTab('artists')"><?= erBi('Artists', 'الفنانون') ?> <span class="pill count"><?= count($artists) ?></span></button>
    <button class="sub-btn" data-tab="collectors" onclick="showTab('collectors')"><?= erBi('Collectors', 'المقتنون') ?> <span class="pill count"><?= count($collectors) ?></span></button>
  </div>
  <div class="adm-sub" data-group="g-art">
    <button class="sub-btn" data-tab="artworks" onclick="showTab('artworks')"><?= erBi('All artworks', 'كل الأعمال') ?> <span class="pill count"><?= count($allArt) ?></span></button>
    <?php if (ER_PHOTO_CHANGES_ON): ?><button class="sub-btn" data-tab="photos" onclick="showTab('photos')"><?= erBi('Photo changes', 'تغيير الصور') ?> <span class="pill count"><?= count($photoChanges) ?></span></button><?php endif; ?>
    <button class="sub-btn" data-tab="certs" onclick="showTab('certs')"><?= erBi('Certificates', 'الشهادات') ?> <span class="pill count"><?= count($allCerts) ?></span></button>
  </div>
  <div class="adm-sub" data-group="g-req">
    <button class="sub-btn" data-tab="inquiries" onclick="showTab('inquiries')"><?= erBi('“I’m interested”', '«أنا مهتم»') ?> <span class="pill count"><?= count($inquiries) ?></span></button>
    <?php if ($auOn): ?><button class="sub-btn" data-tab="auctions" onclick="showTab('auctions')"><?= erBi('Auctions', 'المزاد') ?> <span class="pill count"><?= count($auList) ?></span></button><?php endif; ?>
    <?php if ($giftsOn): ?><a class="sub-btn" href="admin_gifts.php"><?= erBi('Gifts', 'الهدايا') ?></a><?php endif; ?>
    <?php if ($commOn): ?><a class="sub-btn" href="admin_commissions.php"><?= erBi('Commissions', 'الأعمال الخاصة') ?></a><?php endif; ?>
  </div>

  <!-- ===== TAB: ARTICLES (links to the team tools) ===== -->
  <div class="tab-panel" id="tab-articles">
    <div class="adm-cards">
      <a class="card card-hover" href="admin_articles.php"><b><?= erBi('Articles & events', 'المقالات والملتقيات') ?></b><span><?= erBi('Write and publish Art Events and Art Education', 'اكتب وانشر الملتقيات والتثقيف الفني') ?></span></a>
      <a class="card card-hover" href="admin_gallery.php"><b><?= erBi('Gallery', 'المعرض') ?></b><span><?= erBi('Collections, Artist of the week, verified artists', 'المجموعات، فنان الأسبوع، الفنانون الموثّقون') ?></span></a>
      <a class="card card-hover" href="admin_institutes.php"><b><?= erBi('Institutes', 'المعاهد') ?></b><span><?= erBi('Art institutes and their courses', 'المعاهد الفنية ودوراتها') ?></span></a>
      <a class="card card-hover" href="admin_art_map.php"><b><?= erBi('Art Map', 'خريطة الفن') ?></b><span><?= erBi('Museums and art galleries: drafts and published', 'المتاحف والمعارض الفنية: المسودات والمنشور') ?></span></a>
      <a class="card card-hover" href="admin_bookings.php"><b><?= erBi('Courses and tickets', 'الدورات والتذاكر') ?></b><span><?= erBi('Institutes, courses, registrations, partner museums, tickets and payouts (hidden from visitors until switched on)', 'المعاهد والدورات والتسجيلات والمتاحف الشريكة والتذاكر والمستحقات (مخفية عن الزوار حتى التفعيل)') ?></span></a>
    </div>
  </div>

  <!-- ===== TAB: STATISTICS (visitor countries and cities, geo_lib.php) ===== -->
  <div class="tab-panel" id="tab-stats">
    <?php $hasGeo = erGeoReady(); ?>
    <div class="stat-range" role="group" aria-label="Period · المدة">
      <button class="sub-btn on" data-days="1" onclick="statRange(1,this)"><?= erBi('Today', 'اليوم') ?></button>
      <button class="sub-btn" data-days="7" onclick="statRange(7,this)"><?= erBi('Last 7 days', 'آخر 7 أيام') ?></button>
      <button class="sub-btn" data-days="30" onclick="statRange(30,this)"><?= erBi('Last 30 days', 'آخر 30 يوما') ?></button>
    </div>
    <?php if (!erHasTable('visitor_stats')): ?>
      <p class="mini"><?= erBi('Statistics start once the visitor_stats table is added (visitor_stats.sql)', 'تبدأ الإحصاءات بعد إضافة جدول visitor_stats') ?></p>
    <?php elseif (!$hasGeo): ?>
      <p class="mini"><?= erBi('The location file is being downloaded. Visits are counted already; cities show once it is ready.', 'يجري تنزيل ملف المواقع. الزيارات تُحسب الآن، وتظهر المدن عند جاهزيته.') ?></p>
    <?php endif; ?>
    <?php foreach ([1, 7, 30] as $d): $gs = $geo[$d] ?? ['total' => 0, 'countries' => [], 'cities' => []]; ?>
    <div class="stat-block" data-days="<?= $d ?>"<?= $d === 1 ? '' : ' hidden' ?>>
      <p class="stat-total"><strong><?= (int) $gs['total'] ?></strong> <?= erBi('visitors', 'زائر') ?></p>
      <div class="stat-cols">
        <div class="card"><h3><?= erBi('Top cities', 'أكثر المدن') ?></h3>
          <?php if (!$gs['cities']): ?><p class="mini"><?= erBi('No visits yet in this period', 'لا زيارات بعد في هذه المدة') ?></p><?php else: $max = max(1, (int) $gs['cities'][0]['v']); ?>
          <ol class="bars"><?php foreach (array_slice($gs['cities'], 0, 10) as $c): ?>
            <li><span class="b-name"><?= erBi((string) $c['city'], erCityName((string) $c['city'], true)) ?> <span class="mini">· <?= erBi(erCountryName($c['country'], false), erCountryName($c['country'], true)) ?></span></span><span class="b-bar"><i style="width:<?= round(100 * $c['v'] / $max) ?>%"></i></span><span class="b-n"><?= (int) $c['v'] ?></span></li>
          <?php endforeach; ?></ol><?php endif; ?>
        </div>
        <div class="card"><h3><?= erBi('By country', 'حسب الدولة') ?></h3>
          <?php if (!$gs['countries']): ?><p class="mini"><?= erBi('No visits yet in this period', 'لا زيارات بعد في هذه المدة') ?></p><?php else: ?>
          <table class="table"><tbody><?php foreach ($gs['countries'] as $c): ?>
            <tr><td><?= erBi(erCountryName($c['country'], false), erCountryName($c['country'], true)) ?></td><td class="num"><?= (int) $c['v'] ?></td></tr>
          <?php endforeach; ?></tbody></table><?php endif; ?>
        </div>
        <div class="card"><h3><?= erBi('By city', 'حسب المدينة') ?></h3>
          <?php if (!$gs['cities']): ?><p class="mini"><?= erBi('No visits yet in this period', 'لا زيارات بعد في هذه المدة') ?></p><?php else: ?>
          <table class="table"><tbody><?php foreach ($gs['cities'] as $c): ?>
            <tr><td><?= erBi((string) $c['city'], erCityName((string) $c['city'], true)) ?> <span class="mini">· <?= erBi(erCountryName($c['country'], false), erCountryName($c['country'], true)) ?></span></td><td class="num"><?= (int) $c['v'] ?></td></tr>
          <?php endforeach; ?></tbody></table><?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <p class="mini"><?= erBi('One visit = one browser on one day. Robots and your own Admin browser are not counted. Only the country, city and date are kept, never the internet address.', 'الزيارة = متصفح واحد في يوم واحد. لا تُحسب الروبوتات ولا متصفح الإدارة الخاص بك. نحفظ الدولة والمدينة والتاريخ فقط، ولا نحفظ عنوان الإنترنت.') ?>
      <?= erBi('Location data: ', 'بيانات المواقع: ') ?><a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a> (CC BY 4.0)</p>
  </div>

  <!-- ===== TAB: SETTINGS (links) ===== -->
  <div class="tab-panel" id="tab-settings">
    <div class="adm-cards">
      <a class="card card-hover" href="admin.php?settings=1"><b><?= erBi('Site settings', 'إعدادات الموقع') ?></b><span><?= erBi('Show or hide parts of the site, Bashro, payments, signature', 'إظهار أو إخفاء أجزاء الموقع، بشرو، الدفع، التوقيع') ?></span></a>
      <a class="card card-hover" href="admin.php?photo_check=1"><b><?= erBi('Photo check', 'فحص الصور') ?></b><span><?= erBi('Are artwork photos and their small copies working?', 'هل تعمل صور الأعمال ونسخها الصغيرة؟') ?></span></a>
      <a class="card card-hover" href="admin.php?mail_check=1"><b><?= erBi('Email check', 'فحص البريد') ?></b><span><?= erBi('Send a test email and see the answer', 'أرسل بريدا تجريبيا واطّلع على الرد') ?></span></a>
      <a class="card card-hover" href="admin.php?error_log=1"><b><?= erBi('Error log', 'سجل الأخطاء') ?></b><span><?= erBi('The newest errors on the server', 'أحدث الأخطاء على الخادم') ?></span></a>
    </div>
  </div>

  <!-- ===== TAB: ARTISTS ===== -->
  <div class="tab-panel" id="tab-artists">
  <div class="card">
    <div class="field adm-search"><label for="s-artists"><?= erBi('Search artists (name, email, phone, city)', 'ابحث عن فنان (الاسم، البريد، الهاتف، المدينة)') ?></label>
      <input id="s-artists" type="search" data-search=".acard" autocomplete="off"></div>
    <?php if (!$artists): ?>
      <div class="empty">No artist accounts yet</div>
    <?php else: ?>
      <div class="acards">
      <?php foreach ($artists as $a): $on = isOnline($a['last_active'] ?? null); $pics = $portfolio[(int)$a['id']] ?? []; ?>
        <div class="acard">
          <div class="acard-head">
            <?php if (!empty($a['profile_picture'])): ?>
              <a href="<?= e($a['profile_picture']) ?>" target="_blank"><span class="acard-photo" style="background-image:url('<?= e($a['profile_picture']) ?>');"></span></a>
            <?php else: ?>
              <span class="acard-photo"><?= e(mb_strtoupper(mb_substr(erRealName($a['full_name_en']) ?: 'A',0,1))) ?></span>
            <?php endif; ?>
            <div class="acard-id">
              <div class="nm"><span class="online-dot <?= $on ? 'on' : '' ?>" title="<?= $on ? 'Online' : 'Offline' ?>"></span><?= e(erRealName($a['full_name_en']) ?: (erRealName($a['artist_name']) ?: '—')) ?></div>
              <?php if (erRealName($a['artist_name']) !== ''): ?><div class="an"><?= e($a['artist_name']) ?></div><?php endif; ?>
              <?php if (erRealName($a['full_name_ar']) !== ''): ?><div class="an" dir="rtl"><?= e($a['full_name_ar']) ?></div><?php endif; ?>
            </div>
            <a class="btn btn-secondary btn-sm acard-view" href="admin.php?person=<?= (int) $a['id'] ?>"><?= erBi('View works & activity', 'الأعمال والنشاط') ?></a>
          </div>
          <span class="adm-hay" hidden><?= e(mb_strtolower(implode(' ', [$a['full_name_en'], $a['full_name_ar'], $a['artist_name'], $a['email'], $a['phone'], $a['city']]))) ?></span>

          <div class="acard-badges">
            <span class="pill <?= $a['is_verified'] ? 'on' : 'off' ?>"><?= $a['is_verified'] ? 'Verified' : 'Unverified' ?></span>
            <span class="pill <?= $a['is_approved'] ? 'on' : 'off' ?>"><?= $a['is_approved'] ? 'Approved' : 'Pending' ?></span>
            <?php if ((int)$a['is_banned'] === 1): ?><span class="pill ban">Banned</span><?php else: ?><span class="pill on">Active</span><?php endif; ?>
          </div>

          <div class="acard-info">
            <div>✉️ <?= e($a['email']) ?></div>
            <div dir="ltr">📞 <?= e($a['phone'] ?: '—') ?></div>
            <div>📍 <?= e($a['city'] ?: '—') ?></div>
            <div><b><?= erBi('Joined:', 'انضم:') ?></b> <?= e($a['created_at'] ? date('Y-m-d', strtotime($a['created_at'])) : '—') ?> · <b><?= erBi('Last sign-in:', 'آخر دخول:') ?></b> <?= e(fmtDateTime($a['last_login_at'] ?? null)) ?></div>
          </div>

          <div class="acard-media">
            <?php if ($pics): ?>
              <div class="port-thumbs" style="max-width:none;">
                <?php foreach ($pics as $pu): ?><a href="<?= e($pu) ?>" target="_blank"><img src="<?= e($pu) ?>" alt=""></a><?php endforeach; ?>
              </div>
            <?php else: ?><span class="no-media">No portfolio</span><?php endif; ?>
          </div>
          <?php if (!empty($a['art_video'])): ?>
            <video src="<?= e($a['art_video']) ?>" controls preload="metadata"></video>
          <?php else: ?><span class="no-media">No video</span><?php endif; ?>

          <div class="acard-foot">
            <div class="acts">
              <?php if (!$a['is_approved']): ?>
                <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-accent btn-sm" name="action" value="approve">Approve</button></form>
              <?php else: ?>
                <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-ghost btn-sm" name="action" value="unapprove">Unapprove</button></form>
              <?php endif; ?>
              <?php if ((int)$a['is_banned'] === 1): ?>
                <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="back" value="artists"><input type="hidden" name="user_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-ghost btn-sm" name="action" value="unban"><?= erBi('Lift suspension', 'إلغاء الإيقاف') ?></button></form>
              <?php else: ?>
                <form method="post" action="admin.php" onsubmit="return confirm('Suspend this account? Their works leave the Gallery until you lift it.');"><?= csrfField() ?><input type="hidden" name="back" value="artists"><input type="hidden" name="user_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-danger btn-sm" name="action" value="ban"><?= erBi('Suspend', 'إيقاف') ?></button></form>
              <?php endif; ?>
            </div>
            <form method="post" action="admin.php" class="role-form"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int)$a['id'] ?>">
              <select class="role-select" name="role">
                <?php foreach (['collector','artist','sub_admin'] as $r): ?><option value="<?= $r ?>" <?= ($a['role']??'')===$r?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$r)) ?></option><?php endforeach; ?>
              </select>
              <button class="btn btn-ghost btn-sm" name="action" value="set_role">Set Role</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  </div>

  <!-- ===== TAB: COLLECTORS ===== -->
  <div class="tab-panel" id="tab-collectors">
  <div class="card">
    <div class="field adm-search"><label for="s-buyers"><?= erBi('Search collectors (name, email, phone, city)', 'ابحث عن مقتن (الاسم، البريد، الهاتف، المدينة)') ?></label>
      <input id="s-buyers" type="search" data-search="#tab-collectors tbody tr" autocomplete="off"></div>
    <?php if (!$collectors): ?>
      <div class="empty">No collector accounts yet</div>
    <?php else: ?>
      <div style="overflow-x:auto;">
      <table class="table">
        <thead>
          <tr><th>Name</th><th>Email</th><th>Phone</th><th>City</th><th>Dates</th><th>Verified</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($collectors as $c): $on = isOnline($c['last_active'] ?? null); ?>
          <tr>
            <td>
              <strong><span class="online-dot <?= $on ? 'on' : '' ?>" title="<?= $on ? 'Online' : 'Offline' ?>"></span><?= e(erRealName($c['full_name_en']) ?: '—') ?></strong>
              <?php if (erRealName($c['full_name_ar']) !== ''): ?><div class="name-ar" dir="rtl"><?= e($c['full_name_ar']) ?></div><?php endif; ?>
            </td>
            <td><?= e($c['email']) ?></td>
            <td dir="ltr"><?= e($c['phone'] ?: '—') ?></td>
            <td><?= e($c['city'] ?: '—') ?></td>
            <td>
              <div class="mini"><?= erBi('Joined:', 'انضم:') ?> <?= e($c['created_at'] ? date('Y-m-d', strtotime($c['created_at'])) : '—') ?></div>
              <div class="mini">Login: <?= e(fmtDateTime($c['last_login_at'] ?? null)) ?></div>
            </td>
            <td><span class="pill <?= $c['is_verified'] ? 'on' : 'off' ?>"><?= $c['is_verified'] ? 'Verified' : 'Unverified' ?></span></td>
            <td><?php if ((int)$c['is_banned'] === 1): ?><span class="pill ban">Banned</span><?php else: ?><span class="pill on">Active</span><?php endif; ?></td>
            <td>
              <div class="acts">
                <a class="btn btn-secondary btn-sm" href="admin.php?person=<?= (int) $c['id'] ?>"><?= erBi('View requests & favorites', 'الطلبات والمفضلة') ?></a>
                <?php if ((int)$c['is_banned'] === 1): ?>
                  <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="back" value="collectors"><input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-ghost btn-sm" name="action" value="unban"><?= erBi('Lift suspension', 'إلغاء الإيقاف') ?></button></form>
                <?php else: ?>
                  <form method="post" action="admin.php" onsubmit="return confirm('Suspend this account?');"><?= csrfField() ?><input type="hidden" name="back" value="collectors"><input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-danger btn-sm" name="action" value="ban"><?= erBi('Suspend', 'إيقاف') ?></button></form>
                <?php endif; ?>
              </div>
              <form method="post" action="admin.php" class="role-form"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                <select class="role-select" name="role">
                  <?php foreach (['collector','artist','sub_admin'] as $r): ?><option value="<?= $r ?>" <?= ($c['role']??'')===$r?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$r)) ?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-ghost btn-sm" name="action" value="set_role">Set</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
  </div>

  <!-- ===== TAB: INQUIRIES ("I'm Interested" from the Gallery) ===== -->
  <div class="tab-panel" id="tab-inquiries">
  <div class="card">
    <?php if (!$inquiries): ?>
      <div class="empty">No inquiries yet. They appear here when a visitor presses "I'm Interested" in the Gallery.</div>
    <?php else: ?>
      <div style="overflow-x:auto;">
      <table class="table">
        <thead>
          <tr><th>Date</th><th>Artwork</th><th>Artist</th><th>Collector</th><th>Phone</th><th>Email</th><th><?= erBi('Status & private note', 'الحالة وملاحظة خاصة') ?></th></tr>
        </thead>
        <tbody>
        <?php foreach ($inquiries as $q): ?>
          <tr>
            <td class="mini"><?= e(fmtDateTime($q['created_at'] ?? null)) ?></td>
            <td>
              <?php if ($q['title_en'] !== null): ?>
                <strong><?= e($q['title_en']) ?></strong>
                <?php if (!empty($q['title_ar'])): ?><div class="name-ar" dir="rtl"><?= e($q['title_ar']) ?></div><?php endif; ?>
                <div class="mini">#<?= (int) $q['artwork_id'] ?></div>
              <?php else: ?>
                <span class="mini"><?= erBi('Deleted artwork', 'عمل محذوف') ?> #<?= (int) $q['artwork_id'] ?></span>
              <?php endif; ?>
            </td>
            <td><?php if (!empty($q['artist_id'])): ?><a href="admin.php?person=<?= (int) $q['artist_id'] ?>"><?= e($q['artist_en']) ?></a><?php else: ?><?= e($q['artist_en']) ?><?php endif; ?></td>
            <td><strong><?= e($q['buyer_name']) ?></strong><?php if (!empty($q['buyer_id'])): ?><div class="mini"><a href="admin.php?person=<?= (int) $q['buyer_id'] ?>"><?= erBi('Collector account', 'حساب المقتني') ?></a></div><?php else: ?><div class="mini"><?= erBi('Guest', 'زائر') ?></div><?php endif; ?></td>
            <td dir="ltr"><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $q['buyer_phone'])) ?>"><?= e($q['buyer_phone']) ?></a></td>
            <td><a href="mailto:<?= e($q['buyer_email']) ?>"><?= e($q['buyer_email']) ?></a></td>
            <td class="inq-edit"><?php if (isset($q['status'])): ?>
              <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="inquiry_id" value="<?= (int) $q['id'] ?>">
                <select name="status" aria-label="Status"><?php foreach (ER_INQUIRY_STATUS as $sk => $sl): ?><option value="<?= $sk ?>"<?= $q['status'] === $sk ? ' selected' : '' ?>><?= e($sl[0] . ' · ' . $sl[1]) ?></option><?php endforeach; ?></select>
                <textarea name="admin_notes" rows="2" maxlength="4000" aria-label="Private note" placeholder="Private note · ملاحظة خاصة"><?= e((string) ($q['admin_notes'] ?? '')) ?></textarea>
                <button class="btn btn-dark btn-sm" name="action" value="inquiry_update"><?= erBi('Save', 'حفظ') ?></button>
              </form><?php endif; ?>
              <form method="post" action="admin.php" onsubmit="return confirm(document.documentElement.lang === 'ar' ? 'هل أنت متأكد؟ سيُحذف هذا الطلب نهائيا.' : 'Are you sure? This request will be deleted for good.');"><?= csrfField() ?><input type="hidden" name="inquiry_id" value="<?= (int) $q['id'] ?>">
                <button class="btn btn-danger btn-sm" name="action" value="delete_inquiry"><?= erBi('Delete', 'حذف') ?></button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
  </div>

  <!-- ===== TAB: PENDING ARTWORKS ===== -->
  <div class="tab-panel active" id="tab-pending">
  <div class="card" id="pending">
    <div class="sec-head">
      <div class="sub" style="margin:0;"><?= erBi('Everything here waits for you before visitors see it. Until you approve, visitors see the approved version, or nothing if it is new. The artist gets an email either way.', 'كل ما هنا ينتظر موافقتك قبل أن يراه الزوار. حتى توافق، يرى الزوار النسخة المعتمدة، أو لا شيء إن كان جديدا. يصل الفنانَ بريد في الحالتين.') ?></div>
    </div>
    <?php if (!erApprovalsReady()): ?>
      <div class="mini wc-note"><?= erBi('Changes to live artworks, profiles and articles are not held yet: the database update for approvals has not been run', 'التعديلات على الأعمال المعروضة والملفات والمقالات لا تُحجز بعد: لم يُشغَّل تحديث قاعدة البيانات الخاص بالموافقات') ?></div>
    <?php endif; ?>
    <?php if ($waitTotal === 0): ?>
      <div class="empty"><?= erBi('Nothing waiting. All caught up.', 'لا شيء بانتظارك. كل شيء محدّث.') ?></div>
    <?php endif; ?>

    <?php if ($teamDrafts): $ATYPE = ['event' => ['Art Event', 'ملتقى فني'], 'artist_spotlight' => ['Artist Spotlight', 'أضواء على فنان'], 'art_education' => ['Art Education', 'تثقيف فني']]; ?>
    <h3 class="wc-h"><?= erBi('Article drafts from the ERTSSAM team', 'مسودات مقالات من فريق ارتسام') ?> <span class="pill count"><?= count($teamDrafts) ?></span></h3>
    <p class="mini"><?= erBi('Read each one with Preview. Publish puts it on the site; Edit lets you change it first. Nothing is public until you publish.', 'اقرأ كل مقال عبر «معاينة». «انشر» يضعه في الموقع، و«تعديل» يتيح لك تغييره أولا. لا يظهر شيء للزوار قبل النشر.') ?></p>
    <div class="wc-list">
      <?php foreach ($teamDrafts as $td): $tt = $ATYPE[$td['type']] ?? [$td['type'], $td['type']]; ?>
      <div class="wc-item" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
        <div><strong><?= erTitleStack((string) $td['title_en'], (string) $td['title_ar']) ?></strong><div class="mini"><?= erBi($tt[0], $tt[1]) ?> · <?= erBi('Draft', 'مسودة') ?></div></div>
        <div class="acts" style="display:flex;flex-wrap:wrap;gap:6px">
          <a class="btn btn-ghost btn-sm" href="article.php?slug=<?= e(rawurlencode((string) $td['slug'])) ?>&amp;preview=1" target="_blank" rel="noopener"><?= erBi('Preview', 'معاينة') ?></a>
          <a class="btn btn-secondary btn-sm" href="admin_articles.php?edit=<?= (int) $td['id'] ?>"><?= erBi('Edit', 'تعديل') ?></a>
          <form method="post" action="admin.php" onsubmit="return confirm(document.documentElement.dir==='rtl'?'نشر هذا المقال في الموقع؟':'Publish this article on the site?');"><?= csrfField() ?><input type="hidden" name="article_id" value="<?= (int) $td['id'] ?>"><button class="btn btn-accent btn-sm" name="action" value="publish_team_article"><?= erBi('Publish', 'انشر') ?></button></form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($mapClaims): ?>
    <h3 class="wc-h"><?= erBi('Art Map: "Is this your place?" messages', 'وجهات الفن: رسائل «هل هذا مكانك؟»') ?> <span class="pill count"><?= (int) $mapClaims ?></span></h3>
    <p class="mini"><?= erBi('Photos and corrections sent by museums, galleries and institutes. Nothing shows until you approve.', 'صور وتصحيحات أرسلتها المتاحف والمعارض والمعاهد. لا يظهر شيء حتى توافق.') ?></p>
    <div class="wc-list"><div class="wc-item" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
      <div><strong><?= erBi($mapClaims . ' waiting', $mapClaims . ' بانتظارك') ?></strong></div>
      <a class="btn btn-accent btn-sm" href="admin_art_map.php#claims"><?= erBi('Review them', 'راجعها') ?></a>
    </div></div>
    <?php endif; ?>

    <?php if ($bankWait): ?>
    <h3 class="wc-h" id="bank"><?= erBi('Bank details for payouts waiting for your approval', 'بيانات بنكية للمستحقات بانتظار موافقتك') ?> <span class="pill count"><?= count($bankWait) ?></span></h3>
    <p class="mini"><?= erBi('Payouts go only to approved details. The full IBAN opens on its own page for you only, and every opening is recorded. Check that the holder name matches the identity name', 'لا تُحوَّل المستحقات إلا إلى البيانات المعتمدة. يُفتح رقم الآيبان كاملا في صفحة خاصة لك وحدك، ويُسجَّل كل اطلاع. تأكد من أن اسم صاحب الحساب يطابق اسم الهوية') ?></p>
    <div class="wc-list"><?php foreach ($bankWait as $bw): $was = erBankApproved((int) $bw['user_id']); $idNames = erBankIdentityNames((int) $bw['user_id'], (string) $bw['role']); ?>
      <div class="wc-item" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
        <div><strong dir="auto"><?= e((string) ($bw['full_name_en'] ?: $bw['full_name_ar'] ?: $bw['email'])) ?></strong> <span class="pill"><?= $bw['role'] === 'institute' ? erBi('Institute', 'معهد') : erBi('Artist', 'فنان') ?></span><br>
          <span class="mini"><?= erBi('Holder: ', 'صاحب الحساب: ') ?><b dir="auto"><?= e((string) $bw['holder_name']) ?></b> · <?= erBi('Bank: ', 'البنك: ') ?><span dir="auto"><?= e((string) $bw['bank_name']) ?></span> · IBAN <span dir="ltr"><?= erBankMasked($bw) ?></span>
            · <a href="<?= e(erBankViewUrl((int) $bw['id'])) ?>" target="_blank" rel="noopener"><?= erBi('Show the full IBAN', 'اعرض رقم الآيبان كاملا') ?></a></span><br>
          <span class="mini"><?= erBi('Identity name: ', 'اسم الهوية: ') ?><span dir="auto"><?= e(implode(' · ', $idNames) ?: '—') ?></span><?= $was ? ' · ' . erBi('Replaces ', 'تحل محل ') . '<span dir="ltr">' . erBankMasked($was) . '</span>' : '' ?></span></div>
        <div style="display:flex;flex-wrap:wrap;gap:6px">
          <form method="post" action="bank_admin.php"><?= csrfField() ?><input type="hidden" name="do" value="bank_approve"><input type="hidden" name="id" value="<?= (int) $bw['id'] ?>"><button class="btn btn-accent btn-sm"><?= erBi('Approve', 'موافقة') ?></button></form>
          <form method="post" action="bank_admin.php" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrfField() ?><input type="hidden" name="do" value="bank_refuse"><input type="hidden" name="id" value="<?= (int) $bw['id'] ?>">
            <input name="reason" required maxlength="500" placeholder="<?= e(erIsAr() ? 'سبب الرفض' : 'Reason') ?>" aria-label="<?= e(erIsAr() ? 'سبب الرفض' : 'Reason') ?>" style="max-width:200px"><button class="btn btn-danger btn-sm"><?= erBi('Not approved', 'رفض') ?></button></form>
        </div>
      </div>
    <?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($payWait): ?>
    <h3 class="wc-h" id="payouts"><?= erBi('Artist payouts waiting for your approval', 'دفعات الفنانين بانتظار موافقتك') ?> <span class="pill count"><?= count($payWait) ?></span></h3>
    <p class="mini"><?= erBi('The artist is paid only after you approve. A collector who reports a problem holds the payout (Orders → complaints).', 'لا يُدفع للفنان إلا بعد موافقتك. وإن أبلغ المقتني عن مشكلة تتوقف الدفعة (الطلبات ← الشكاوى).') ?></p>
    <div class="wc-list"><?php foreach ($payWait as $po): ?>
      <div class="wc-item" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
        <div><strong><?= e($po['title']) ?></strong> <span class="mini" dir="ltr"><?= e($po['order_no']) ?></span><br>
          <?php $rc = erOrderReceipt((int) $po['id']); ?>
          <span class="mini"><?= $rc ? erBi('The collector sent "I received the artwork": arrived in good condition', 'أرسل المقتني «استلمت العمل»: وصل بحالة سليمة') : erBi('No receipt from the collector: delivered ' . ER_PAYOUT_ASK_DAYS . ' days ago, no complaint', 'لا تأكيد من المقتني: سُلّم قبل ' . ER_PAYOUT_ASK_DAYS . ' أيام دون شكوى') ?> · <?= erBi('Artist’s share ', 'حصة الفنان ') ?><?= number_format((float) $po['artist_amount'], 2) ?> <?= erBi('SAR', 'ر.س') ?></span>
          <?php if ($rc): ?><div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px"><?php foreach ($rc['photos'] as $ri => $_): ?><a href="<?= e(erReceiptPhotoUrl((int) $po['id'], $ri)) ?>" target="_blank" rel="noopener"><img src="<?= e(erReceiptPhotoUrl((int) $po['id'], $ri)) ?>" alt="<?= e('Photo from the collector · صورة من المقتني') ?>" style="width:96px;height:96px;object-fit:cover;border-radius:8px;border:1px solid var(--color-border)"></a><?php endforeach; ?></div>
            <span class="mini"><?= (int) ($rc['share'] ?? 0) ? erBi('The collector agrees that ERTSSAM may share the photo', 'يوافق المقتني على أن تنشر ارتسام الصورة') : erBi('Private: the collector did not agree to sharing', 'خاصة: لم يوافق المقتني على النشر') ?></span><?php endif; ?></div>
        <form method="post" action="admin_orders.php"><?= csrfField() ?><input type="hidden" name="do" value="released"><input type="hidden" name="id" value="<?= (int) $po['id'] ?>"><input type="hidden" name="note" value="payout approved by the admin">
          <button class="btn btn-accent btn-sm"><?= erBi('Approve the payout', 'اعتمد الدفعة') ?></button></form>
      </div>
    <?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($instWait || isset($_GET['inst_done'])): ?>
    <h3 class="wc-h" id="institutes-waiting"><?= erBi('Art institutes waiting for approval', 'معاهد فنية بانتظار الموافقة') ?> <span class="pill count"><?= count($instWait) ?></span></h3>
    <?php if (($_GET['inst_done'] ?? '') === 'approved'): ?><div class="alert alert-ok" role="status"><?= erBi('Institute approved. They got an email', 'تم اعتماد المعهد، ووصلته رسالة') ?></div>
    <?php elseif (($_GET['inst_done'] ?? '') === 'refused'): ?><div class="alert alert-ok" role="status"><?= erBi('Institute not approved. They got an email with the reason', 'لم يُعتمد المعهد، ووصلته رسالة بالسبب') ?></div><?php endif; ?>
    <div class="wc-list"><?php foreach ($instWait as $iw): $logoOk = (string) $iw['logo_path'] !== '' && erSafeLogo((string) $iw['logo_path']); ?>
      <div class="wc-item">
        <div style="display:flex;gap:12px;align-items:flex-start">
          <?php if ($logoOk): ?><img src="<?= e($iw['logo_path']) ?>" alt="<?= e('Logo of ' . $iw['name_en'] . ' · شعار ' . $iw['name_ar']) ?>" style="width:56px;height:56px;object-fit:contain;border-radius:10px;border:1px solid var(--color-border);background:#fff"><?php endif; ?>
          <div><strong><?= erBi((string) $iw['name_en'], (string) $iw['name_ar']) ?></strong>
            <div class="mini"><?= erBi('Legal name: ', 'الاسم النظامي: ') ?><?= e((string) ($iw['legal_name'] ?? '')) ?> · <?= erBi((string) $iw['city_en'], (string) $iw['city_ar']) ?></div>
            <div class="mini"><?= e((string) (($iw['contact_person'] ?? '') ?: $iw['person'])) ?> · <span dir="ltr"><?= e((string) $iw['email']) ?> · <?= e((string) $iw['contact_phone']) ?></span><?= (int) $iw['is_verified'] ? '' : ' · ' . erBi('email not confirmed yet', 'البريد لم يُؤكد بعد') ?></div>
            <?php if ((string) $iw['description_en'] !== ''): ?><div class="mini"><?= erBi(erExcerpt((string) $iw['description_en'], 240), erExcerpt((string) $iw['description_ar'], 240)) ?></div><?php endif; ?></div>
        </div>
        <?= erInstDocsHtml($iw) ?>
        <?php require_once __DIR__ . '/identity_lib.php'; if (erIdReady() && !empty($iw['user_id'])) echo erIdHtml(erIdForUser((int) $iw['user_id'])); ?>
        <div class="acts">
          <form method="post" action="admin_bookings.php"><?= csrfField() ?><input type="hidden" name="do" value="inst_approve"><input type="hidden" name="back" value="pending"><input type="hidden" name="id" value="<?= (int) $iw['id'] ?>"><button class="btn btn-accent btn-sm"><?= erBi('Approve', 'موافقة') ?></button></form>
          <form method="post" action="admin_bookings.php" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrfField() ?><input type="hidden" name="do" value="inst_reject"><input type="hidden" name="back" value="pending"><input type="hidden" name="id" value="<?= (int) $iw['id'] ?>">
            <input name="reason" maxlength="500" required placeholder="<?= e(erIsAr() ? 'السبب (يصل إلى المعهد)' : 'Reason (sent to the institute)') ?>" aria-label="<?= e(erIsAr() ? 'السبب' : 'Reason') ?>"><button class="btn btn-danger btn-sm"><?= erBi('Not approved', 'عدم الموافقة') ?></button></form>
        </div>
      </div>
    <?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($musWait || isset($_GET['mus_done'])): ?>
    <h3 class="wc-h" id="museums-waiting"><?= erBi('Museums waiting for approval', 'متاحف بانتظار الموافقة') ?> <span class="pill count"><?= count($musWait) ?></span></h3>
    <?php if (($_GET['mus_done'] ?? '') === 'approved'): ?><div class="alert alert-ok" role="status"><?= erBi('Museum approved and linked to its Art Map place. They got an email', 'تم اعتماد المتحف وربطه بمكانه على وجهات، ووصلته رسالة') ?></div>
    <?php elseif (($_GET['mus_done'] ?? '') === 'refused'): ?><div class="alert alert-ok" role="status"><?= erBi('Museum not approved. They got an email with the reason', 'لم يُعتمد المتحف، ووصلته رسالة بالسبب') ?></div>
    <?php elseif (($_GET['mus_done'] ?? '') === 'error'): ?><div class="alert alert-error" role="alert"><?= erBi((string) ($_SESSION['er_mus_err'][0] ?? 'Something went wrong'), (string) ($_SESSION['er_mus_err'][1] ?? 'حدث خطأ')) ?></div><?php unset($_SESSION['er_mus_err']); endif; ?>
    <div class="wc-list"><?php $musChoices = erMuseumPlaceChoices(); foreach ($musWait as $mw): ?>
      <div class="wc-item">
        <div><strong><?= erBi((string) $mw['name_en'], (string) $mw['name_ar']) ?></strong>
          <div class="mini"><?= erBi('Legal name: ', 'الاسم النظامي: ') ?><?= e((string) $mw['legal_name']) ?> · <?= erBi((string) $mw['city_en'], (string) $mw['city_ar']) ?></div>
          <div class="mini"><?= e((string) $mw['contact_person']) ?> · <span dir="ltr"><?= e((string) $mw['email']) ?> · <?= e((string) $mw['phone']) ?></span><?= (int) $mw['is_verified'] ? '' : ' · ' . erBi('email not confirmed yet', 'البريد لم يُؤكد بعد') ?></div></div>
        <?= erMuseumDocsHtml($mw) ?>
        <?php require_once __DIR__ . '/identity_lib.php'; if (erIdReady()) echo erIdHtml(erIdForUser((int) $mw['user_id'])); ?>
        <div class="acts">
          <form method="post" action="admin_bookings.php" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center"><?= csrfField() ?><input type="hidden" name="do" value="mus_approve"><input type="hidden" name="back" value="pending"><input type="hidden" name="id" value="<?= (int) $mw['id'] ?>">
            <label class="mini" for="mw-pl-<?= (int) $mw['id'] ?>"><?= erBi('Link to', 'اربطه بـ') ?></label>
            <select id="mw-pl-<?= (int) $mw['id'] ?>" name="place">
              <?php if (!empty($mw['place_id']) && ($mw['place_en'] ?? '') !== ''): ?><option value="<?= (int) $mw['place_id'] ?>" selected><?= e(erIsAr() ? (($mw['place_ar'] ?? '') ?: $mw['place_en']) : $mw['place_en']) ?> (<?= erIsAr() ? 'اختيارهم' : 'their choice' ?>)</option><?php endif; ?>
              <option value="new"<?= empty($mw['place_id']) ? ' selected' : '' ?>><?= erIsAr() ? 'مكان جديد كمسودة' : 'A new draft place' ?></option>
              <?php foreach ($musChoices as $pc): if ((int) $pc['id'] === (int) ($mw['place_id'] ?? 0)) continue; ?><option value="<?= (int) $pc['id'] ?>"><?= e(erIsAr() ? ($pc['name_ar'] ?: $pc['name_en']) : $pc['name_en']) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-accent btn-sm"><?= erBi('Approve', 'موافقة') ?></button></form>
          <form method="post" action="admin_bookings.php" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrfField() ?><input type="hidden" name="do" value="mus_reject"><input type="hidden" name="back" value="pending"><input type="hidden" name="id" value="<?= (int) $mw['id'] ?>">
            <input name="reason" maxlength="500" required placeholder="<?= e(erIsAr() ? 'السبب (يصل إلى المتحف)' : 'Reason (sent to the museum)') ?>" aria-label="<?= e(erIsAr() ? 'السبب' : 'Reason') ?>"><button class="btn btn-danger btn-sm"><?= erBi('Not approved', 'عدم الموافقة') ?></button></form>
        </div>
      </div>
    <?php endforeach; ?></div>
    <?php endif; ?>

    <?php if ($bookWait): ?>
    <h3 class="wc-h"><?= erBi('Courses waiting for approval', 'دورات بانتظار الموافقة') ?> <span class="pill count"><?= (int) $bookWait ?></span></h3>
    <div class="wc-list"><div class="wc-item" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
      <div><strong><?= erBi($bookWait . ' waiting', $bookWait . ' بانتظارك') ?></strong></div>
      <a class="btn btn-accent btn-sm" href="admin_bookings.php#courses"><?= erBi('Review them', 'راجعها') ?></a>
    </div></div>
    <?php endif; ?>

    <?php /* Artist workshops (owner, 25 Nov 2026): requests and workshops waiting, decided in admin_workshops.php */
    $wsWait = 0; try { if (erHasTable('artist_workshop_requests') && erHasTable('artist_workshops')) $wsWait = (int) getDB()->query("SELECT (SELECT COUNT(*) FROM artist_workshop_requests WHERE status = 'pending') + (SELECT COUNT(*) FROM artist_workshops WHERE status = 'pending')")->fetchColumn(); } catch (Throwable $e) { $wsWait = 0; }
    if ($wsWait): ?>
    <h3 class="wc-h"><?= erBi('Artist workshops waiting for approval', 'ورش الفنانين بانتظار الموافقة') ?> <span class="pill count"><?= $wsWait ?></span></h3>
    <div class="wc-list"><div class="wc-item" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
      <div><strong><?= erBi($wsWait . ' waiting', $wsWait . ' بانتظارك') ?></strong></div>
      <a class="btn btn-accent btn-sm" href="admin_workshops.php"><?= erBi('Review them', 'راجعها') ?></a>
    </div></div>
    <?php endif; ?>

    <?php if ($mapDrafts): ?>
    <h3 class="wc-h"><?= erBi('Art Map drafts: museums and art galleries', 'مسودات خريطة الفن: المتاحف والمعارض الفنية') ?> <span class="pill count"><?= (int) $mapDrafts ?></span></h3>
    <p class="mini"><?= erBi('Places our team found and checked on their official websites. Visitors see each one only after you publish it.', 'أماكن وجدها فريقنا وتحقق منها في مواقعها الرسمية. لا يراها الزوار إلا بعد أن تنشرها.') ?></p>
    <div class="wc-list"><div class="wc-item" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
      <div><strong><?= erBi($mapDrafts . ' places waiting', $mapDrafts . ' مكانا بانتظارك') ?></strong></div>
      <a class="btn btn-accent btn-sm" href="admin_art_map.php"><?= erBi('Open the Art Map tool', 'افتح أداة خريطة الفن') ?></a>
    </div></div>
    <?php endif; ?>

    <?php if ($waitArtists): ?>
    <h3 class="wc-h"><?= erBi('New artist accounts', 'حسابات فنانين جديدة') ?> <span class="pill count"><?= count($waitArtists) ?></span></h3>
    <div class="wc-list">
      <?php foreach ($waitArtists as $wa): $wn = erRealName($wa['artist_name']) ?: (erRealName($wa['full_name_en']) ?: '—'); ?>
        <div class="wc-item">
          <div class="wc-top">
            <div><strong><?= e($wn) ?></strong><?php if (erRealName($wa['full_name_ar'])): ?> · <span dir="rtl"><?= e($wa['full_name_ar']) ?></span><?php endif; ?>
              <div class="mini"><span dir="ltr"><?= e($wa['email']) ?></span><?= $wa['city'] ? ' · ' . e($wa['city']) : '' ?> · <?php [$ce, $ca] = erDateBi($wa['created_at']); ?><?= erBi($ce, $ca) ?> · <?= (int) $wa['is_verified'] ? erBi('Email confirmed', 'البريد مؤكد') : erBi('Email not confirmed', 'البريد غير مؤكد') ?></div></div>
            <a class="btn btn-ghost btn-sm" href="admin.php?person=<?= (int) $wa['id'] ?>"><?= erBi('View', 'عرض') ?></a>
          </div>
          <?php require_once __DIR__ . '/identity_lib.php'; if (erIdReady()) echo erIdHtml(erIdForUser((int) $wa['id'])); ?>
          <div class="acts">
            <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int) $wa['id'] ?>"><button class="btn btn-accent btn-sm" name="action" value="approve_account"><?= erBi('Approve', 'موافقة') ?></button></form>
            <details class="rej-box"><summary class="btn btn-danger btn-sm"><?= erBi('Reject…', 'رفض…') ?></summary>
                <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="user_id" value="<?= (int) $wa['id'] ?>">
                  <div class="field"><label for="ra-<?= (int) $wa['id'] ?>"><?= erBi('Reason (the artist sees it)', 'السبب (يراه الفنان)') ?></label>
                    <textarea id="ra-<?= (int) $wa['id'] ?>" name="reason" required maxlength="500" rows="3"></textarea></div>
                  <button class="btn btn-danger btn-sm" name="action" value="reject_account"><?= erBi('Send to the artist', 'أرسل إلى الفنان') ?></button>
                </form></details>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($waitChanges): ?>
    <h3 class="wc-h"><?= erBi('Changes to live things', 'تعديلات على ما هو ظاهر') ?> <span class="pill count"><?= count($waitChanges) ?></span></h3>
    <div class="wc-list">
      <?php foreach ($waitChanges as $wc): $wt = $wc['target_type']; $cur = $wc['current']; $wid = (int) $wc['id'];
        $kind = ['artwork' => ['Artwork changes', 'تعديلات على عمل'], 'profile' => ['Profile changes', 'تعديلات على ملف فنان'], 'article' => ['Publish an article', 'نشر مقال']][$wt] ?? [$wt, $wt];
        $fromInst = ($wc['asker_role'] ?? '') === 'institute';   /* institutes send articles and profile changes too (owner, 16 Nov 2026) */
        if ($fromInst && $wt === 'profile') $kind = ['Institute profile changes', 'تعديلات على ملف معهد'];
        $fromMus = ($wc['asker_role'] ?? '') === 'museum' && $wt === 'profile' && isset($wc['data']['museum_setup']);   /* a museum's ticket types and dates wait too (owner, 16 Nov 2026) */
        if ($fromMus) { $kind = ['Museum ticket types and dates', 'أنواع تذاكر المتحف وتواريخها']; require_once __DIR__ . '/booking_lib.php'; }
        $fromMusPlace = ($wc['asker_role'] ?? '') === 'museum' && $wt === 'profile' && isset($wc['data']['museum_place']);   /* a museum's Art Map details (owner, 11 Dec 2026) */
        if ($fromMusPlace) { require_once __DIR__ . '/museum_lib.php'; if (!$fromMus) $kind = ['Museum details', 'بيانات المتحف']; } ?>
        <div class="wc-item">
          <div class="wc-top">
            <div><span class="pill off"><?= erBi($kind[0], $kind[1]) ?></span>
              <strong><?php if ($wt === 'artwork'): ?><?= erBi((string) ($cur['title_en'] ?? '—'), (string) (($cur['title_ar'] ?? '') ?: ($cur['title_en'] ?? '—'))) ?><?php elseif ($wt === 'article'): ?><?= erTitleStack((string) ($cur['title_en'] ?? '—'), (string) ($cur['title_ar'] ?? '')) ?><?php else: ?><?= erBi((string) $wc['artist_en'], (string) $wc['artist_ar']) ?><?php endif; ?></strong>
              <div class="mini"><?= erBi('By', 'من') ?> <?= erBi((string) $wc['artist_en'], (string) $wc['artist_ar']) ?> · <?php [$ce, $ca] = erDateBi($wc['created_at'], true); ?><?= erBi($ce, $ca) ?></div></div>
            <?php if ($wt === 'artwork'): ?><a class="btn btn-ghost btn-sm" href="artwork.php?id=<?= (int) $wc['target_id'] ?>" target="_blank" rel="noopener"><?= erBi('See it live', 'شاهده') ?></a>
            <?php elseif ($fromMus): ?><a class="btn btn-ghost btn-sm" href="admin_bookings.php?setup=<?= (int) ($cur['id'] ?? 0) ?>#setup"><?= erBi('View', 'عرض') ?></a>
            <?php elseif ($wt === 'profile' && $fromInst): ?><a class="btn btn-ghost btn-sm" href="admin_bookings.php#institutes"><?= erBi('View', 'عرض') ?></a>
            <?php elseif ($wt === 'profile'): ?><a class="btn btn-ghost btn-sm" href="admin.php?person=<?= (int) $wc['target_id'] ?>"><?= erBi('View', 'عرض') ?></a>
            <?php else: ?><a class="btn btn-ghost btn-sm" href="admin_articles.php?edit=<?= (int) $wc['target_id'] ?>"><?= erBi('Open', 'فتح') ?></a><?php endif; ?>
          </div>
          <?php if ($fromMusPlace): $mpd = (array) $wc['data']['museum_place']; ?>
            <p class="mini"><?= erBi('The museum asks to change its Art Map details. Visitors keep the current ones until you approve.', 'يطلب المتحف تعديل بياناته على وجهات. يبقى الزوار على البيانات الحالية حتى توافق.') ?></p>
            <div class="table-wrap"><table class="table wc-table">
              <thead><tr><th><?= erBi('What', 'ماذا') ?></th><th><?= erBi('Now (visitors see)', 'الآن (يراه الزوار)') ?></th><th><?= erBi('Asked for', 'المطلوب') ?></th></tr></thead><tbody>
              <?php foreach ($mpd as $fk => $fv): if (!isset(ER_MUSEUM_PLACE_WORDS[$fk])) continue; ?>
                <tr><td class="wc-f"><?= erBi(ER_MUSEUM_PLACE_WORDS[$fk][0], ER_MUSEUM_PLACE_WORDS[$fk][1]) ?></td>
                <?php if ($fk === 'photo'): ?><td><span class="wc-lbl"><?= erBi('Now: ', 'الآن: ') ?></span><?= erPlacePhotoBase($cur) !== '' ? erPlacePicture(erPlacePhotoBase($cur), 'Photo now · الصورة الحالية', 160, 100) : '<span class="mini">' . erBi('(none)', '(لا توجد)') . '</span>' ?></td>
                  <td class="wc-new"><span class="wc-lbl"><?= erBi('Asked for: ', 'المطلوب: ') ?></span><a href="museum_doc.php?c=<?= $wid ?>&amp;d=photo" target="_blank" rel="noopener" data-no-prefetch><img src="museum_doc.php?c=<?= $wid ?>&amp;d=photo" alt="New photo · الصورة الجديدة" style="max-width:160px;border-radius:8px"></a></td>
                <?php else: ?><td><span class="wc-lbl"><?= erBi('Now: ', 'الآن: ') ?></span><?= erMuseumPlaceShow($fk, $cur[$fk] ?? null) ?></td><td class="wc-new"><span class="wc-lbl"><?= erBi('Asked for: ', 'المطلوب: ') ?></span><?= erMuseumPlaceShow($fk, $fv) ?></td><?php endif; ?></tr>
              <?php endforeach; ?></tbody></table></div>
          <?php endif; ?>
          <?php if ($fromMus): ?>
            <p class="mini"><?= erBi('The museum asks for these changes. Visitors keep the current ticket types and dates until you approve.', 'يطلب المتحف هذه التعديلات. يبقى الزوار على أنواع التذاكر والتواريخ الحالية حتى توافق.') ?></p>
            <ol class="mini">
              <?php foreach ((array) $wc['data']['museum_setup'] as $mop): [$me, $ma] = erMuseumSetupWords((array) $mop, (int) ($cur['id'] ?? 0)); ?><li><?= erBi($me, $ma) ?></li><?php endforeach; ?>
            </ol>
          <?php elseif ($wt === 'article'): ?>
            <?php if (in_array($wc['asker_role'] ?? '', ['artist', 'institute'], true)): ?>
            <p class="mini"><span class="pill <?= $fromInst ? 'off' : 'on' ?>"><?= $fromInst ? erBi('From an institute', 'من معهد') : erBi('From an artist', 'من فنان') ?></span>
              <?= $fromInst ? erBi('An institute wrote this article and asks to publish it. Read it first with Preview. It stays hidden until you approve.', 'كتب معهد هذا المقال ويطلب نشره. اقرأه أولا عبر «معاينة». يبقى مخفيا حتى توافق.')
                            : erBi('An artist wrote this article and asks to publish it. Read it first with Preview. It stays hidden until you approve.', 'كتب فنان هذا المقال ويطلب نشره. اقرأه أولا عبر «معاينة». يبقى مخفيا حتى توافق.') ?>
              <?php if (!empty($cur['slug'])): ?><a class="btn btn-ghost btn-sm" href="article.php?slug=<?= e(rawurlencode((string) $cur['slug'])) ?>&amp;preview=1" target="_blank" rel="noopener"><?= erBi('Preview', 'معاينة') ?></a><?php endif; ?></p>
            <?php else: ?>
            <p class="mini"><?= erBi('A team member asks to publish this article. It stays a draft until you approve.', 'يطلب أحد أعضاء الفريق نشر هذا المقال. يبقى مسودة حتى توافق.') ?></p>
            <?php endif; ?>
          <?php elseif (!$fromMusPlace): ?>
          <div class="table-wrap"><table class="table wc-table">
            <thead><tr><th><?= erBi('What', 'ماذا') ?></th><th><?= erBi('Now (visitors see)', 'الآن (يراه الزوار)') ?></th><th><?= erBi('Asked for', 'المطلوب') ?></th></tr></thead>
            <tbody>
            <?php foreach ($wc['data'] as $fk => $fv): if (!isset(ER_FIELD_WORDS[$fk])) continue;
              if ($fk === 'signature'): require_once __DIR__ . '/sig_lib.php'; $su = (string) (int) $wc['target_id'];   /* the artist's signature for certificates (private, shown only here) */
                $sigNow = erSigDataUri($su); $sigNew = $fv === 'new' ? erSigDataUri($su, true) : ''; ?>
              <tr><td class="wc-f"><?= erBi(ER_FIELD_WORDS[$fk][0], ER_FIELD_WORDS[$fk][1]) ?></td>
                <td><span class="wc-lbl"><?= erBi('Now: ', 'الآن: ') ?></span><?= $sigNow !== '' ? '<img class="wc-sig" src="' . e($sigNow) . '" alt="Signature now · التوقيع الحالي">' : '<span class="mini">' . erBi('(none)', '(لا يوجد)') . '</span>' ?></td>
                <td class="wc-new"><span class="wc-lbl"><?= erBi('Asked for: ', 'المطلوب: ') ?></span><?= $sigNew !== '' ? '<img class="wc-sig" src="' . e($sigNew) . '" alt="New signature · التوقيع الجديد">' : '<span class="mini">' . erBi('Remove the signature', 'حذف التوقيع') . '</span>' ?></td></tr>
              <?php continue; endif; ?>
              <tr><td class="wc-f"><?= erBi(ER_FIELD_WORDS[$fk][0], ER_FIELD_WORDS[$fk][1]) ?></td><td><span class="wc-lbl"><?= erBi('Now: ', 'الآن: ') ?></span><?= $showVal($fk, $cur[$fk] ?? '') ?></td><td class="wc-new"><span class="wc-lbl"><?= erBi('Asked for: ', 'المطلوب: ') ?></span><?= $showVal($fk, $fv) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
          <?php endif; ?>
          <div class="acts">
            <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="change_id" value="<?= $wid ?>"><button class="btn btn-accent btn-sm" name="action" value="approve_change"><?= erBi('Approve', 'موافقة') ?></button></form>
            <details class="rej-box"><summary class="btn btn-danger btn-sm"><?= erBi('Reject…', 'رفض…') ?></summary>
                <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="change_id" value="<?= $wid ?>">
                  <div class="field"><label for="rc-<?= $wid ?>"><?= erBi('Reason (the artist sees it)', 'السبب (يراه الفنان)') ?></label>
                    <textarea id="rc-<?= $wid ?>" name="reason" required maxlength="500" rows="3"></textarea></div>
                  <button class="btn btn-danger btn-sm" name="action" value="reject_change"><?= erBi('Send to the artist', 'أرسل إلى الفنان') ?></button>
                </form></details>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($pendingArt): ?>
    <h3 class="wc-h"><?= erBi('New artworks', 'أعمال جديدة') ?> <span class="pill count"><?= count($pendingArt) ?></span></h3>
    <?php endif; ?>
    <?php if (!$pendingArt): ?>
    <?php else: ?>
      <div class="art-list">
      <?php foreach ($pendingArt as $art): ?>
        <div class="art-item">
          <div class="art-thumb" style="background-image:url('<?= e($art['image_url']) ?>');"></div>
          <div class="art-meta">
            <strong><?= e($art['title_en'] ?: ($art['title_ar'] ?: 'Untitled')) ?></strong>
            <?php if (!empty($art['title_ar'])): ?><div class="name-ar" dir="rtl"><?= e($art['title_ar']) ?></div><?php endif; ?>
            <div class="art-info">
              <?= e($art['artist_name'] ?: 'Unknown artist') ?> ·
              <?php $tl = $ART_TYPES[(string) $art['type']] ?? null; ?><?= $tl ? erBi($tl['en'], $tl['ar']) : e(ucfirst((string) $art['type'])) ?> ·
              <?= $art['price'] !== null ? e(number_format((float)$art['price'])) . ' ' . erBi('SAR', 'ر.س') : '—' ?>
            </div>
          </div>
          <div class="acts">
            <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int)$art['id'] ?>"><button class="btn btn-accent btn-sm" name="action" value="approve_art">Approve</button></form>
            <?php if (erHasColumn('artworks', 'rejected_at')): ?>
            <details class="rej-box"><summary class="btn btn-danger btn-sm"><?= erBi('Not approve…', 'عدم الموافقة…') ?></summary>
              <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int)$art['id'] ?>">
                <div class="field"><label for="rr-<?= (int)$art['id'] ?>"><?= erBi('Reason (the artist sees it)', 'السبب (يراه الفنان)') ?></label>
                  <textarea id="rr-<?= (int)$art['id'] ?>" name="reason" required maxlength="500" rows="3"></textarea></div>
                <button class="btn btn-danger btn-sm" name="action" value="reject_art"><?= erBi('Send to the artist', 'أرسل إلى الفنان') ?></button>
              </form></details>
            <?php else: ?>
            <form method="post" action="admin.php" onsubmit="return confirm('Reject and permanently delete this artwork?');"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int)$art['id'] ?>"><button class="btn btn-danger btn-sm" name="action" value="reject_art">Reject</button></form>
            <?php endif; ?>
          </div>
          <?php if (erCertReady()): $cm = erCertMissing($art); ?>
          <div class="art-cert">
            <?php if (!empty($art['declared_at'])): [$dE, $dA] = erDateBi((string) $art['declared_at'], true); ?>
              <span>✓ <?= erBi('Artist’s declaration: “my original work, made by my own hand”, ' . $dE, 'إقرار الفنان: «عملي الأصلي، صنع يدي»، ' . $dA) ?></span>
            <?php endif; ?>
            <?php if ((string) ($art['medium'] ?? '') !== ''): [$sE, $sA] = erCertSize($art['width_cm'], $art['height_cm']); [$eE, $eA] = erCertEdition($art['edition_type'], $art['edition_number'], $art['edition_size']); ?>
              <span><span dir="auto"><?= e((string) $art['medium']) ?></span> · <?= erBi($sE, $sA) ?> · <?= (int) $art['year_made'] ?> · <?= erBi($eE, $eA) ?></span>
            <?php endif; ?>
            <?php if ($cm): [$mE, $mA] = erCertMissingWords($cm); ?>
              <span class="warn">⚠ <?= erBi('No certificate until the artist adds: ' . $mE . '. You can still approve it.', 'لن تصدر الشهادة حتى يضيف الفنان: ' . $mA . '. يمكنك الموافقة الآن.') ?></span>
            <?php else: ?>
              <span><?= erBi('A Certificate of Authenticity is made when you approve', 'تصدر شهادة الأصالة عند موافقتك') ?></span>
            <?php endif; ?>
          </div>
          <?php endif; ?>
          <div class="art-proof"><?= erProofPanelHtml($pendingStages[(int)$art['id']] ?? [], $pendingColors[(int)$art['id']] ?? [], (string)$art['type'], $ART_TYPES) ?></div>
          <?php require_once __DIR__ . '/stolen_lib.php'; echo erStolenWarningsHtml($art, $pendingStages[(int)$art['id']] ?? []); /* stolen-art warnings, admin only (owner, 11 Nov 2026) */ ?>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  </div>

  <!-- ===== TAB: CERTIFICATES OF AUTHENTICITY ===== -->
  <div class="tab-panel" id="tab-certs">
  <div class="card" id="certs">
    <div class="sub" style="margin:0 0 var(--space-sm)"><?= erBi('Every approved artwork gets a certificate with its own number. Anyone can check a number at ' . ER_SITE_HOST . '/verify. A cancelled certificate shows as “Cancelled” there. Certificates are never deleted.', 'يحصل كل عمل معتمد على شهادة برقم خاص. يستطيع أي شخص التحقق من الرقم في ' . ER_SITE_HOST . '/verify. الشهادة الملغاة تظهر هناك «ملغاة». لا تُحذف الشهادات أبدا.') ?></div>
    <?php if (!erCertReady()): ?>
      <div class="mini wc-note"><?= erBi('Certificates are not switched on yet: the database update for certificates has not been run', 'الشهادات غير مفعّلة بعد: لم يُشغَّل تحديث قاعدة البيانات الخاص بها') ?></div>
    <?php endif; ?>
    <?php if ($noCertYet): ?>
      <h3 class="wc-h"><?= erBi('Approved, still without a certificate', 'معتمدة وبلا شهادة بعد') ?> <span class="pill count"><?= count($noCertYet) ?></span></h3>
      <div class="table-wrap"><table class="table"><thead><tr><th><?= erBi('Artwork', 'العمل') ?></th><th><?= erBi('Artist', 'الفنان') ?></th><th><?= erBi('Missing', 'الناقص') ?></th><th></th></tr></thead><tbody>
      <?php foreach ($noCertYet as $nc): $ncm = erCertMissing($nc); [$nE, $nA] = erCertMissingWords($ncm); ?>
        <tr><td><?= erBi((string) $nc['title_en'], (string) ($nc['title_ar'] ?: $nc['title_en'])) ?></td><td><?= erBi((string) $nc['artist_en'], (string) $nc['artist_ar']) ?></td>
          <td class="mini"><?= $ncm ? erBi($nE, $nA) : erBi('Nothing: ready', 'لا شيء: جاهز') ?></td>
          <td><?php if (!$ncm): ?><form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int) $nc['id'] ?>"><button class="btn btn-accent btn-sm" name="action" value="cert_issue"><?= erBi('Make certificate', 'أصدر الشهادة') ?></button></form><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
    <div class="field" style="max-width:420px;margin-top:var(--space-sm)"><label for="s-certs"><?= erBi('Search (number, artwork, artist)', 'بحث (الرقم، العمل، الفنان)') ?></label>
      <input id="s-certs" type="search" data-search="#tab-certs .cert-rows tr" autocomplete="off"></div>
    <?php if (!$allCerts): ?><div class="empty"><?= erBi('No certificates yet. They are made when you approve artworks.', 'لا شهادات بعد. تصدر عند موافقتك على الأعمال.') ?></div><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= erBi('Number', 'الرقم') ?></th><th><?= erBi('Artwork', 'العمل') ?></th><th><?= erBi('Artist', 'الفنان') ?></th><th><?= erBi('Issued', 'صدرت') ?></th><th><?= erBi('Status', 'الحالة') ?></th><th><?= erBi('Actions', 'إجراءات') ?></th></tr></thead>
      <tbody class="cert-rows">
      <?php foreach ($allCerts as $c): $cs = $c['snap']; [$ciE, $ciA] = erDateBi((string) $c['issued_at']); $ok = $c['status'] === 'valid'; ?>
        <tr>
          <td dir="ltr"><b><?= e($c['cert_no']) ?></b></td>
          <td><?= erBi((string) ($cs['title_en'] ?? ''), (string) ($cs['title_ar'] ?? '')) ?></td>
          <td><a href="admin.php?person=<?= (int) $c['artist_id'] ?>"><?= erBi((string) ($cs['artist_en'] ?? ''), (string) ($cs['artist_ar'] ?? '')) ?></a></td>
          <td class="mini"><?= erBi($ciE, $ciA) ?></td>
          <td><span class="pill <?= $ok ? 'on' : 'ban' ?>"><?= $ok ? erBi('Valid', 'سارية') : erBi('Cancelled', 'ملغاة') ?></span><?php if (!$ok): ?><div class="mini"><?= e((string) $c['cancel_reason']) ?></div><?php endif; ?></td>
          <td><div class="acts">
            <a class="btn btn-ghost btn-sm" href="certificate.php?no=<?= e(rawurlencode($c['cert_no'])) ?>"><?= erBi('View', 'عرض') ?></a>
            <?php if ($ok): ?>
            <details class="rej-box"><summary class="btn btn-secondary btn-sm"><?= trim((string) ($c['owner_name'] ?? '')) !== '' ? erBi('Owner…', 'المالك…') : erBi('Add owner…', 'أضف المالك…') ?></summary>
              <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="cert_id" value="<?= (int) $c['id'] ?>">
                <div class="field"><label for="co-<?= (int) $c['id'] ?>"><?= erBi('Owner’s name (shown on the certificate, never on the public verify page). A new name counts as a new owner.', 'اسم المالك (يظهر على الشهادة، ولا يظهر في صفحة التحقق العامة). الاسم الجديد يُحسب مالكا جديدا.') ?></label>
                  <input id="co-<?= (int) $c['id'] ?>" name="owner_name" maxlength="200" required value="<?= e((string) ($c['owner_name'] ?? '')) ?>"></div>
                <button class="btn btn-accent btn-sm" name="action" value="cert_owner"><?= erBi('Save owner', 'احفظ المالك') ?></button>
              </form></details>
            <details class="rej-box"><summary class="btn btn-danger btn-sm"><?= erBi('Cancel…', 'إلغاء…') ?></summary>
              <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="cert_id" value="<?= (int) $c['id'] ?>">
                <div class="field"><label for="cc-<?= (int) $c['id'] ?>"><?= erBi('Reason (kept on record; the artist sees it)', 'السبب (يُحفظ في السجل ويراه الفنان)') ?></label>
                  <textarea id="cc-<?= (int) $c['id'] ?>" name="reason" required maxlength="500" rows="3"></textarea></div>
                <button class="btn btn-danger btn-sm" name="action" value="cert_cancel"><?= erBi('Cancel this certificate', 'ألغِ هذه الشهادة') ?></button>
              </form></details>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  </div>

  <!-- ===== TAB: PHOTO CHANGES (a live artwork got a new photo) ===== -->
  <div class="tab-panel" id="tab-photos">
  <div class="card" id="photos">
    <div class="sub" style="margin:0 0 var(--space-sm)"><?= erBi('An artist changed the photo of an artwork that is live in the Gallery. It stays live. Compare the photos, then press “Looks fine”, or hide the artwork and tell the artist why.', 'غيّر فنان صورة عمل معروض في المعرض. يبقى العمل معروضا. قارن الصورتين ثم اضغط «تبدو جيدة»، أو أخفِ العمل وأخبر الفنان بالسبب.') ?></div>
    <?php if (!$photoChanges): ?><div class="empty"><?= erBi('No photo changes waiting. All caught up.', 'لا تغييرات صور بانتظارك') ?></div><?php else: ?>
    <div class="pc-list">
    <?php foreach ($photoChanges as $pc): $pd = json_decode((string) $pc['details'], true) ?: []; $aid = (int) $pc['artwork_id'];
      $oldSrc = erImgSrc((string) ($pd['old'] ?? '')); $newSrc = erImgSrc((string) $pc['image_url']); ?>
      <div class="pc-item">
        <div class="pc-head"><strong><?= e($pc['title_en'] ?: $pc['title_ar']) ?></strong> <span class="name-ar" dir="rtl"><?= e($pc['title_ar']) ?></span>
          <div class="mini"><a href="admin.php?person=<?= (int) $pc['artist_id'] ?>"><?= e($pc['artist_en']) ?></a> · <?= erBi('changed', 'تغيّرت') ?> <?= e(fmtDateTime($pc['created_at'])) ?> · <a href="artwork.php?id=<?= $aid ?>" target="_blank" rel="noopener"><?= erBi('See it live', 'شاهده معروضا') ?> ↗</a></div></div>
        <div class="pc-photos">
          <figure><figcaption><?= erBi('Before', 'قبل') ?></figcaption><?php if ($oldSrc !== ''): ?><a href="<?= e($oldSrc) ?>" target="_blank" rel="noopener"><img loading="lazy" src="<?= e($oldSrc) ?>" alt="Before · قبل"></a><?php else: ?><div class="empty">—</div><?php endif; ?></figure>
          <figure><figcaption><?= erBi('Now', 'الآن') ?></figcaption><?php if ($newSrc !== ''): ?><a href="<?= e($newSrc) ?>" target="_blank" rel="noopener"><img loading="lazy" src="<?= e($newSrc) ?>" alt="Now · الآن"></a><?php else: ?><div class="empty">—</div><?php endif; ?></figure>
        </div>
        <div class="acts">
          <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= $aid ?>"><button class="btn btn-accent btn-sm" name="action" value="photo_ok"><?= erBi('Looks fine', 'تبدو جيدة') ?></button></form>
          <details class="rej-box"><summary class="btn btn-danger btn-sm"><?= erBi('Hide artwork…', 'إخفاء العمل…') ?></summary>
            <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= $aid ?>"><input type="hidden" name="back" value="photos">
              <div class="field"><label for="ph-<?= $aid ?>"><?= erBi('Reason (the artist sees it)', 'السبب (يراه الفنان)') ?></label><textarea id="ph-<?= $aid ?>" name="reason" required maxlength="500" rows="2"></textarea></div>
              <button class="btn btn-danger btn-sm" name="action" value="reject_art"><?= erBi('Hide and tell the artist', 'أخفِه وأبلغ الفنان') ?></button></form></details>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  </div>

  <!-- ===== TAB: ALL ARTWORKS ===== -->
  <!-- ===== TAB: AUCTIONS (waiting list for the first auction) ===== -->
  <div class="tab-panel" id="tab-auctions">
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:var(--space-sm);flex-wrap:wrap">
      <div><h2 style="margin:0"><?= erBi('Auctions waiting list', 'قائمة انتظار المزاد') ?></h2>
        <p class="mini" style="margin:4px 0 0"><?= erBi(count($auList) . ' people are waiting for the first auction. This is the real number shown on the Auctions page.', count($auList) . ' شخص بانتظار أول مزاد. هذا هو الرقم الحقيقي الظاهر في صفحة المزاد.') ?></p></div>
      <span style="display:flex;gap:var(--space-xs);flex-wrap:wrap"><a class="btn btn-ghost btn-sm" href="auctions.php" target="_blank" rel="noopener"><?= erBi('Open the page', 'افتح الصفحة') ?> ↗</a>
        <?php if ($auList): ?><a class="btn btn-accent btn-sm" href="admin.php?auctions_csv=1"><?= erBi('Export to CSV', 'تصدير CSV') ?></a><?php endif; ?></span>
    </div>
    <?php if (!erAuctionReady()): ?><p class="mini"><?= erBi('The waiting-list table is not set up yet (auctions_update.sql)', 'جدول قائمة الانتظار غير مُعدّ بعد (auctions_update.sql)') ?></p>
    <?php elseif (!$auList): ?><p class="mini"><?= erBi('No one has signed up yet', 'لم يسجّل أحد بعد') ?></p>
    <?php else: ?>
    <div class="table-wrap" style="margin-top:var(--space-sm)"><table class="table">
      <thead><tr><th><?= erBi('Signed up', 'تاريخ التسجيل') ?></th><th><?= erBi('Email', 'البريد') ?></th><th><?= erBi('Name', 'الاسم') ?></th><th><?= erBi('Language', 'اللغة') ?></th></tr></thead>
      <tbody><?php foreach ($auList as $au): [$ae, $aa] = erDateBi($au['created_at'], true); ?>
        <tr><td><?= erBi($ae, $aa) ?></td><td dir="ltr"><a href="mailto:<?= e((string) $au['email']) ?>"><?= e((string) $au['email']) ?></a></td>
          <td dir="auto"><?= $au['name'] !== '' ? e((string) $au['name']) : '—' ?><?php if ($au['user_id']): ?> · <a href="admin.php?person=<?= (int) $au['user_id'] ?>"><?= erBi('account', 'الحساب') ?></a><?php endif; ?></td>
          <td><?= $au['lang'] === 'ar' ? 'العربية' : 'English' ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
    <p class="mini" style="margin-top:var(--space-sm)"><?= erBi('People who unsubscribe are deleted from the list straight away', 'من يلغي اشتراكه يُحذف من القائمة فورا') ?></p>
  </div>
  </div>

  <div class="tab-panel" id="tab-artworks">
  <div class="card">
    <div class="field adm-search"><label for="s-art"><?= erBi('Search artworks (title or artist)', 'ابحث عن عمل (العنوان أو الفنان)') ?></label>
      <input id="s-art" type="search" data-search="#tab-artworks tbody tr" autocomplete="off"></div>
    <?php if (!$allArt): ?><div class="empty"><?= erBi('No artworks yet', 'لا أعمال بعد') ?></div><?php else: ?>
    <div style="overflow-x:auto;"><table class="table">
      <thead><tr><th>Artwork</th><th>Artist</th><th>Price</th><th>Status</th><th><?= erBi('Views', 'المشاهدات') ?></th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($allArt as $w): $stw = isset($ART_STATE[$w['state']]) ? $w['state'] : 'pending'; ?>
        <tr>
          <td><strong><?= e($w['title_en'] ?: $w['title_ar']) ?></strong><?php if (!empty($w['title_ar'])): ?><div class="name-ar" dir="rtl"><?= e($w['title_ar']) ?></div><?php endif; ?><div class="mini">#<?= (int) $w['id'] ?> · <?= e(date('Y-m-d', strtotime($w['created_at']))) ?></div></td>
          <td><a href="admin.php?person=<?= (int) $w['artist_id'] ?>"><?= e($w['artist_en']) ?></a></td>
          <td><?= number_format((float) $w['price']) ?> <?= erBi('SAR', 'ر.س') ?></td>
          <td><span class="pill <?= $stw === 'approved' ? 'on' : ($stw === 'rejected' ? 'ban' : 'off') ?>"><?= erBi($ART_STATE[$stw][0], $ART_STATE[$stw][1]) ?></span><?php if ($stw === 'rejected' && $w['reason']): ?><div class="mini"><?= e($w['reason']) ?></div><?php endif; ?></td>
          <td><?= (int) $w['views'] ?></td>
          <td><div class="acts">
            <?php if ($stw === 'sold'): ?>
              <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int) $w['id'] ?>"><button class="btn btn-ghost btn-sm" name="action" value="unsell_art"><?= erBi('Back to available', 'أعده متاحا') ?></button></form>
            <?php else: ?>
              <details class="rej-box"><summary class="btn btn-dark btn-sm"><?= erBi('Mark as sold…', 'علّمه كمباع…') ?></summary>
                <form method="post" action="admin.php" onsubmit="return confirm(document.documentElement.dir==='rtl'?'تعليم هذا العمل كمباع؟ سيخرج من المعرض.':'Mark this artwork as sold? It leaves the Gallery.');"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int) $w['id'] ?>">
                  <div class="field"><label for="bn-<?= (int) $w['id'] ?>"><?= erBi('Collector’s name for the certificate (optional)', 'اسم المقتني للشهادة (اختياري)') ?></label><input id="bn-<?= (int) $w['id'] ?>" name="buyer_name" maxlength="200" autocomplete="off"></div>
                  <button class="btn btn-dark btn-sm" name="action" value="sell_art"><?= erBi('Mark as sold', 'علّمه كمباع') ?></button></form></details>
            <?php endif; ?>
            <?php if ($stw === 'approved'): ?>
            <details class="rej-box"><summary class="btn btn-ghost btn-sm"><?= erBi('Take down…', 'إزالة من المعرض…') ?></summary>
              <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int) $w['id'] ?>"><input type="hidden" name="back" value="artworks">
                <div class="field"><label for="rt-<?= (int) $w['id'] ?>"><?= erBi('Reason (the artist sees it)', 'السبب (يراه الفنان)') ?></label><textarea id="rt-<?= (int) $w['id'] ?>" name="reason" required maxlength="500" rows="2"></textarea></div>
                <button class="btn btn-danger btn-sm" name="action" value="reject_art"><?= erBi('Take down', 'إزالة') ?></button></form></details>
            <?php elseif ($stw === 'rejected' || $stw === 'pending'): ?>
              <form method="post" action="admin.php"><?= csrfField() ?><input type="hidden" name="artwork_id" value="<?= (int) $w['id'] ?>"><input type="hidden" name="back" value="artworks"><button class="btn btn-accent btn-sm" name="action" value="approve_art">Approve</button></form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
  </div>

  <!-- Art Styles, Events and Training tabs were removed (31 Oct 2026): nothing on the site reads
       those old tables any more. Art styles come from assets/js/art_styles.js, events are
       Art Events articles (admin_articles.php), institutes and courses are in admin_institutes.php -->

  <script>
  /* search boxes: hide rows that do not match */
  document.querySelectorAll('input[data-search]').forEach(function(inp){
    inp.addEventListener('input', function(){
      var q = inp.value.trim().toLowerCase();
      document.querySelectorAll(inp.dataset.search).forEach(function(row){
        var hay = (row.querySelector('.adm-hay') || row).textContent.toLowerCase();
        row.style.display = (!q || hay.indexOf(q) >= 0) ? '' : 'none';
      });
    });
  });
  /* Tabs (owner, 9 Nov 2026): each panel belongs to one main tab; some main tabs have small sub-tabs */
  var ER_GROUP={artists:'g-people',collectors:'g-people',artworks:'g-art',photos:'g-art',certs:'g-art',inquiries:'g-req',auctions:'g-req'};
  function showTab(name){
    if(!document.getElementById('tab-'+name)) name='pending';
    var g=ER_GROUP[name]||name;
    document.querySelectorAll('.tab-panel').forEach(function(p){p.classList.toggle('active',p.id==='tab-'+name);});
    document.querySelectorAll('.adm-main .tab-btn').forEach(function(b){b.classList.toggle('active',b.dataset.tab===g);});
    document.querySelectorAll('.adm-sub').forEach(function(s){s.classList.toggle('show',s.dataset.group===g);});
    document.querySelectorAll('.adm-sub .sub-btn').forEach(function(b){b.classList.toggle('on',b.dataset.tab===name);});
    try{history.replaceState(null,'','#'+name);}catch(e){}
  }
  function statRange(d,btn){
    document.querySelectorAll('.stat-block').forEach(function(b){b.hidden=b.dataset.days!=String(d);});
    document.querySelectorAll('.stat-range .sub-btn').forEach(function(b){b.classList.toggle('on',b===btn);});
  }
  // Restore the tab from the address (e.g. after approving an artwork); Waiting for approval is the first tab
  (function(){ showTab((location.hash||'#pending').replace('#','')); })();
  window.addEventListener('hashchange',function(){ var h=(location.hash||'').replace('#',''); if(h) showTab(h); });
  </script>

<?php endif; ?>
</div>
<script>
/* Bilingual admin — swaps known EN strings to AR (and back) by walking text
   nodes, so the whole panel translates without per-element markup. */
const ADICT = {
  "Admin Dashboard":"لوحة الإدارة",
  "Manage artists, collectors, artworks and requests":"إدارة الفنانين والمقتنين والأعمال والطلبات",
  "Log out":"تسجيل الخروج",
  "Articles":"المقالات",
  "Photo check":"فحص الصور",
  "Email check":"فحص البريد",
  "Error log":"سجل الأخطاء",
  "Inquiries":"طلبات الاهتمام","Artwork":"العمل الفني","Collector":"المقتني",
  "No inquiries yet. They appear here when a visitor presses \"I'm Interested\" in the Gallery.":"لا توجد طلبات بعد. تظهر هنا عندما يضغط زائر «أنا مهتم» في المعرض.",
  "Admin Login":"دخول الإدارة","Password":"كلمة المرور","Sign In":"تسجيل الدخول","Admin password is not set up yet. Add ADMIN_HASH to config.php.":"كلمة مرور الإدارة غير مُعدّة بعد. أضف ADMIN_HASH إلى config.php.","Incorrect password":"كلمة مرور غير صحيحة","Too many attempts. Please wait 10 minutes.":"محاولات كثيرة جدا. يرجى الانتظار 10 دقائق.",
  "Artists":"الفنانون","Collectors":"المقتنون","Pending Artworks":"الأعمال المعلّقة","Art Styles":"الأساليب الفنية",
  "Events":"الأحداث","Training":"التدريب",
  "Add New Event":"إضافة حدث جديد","Add Event":"إضافة الحدث",
  "Add New Training":"إضافة تدريب جديد","Add Training":"إضافة التدريب",
  "Entry":"الدخول","Free":"مجاني","Paid":"مدفوع","Price (SAR)":"السعر (ريال)",
  "Contact / Details Link":"رابط التواصل / التفاصيل",
  "No events yet. Add your first one above.":"لا توجد أحداث بعد. أضف أول حدث بالأعلى.",
  "No training listed yet. Add your first one above.":"لا توجد دورات بعد. أضف أول دورة بالأعلى.",
  "Delete":"حذف",
  "Online Now":"متصل الآن","Portfolio":"معرض الأعمال","Dates":"التواريخ","None":"لا يوجد","Set":"تعيين","Set Role":"تعيين الدور",
  "No portfolio":"لا يوجد معرض","No video":"لا يوجد فيديو","No photo":"لا توجد صورة",
  "Collector":"مقتني","Sub admin":"مشرف فرعي","Admin":"مدير",
  "Add New Style":"إضافة أسلوب جديد","Add Style":"إضافة الأسلوب",
  "Title (English)":"العنوان (بالإنجليزية)","Title (Arabic)":"العنوان (بالعربية)",
  "Description (English)":"الوصف (بالإنجليزية)","Description (Arabic)":"الوصف (بالعربية)",
  "Tag":"التصنيف","Image URL":"رابط الصورة","Save Changes":"حفظ التغييرات","Cancel":"إلغاء",
  "No styles yet. Add your first one above.":"لا توجد أساليب بعد. أضف أول أسلوب بالأعلى.",
  "Traditional":"تقليدي","Digital":"رقمي","Mixed Media":"وسائط مختلطة",
  "Artist":"الفنان","Contact":"التواصل","City":"المدينة","Verification":"التحقق",
  "Verified":"موثّق","Unverified":"غير موثّق","Approved":"معتمد","Pending":"معلّق","Status":"الحالة","Actions":"إجراءات",
  "Name":"الاسم","Email":"البريد الإلكتروني","Phone":"الهاتف","Date":"التاريخ","Price":"السعر","Login:":"آخر دخول:","Online":"متصل","Offline":"غير متصل",
  "No artist accounts yet":"لا توجد حسابات فنانين بعد","No collector accounts yet":"لا يوجد مقتنون بعد",
  "Nothing pending — all caught up. 🎉":"لا يوجد معلّق — كل شيء محدّث. 🎉",
  "New uploads waiting for approval before they appear in the gallery":"أعمال جديدة بانتظار الموافقة قبل ظهورها في المعرض",
  "Approve":"موافقة","Unapprove":"إلغاء الموافقة","Ban":"حظر","Unban":"رفع الحظر","Reject":"رفض",
  "Yes":"نعم","No":"لا","Banned":"محظور","Active":"نشط",
  "No photo":"لا صورة","No video":"لا فيديو","Open video ↗":"فتح الفيديو ↗"
};
const AREV = {}; Object.keys(ADICT).forEach(k=>AREV[ADICT[k]]=k);
let AL='en';
function walkTranslate(root, toAr){
  const map = toAr ? ADICT : AREV;
  const walker=document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
  const nodes=[]; while(walker.nextNode()) nodes.push(walker.currentNode);
  nodes.forEach(n=>{
    const key=n.nodeValue.trim();
    if(key && map[key]!==undefined){ n.nodeValue=n.nodeValue.replace(key, map[key]); }
  });
}
function applyLang(l){
  const toAr = l==='ar';
  document.documentElement.setAttribute('dir', toAr?'rtl':'ltr');
  document.documentElement.lang=l;
  if(l!==AL){ walkTranslate(document.querySelector('.wrap')||document.body, toAr); AL=l; }
  const lb=document.getElementById('lb'); if(lb) lb.textContent = toAr ? 'English':'العربية';
}
function tglLang(){ const next=AL==='en'?'ar':'en'; try{localStorage.setItem('lang',next);}catch(e){} applyLang(next); }
try{var _s=localStorage.getItem('lang'); if(_s==='ar') applyLang('ar');}catch(e){}
</script>
</body>
</html>
