<?php
/* =====================================================================
 *  approval_lib.php — nothing goes public without the admin's approval.
 *  Changes an artist (or a sub-admin) makes to something visitors can
 *  already see are kept aside in pending_changes until the admin
 *  approves them. Until then visitors keep seeing the approved version.
 *    artwork  — title, description, price, type, sale status of a live artwork
 *               (a new PHOTO on a live artwork stays live and alerts the admin
 *               instead, see owPhotoChanged in admin_lib.php)
 *    profile  — an approved artist's public profile: photo, names, bio, city,
 *               country, art styles, social links
 *               and the artist's certificate signature (data signature = new /
 *               remove; the picture waits in sig_lib.php's private folder)
 *    article  — a sub-admin, or an artist (my_articles.php), asking to publish
 *               an article or event
 *  New artworks and new artist accounts already wait (is_approved = 0).
 *  Every decision emails the artist and is written to the activity log.
 *  Until approvals_update.sql has been run, owApprovalsReady() is false and
 *  pages behave exactly as before.
 *  Tables: pending_changes, artworks, users, articles, activity_log
 * ===================================================================== */
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/mail_lib.php';
require_once __DIR__ . '/cert_lib.php';

function owApprovalsReady(): bool { return owHasTable('pending_changes'); }

/* The profile fields visitors can see (changes to these wait for approval) */
const OW_PUBLIC_PROFILE_FIELDS = ['full_name_en', 'full_name_ar', 'artist_name', 'bio_en', 'bio_ar', 'city', 'country',
                                  'art_styles', 'instagram', 'twitter', 'website', 'profile_picture'];
/* The artwork fields that wait for approval. Since 16 Nov 2026 (owner) the photo of a live artwork waits too (image_url) */
const OW_ARTWORK_FIELDS = ['image_url', 'title_en', 'title_ar', 'description_en', 'description_ar', 'price', 'type', 'status',
                           'medium', 'width_cm', 'height_cm', 'size_code', 'size_category', 'orientation', 'year_made', 'edition_type', 'edition_number', 'edition_size'];

/* Field names for the admin list */
/* The public parts of an institute's profile (institute_dashboard.php): changes wait for approval while the institute is shown (owner, 16 Nov 2026).
   Kept as a 'profile' change of the institute's account (no database change); approving writes them to its institutes row */
const OW_INSTITUTE_FIELDS = ['description_en', 'description_ar', 'contact_phone', 'website_url'];
const OW_FIELD_WORDS = [
    'image_url' => ['Photo', 'الصورة'], 'contact_phone' => ['Phone', 'الهاتف'], 'website_url' => ['Website', 'الموقع'],
    'title_en' => ['Title (English)', 'العنوان (إنجليزي)'], 'title_ar' => ['Title (Arabic)', 'العنوان (عربي)'],
    'description_en' => ['Description (English)', 'الوصف (إنجليزي)'], 'description_ar' => ['Description (Arabic)', 'الوصف (عربي)'],
    'price' => ['Price (SAR)', 'السعر (ر.س)'], 'type' => ['Art type', 'نوع الفن'], 'status' => ['For sale', 'حالة البيع'],
    'full_name_en' => ['Full name (English, private)', 'الاسم الكامل (إنجليزي، خاص)'], 'full_name_ar' => ['Full name (Arabic, private)', 'الاسم الكامل (عربي، خاص)'],
    'artist_name' => ['Public name', 'الاسم العام'], 'bio_en' => ['Bio (English)', 'النبذة (إنجليزي)'], 'bio_ar' => ['Bio (Arabic)', 'النبذة (عربي)'],
    'city' => ['City', 'المدينة'], 'country' => ['Country', 'الدولة'], 'art_styles' => ['Art styles', 'الأساليب'],
    'instagram' => ['Instagram', 'إنستغرام'], 'twitter' => ['X', 'إكس'], 'website' => ['Website', 'الموقع'],
    'profile_picture' => ['Photo', 'الصورة'], 'publish' => ['Publish', 'النشر'],
    'signature' => ['Signature on certificates', 'التوقيع على الشهادات'],
    'medium' => ['Medium', 'الخامة'], 'width_cm' => ['Width (cm)', 'العرض (سم)'], 'height_cm' => ['Height (cm)', 'الارتفاع (سم)'],
    'size_code' => ['Size', 'المقاس'], 'size_category' => ['Size group', 'فئة المقاس'], 'orientation' => ['Orientation', 'الاتجاه'],
    'year_made' => ['Year made', 'سنة الإنجاز'], 'edition_type' => ['Original or print', 'أصلي أم مطبوع'],
    'edition_number' => ['Print number', 'رقم النسخة'], 'edition_size' => ['Prints in total', 'عدد النسخ'],
];

/* The newest waiting change for one thing, or null */
function owPendingChange(string $type, int $targetId): ?array {
    if (!owApprovalsReady()) return null;
    $st = getDB()->prepare("SELECT * FROM pending_changes WHERE target_type = :t AND target_id = :i AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $st->execute([':t' => $type, ':i' => $targetId]);
    $r = $st->fetch();
    if (!$r) return null;
    $r['data'] = json_decode((string) $r['data'], true) ?: [];
    return $r;
}

/* Keeps a change aside for approval. A newer change replaces an older waiting one. */
function owSubmitChange(int $userId, string $type, int $targetId, array $data): bool {
    if (!owApprovalsReady() || !$data) return false;
    $old = owPendingChange($type, $targetId);
    if ($old) {
        /* a waiting signature is kept when the artist sends other profile changes (and the other way round) */
        if ($type === 'profile') {
            if (array_key_exists('museum_setup', $data)) $data['museum_setup'] = array_slice(array_merge((array) ($old['data']['museum_setup'] ?? []), $data['museum_setup']), -60);   /* a museum's ticket requests add up until the owner decides */
            /* a museum's place details and its ticket requests share one waiting change: each keeps the other (owner, 11 Dec 2026) */
            if (array_key_exists('museum_place', $data) && array_key_exists('museum_setup', $old['data']) && !array_key_exists('museum_setup', $data)) $data['museum_setup'] = $old['data']['museum_setup'];
            if (array_key_exists('museum_setup', $data) && array_key_exists('museum_place', $old['data']) && !array_key_exists('museum_place', $data)) $data['museum_place'] = $old['data']['museum_place'];
            if (array_key_exists('museum_place', $data) || array_key_exists('museum_setup', $data)) {
                $op = (string) ($old['data']['museum_place']['photo'] ?? '');
                if ($op !== '' && $op !== (string) ($data['museum_place']['photo'] ?? '')) { require_once __DIR__ . '/museum_lib.php'; owMuseumPhotoDelete($op); }
            }
            elseif (array_key_exists('signature', $data)) $data = array_merge($old['data'], $data);
            elseif (array_key_exists('signature', $old['data'])) $data['signature'] = $old['data']['signature'];
        }
        getDB()->prepare("UPDATE pending_changes SET status = 'replaced', decided_at = NOW() WHERE id = :id")->execute([':id' => (int) $old['id']]);
        $oldPic = (string) ($old['data']['profile_picture'] ?? '');
        if ($oldPic !== '' && $oldPic !== (string) ($data['profile_picture'] ?? '')) owDeletePendingFile($oldPic);
        $oldImg = (string) ($old['data']['image_url'] ?? '');
        if ($oldImg !== '' && $oldImg !== (string) ($data['image_url'] ?? '')) owDeletePendingArtworkPhoto($oldImg);
    }
    getDB()->prepare('INSERT INTO pending_changes (user_id, target_type, target_id, data) VALUES (:u, :t, :i, :d)')
           ->execute([':u' => $userId, ':t' => $type, ':i' => $targetId, ':d' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    owLog('change_submit', $type, $targetId, implode(',', array_keys($data)), ['type' => owActorType(currentUser()['role'] ?? 'artist'), 'id' => $userId]);
    try {   // tell the admin (grouped, see alert_lib.php)
        require_once __DIR__ . '/alert_lib.php';
        $q = getDB()->prepare('SELECT ' . owArtistNameSql('u') . ' FROM users u WHERE u.id = :id'); $q->execute([':id' => $userId]); $nm = $q->fetch() ?: ['artist_en' => '', 'artist_ar' => ''];
        $what = ['artwork' => ['Artwork changes', 'تعديلات على عمل'], 'profile' => ['Profile changes', 'تعديلات على ملف'], 'article' => ['An article to publish', 'مقال للنشر']][$type] ?? ['Changes', 'تعديلات'];
        if (($inst = owInstituteOfUser($userId)) !== null) {
            $nm = ['artist_en' => $inst['name_en'], 'artist_ar' => $inst['name_ar'] ?: $inst['name_en']];
            if ($type === 'profile') $what = ['Institute profile changes', 'تعديلات على ملف معهد'];
        }
        if (($mus = owMuseumOfUser($userId)) !== null) {
            $nm = ['artist_en' => $mus['name_en'], 'artist_ar' => $mus['name_ar'] ?: $mus['name_en']];
            if ($type === 'profile') $what = array_key_exists('museum_place', $data) && !array_key_exists('museum_setup', $data) ? ['Museum details', 'بيانات المتحف'] : ['Museum ticket types and dates', 'أنواع تذاكر المتحف وتواريخها'];
        }
        if ($type === 'profile' && array_keys($data) === ['signature']) $what = ['A signature for certificates', 'توقيع للشهادات'];
        $label = '';
        if ($type === 'artwork' || $type === 'article') {
            $t = getDB()->prepare('SELECT title_en FROM ' . ($type === 'artwork' ? 'artworks' : 'articles') . ' WHERE id = :id'); $t->execute([':id' => $targetId]); $label = (string) $t->fetchColumn();
        }
        owAdminAlert('change', $what[0] . ' waiting for approval' . ($label !== '' ? ': ' . $label : '') . ' (' . $nm['artist_en'] . ')',
                     $what[1] . ' بانتظار الموافقة' . ($label !== '' ? ': ' . $label : '') . ' (' . $nm['artist_ar'] . ')', 'admin.php#pending');
    } catch (Throwable $e) { error_log('change alert: ' . $e->getMessage()); }
    return true;
}

/* A photo uploaded for a waiting profile change that was never used */
function owDeletePendingFile(string $rel): void {
    $rel = ltrim($rel, '/');
    if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, 'uploads/profiles/') !== 0) return;
    $used = getDB()->prepare('SELECT COUNT(*) FROM users WHERE profile_picture = :p');
    $used->execute([':p' => $rel]);
    if ((int) $used->fetchColumn() === 0 && is_file(__DIR__ . '/' . $rel)) @unlink(__DIR__ . '/' . $rel);
}

/* A photo uploaded for a waiting artwork change that was never used (rejected or replaced) */
function owDeletePendingArtworkPhoto(string $rel): void {
    $rel = ltrim($rel, '/');
    if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, 'uploads/artworks/') !== 0) return;
    $used = getDB()->prepare('SELECT COUNT(*) FROM artworks WHERE image_url = :p');
    $used->execute([':p' => $rel]);
    if ((int) $used->fetchColumn() === 0 && is_file(__DIR__ . '/' . $rel)) @unlink(__DIR__ . '/' . $rel);
}
/* The Art Map museum of a museum account, or null */
function owMuseumOfUser(int $userId): ?array {
    try {
        if (!owHasColumn('art_places', 'user_id')) return null;
        $st = getDB()->prepare("SELECT p.* FROM art_places p JOIN users u ON u.id = p.user_id WHERE p.user_id = :u AND u.role = 'museum' AND p.kind = 'museum' ORDER BY p.id LIMIT 1");
        $st->execute([':u' => $userId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}
/* The institute row of an institute account, or null */
function owInstituteOfUser(int $userId): ?array {
    try {
        if (!owHasColumn('institutes', 'via_signup')) return null;
        $st = getDB()->prepare("SELECT i.* FROM institutes i JOIN users u ON u.id = i.user_id WHERE i.user_id = :u AND u.role = 'institute' ORDER BY i.id LIMIT 1");
        $st->execute([':u' => $userId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

/* Everything waiting, newest first, with who asked and what it is about */
function owWaitingChanges(): array {
    if (!owApprovalsReady()) return [];
    $rows = getDB()->query(
        "SELECT p.*, " . owArtistNameSql('u') . ", u.email, u.role AS asker_role
         FROM pending_changes p JOIN users u ON u.id = p.user_id
         WHERE p.status = 'pending' ORDER BY p.id DESC")->fetchAll();
    foreach ($rows as &$r) {
        $r['data'] = json_decode((string) $r['data'], true) ?: [];
        $r['current'] = [];
        if ($r['target_type'] === 'artwork') {
            $st = getDB()->prepare('SELECT * FROM artworks WHERE id = :id'); $st->execute([':id' => $r['target_id']]); $r['current'] = $st->fetch() ?: [];
        } elseif ($r['target_type'] === 'profile') {
            $st = getDB()->prepare('SELECT * FROM users WHERE id = :id'); $st->execute([':id' => $r['target_id']]); $r['current'] = $st->fetch() ?: [];
        } elseif ($r['target_type'] === 'article') {
            $st = getDB()->prepare('SELECT * FROM articles WHERE id = :id'); $st->execute([':id' => $r['target_id']]); $r['current'] = $st->fetch() ?: [];
        }
        /* an institute account: its institute's name is shown, never the person's; its profile change is compared with the institute (owner, 16 Nov 2026) */
        if (($r['asker_role'] ?? '') === 'institute' && ($inst = owInstituteOfUser((int) $r['user_id'])) !== null) {
            $r['artist_en'] = $inst['name_en']; $r['artist_ar'] = $inst['name_ar'] ?: $inst['name_en'];
            if ($r['target_type'] === 'profile') $r['current'] = $inst;
        }
        /* a museum account: its museum's name; its request is the ticket types and dates (owner, 16 Nov 2026) */
        if (($r['asker_role'] ?? '') === 'museum' && ($mus = owMuseumOfUser((int) $r['user_id'])) !== null) {
            $r['artist_en'] = $mus['name_en']; $r['artist_ar'] = $mus['name_ar'] ?: $mus['name_en'];
            if ($r['target_type'] === 'profile') $r['current'] = $mus;
        }
    }
    return $rows;
}

/* New artist accounts still waiting (and not turned down since they last changed) */
function owWaitingArtists(): array {
    $notRejected = owHasTable('activity_log')
        ? " AND NOT EXISTS (SELECT 1 FROM activity_log l WHERE l.action = 'user_reject' AND l.target_type = 'user' AND l.target_id = u.id)" : '';
    try {
        return getDB()->query("SELECT u.id, u.email, u.full_name_en, u.full_name_ar, u.artist_name, u.city, u.profile_picture, u.created_at, u.is_verified
                               FROM users u WHERE u.role = 'artist' AND u.is_approved = 0 AND COALESCE(u.is_banned,0) = 0$notRejected
                               ORDER BY u.created_at DESC")->fetchAll();
    } catch (Throwable $e) { return []; }
}

/* Short email to one person, in both languages */
function owTellUser(int $userId, string $subject, string $en, string $ar, string $link = ''): void {
    try {
        $st = getDB()->prepare('SELECT email FROM users WHERE id = :id'); $st->execute([':id' => $userId]);
        $email = (string) $st->fetchColumn();
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return;
        $url = $link !== '' ? "\r\n" . OW_SITE_URL . "/$link\r\n" : "\r\n";   // always the real site
        owSendMail($email, $subject, $en . $url . "\r\n" . $ar . $url);
    } catch (Throwable $e) { error_log('owTellUser: ' . $e->getMessage()); }
}

/* Approve: the waiting change goes live */
function owApproveChange(int $id, array $actor): bool {
    if (!owApprovalsReady()) return false;
    $st = getDB()->prepare("SELECT * FROM pending_changes WHERE id = :id AND status = 'pending'");
    $st->execute([':id' => $id]);
    $p = $st->fetch();
    if (!$p) return false;
    $d = json_decode((string) $p['data'], true) ?: [];
    $tid = (int) $p['target_id'];
    $db = getDB();
    $db->beginTransaction();
    try {
        if ($p['target_type'] === 'artwork') {
            $set = []; $args = [':id' => $tid];
            foreach (OW_ARTWORK_FIELDS as $f) if (array_key_exists($f, $d) && owHasColumn('artworks', $f)) { $set[] = "$f = :$f"; $args[":$f"] = $d[$f]; }
            if (array_key_exists('status', $d)) $set[] = $d['status'] === 'sold' ? 'sold_at = COALESCE(sold_at, NOW())' : 'sold_at = NULL';
            $oldImg = '';
            if (array_key_exists('image_url', $d)) { $q = $db->prepare('SELECT image_url FROM artworks WHERE id = :id'); $q->execute([':id' => $tid]); $oldImg = (string) $q->fetchColumn(); }
            if ($set) $db->prepare('UPDATE artworks SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($args);
            if ($oldImg !== '' && $oldImg !== (string) $d['image_url']) $GLOBALS['OW_APPROVE_OLD_IMG'] = $oldImg;   // deleted after the commit
        } elseif ($p['target_type'] === 'profile' && (array_key_exists('museum_setup', $d) || array_key_exists('museum_place', $d)) && ($mus = owMuseumOfUser($tid)) !== null) {
            /* a museum's place details go live only now (owner, 11 Dec 2026) */
            if (array_key_exists('museum_place', $d)) { require_once __DIR__ . '/museum_lib.php'; owMuseumPlaceApply($mus, (array) $d['museum_place']); $GLOBALS['OW_APPROVE_MUSEUM_PLACE'] = true; }
            /* a museum's ticket types and dates go live only now, one request after the other (owner, 16 Nov 2026) */
            require_once __DIR__ . '/booking_lib.php';
            foreach ((array) ($d['museum_setup'] ?? []) as $op) {
                $e = owMuseumSetupPost($mus, (array) $op, $actor);
                if ($e) owLog('museum_setup_skip', 'art_place', (int) $mus['id'], (string) ($op['do'] ?? '') . ': ' . $e[0], $actor);
            }
            if (array_key_exists('museum_setup', $d)) $GLOBALS['OW_APPROVE_MUSEUM'] = true;
        } elseif ($p['target_type'] === 'profile' && ($inst = owInstituteOfUser($tid)) !== null) {
            $set = []; $args = [':id' => (int) $inst['id']];
            foreach (OW_INSTITUTE_FIELDS as $f) if (array_key_exists($f, $d) && owHasColumn('institutes', $f)) { $set[] = "$f = :$f"; $args[":$f"] = $d[$f]; }
            if ($set) $db->prepare('UPDATE institutes SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($args);
            $GLOBALS['OW_APPROVE_INST'] = true;
        } elseif ($p['target_type'] === 'profile') {
            $oldPic = '';
            if (array_key_exists('profile_picture', $d)) {
                $q = $db->prepare('SELECT profile_picture FROM users WHERE id = :id'); $q->execute([':id' => $tid]); $oldPic = (string) $q->fetchColumn();
            }
            $set = []; $args = [':id' => $tid];
            foreach (OW_PUBLIC_PROFILE_FIELDS as $f) if (array_key_exists($f, $d) && owHasColumn('users', $f)) { $set[] = "$f = :$f"; $args[":$f"] = $d[$f]; }
            if (array_key_exists('artist_name', $d) && !array_key_exists('full_name_en', $d)) { /* nothing extra */ }
            if ($set) $db->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($args);
            if ($oldPic !== '' && $oldPic !== (string) ($d['profile_picture'] ?? '') && strpos($oldPic, 'uploads/profiles/') === 0 && is_file(__DIR__ . '/' . $oldPic)) @unlink(__DIR__ . '/' . $oldPic);
        } elseif ($p['target_type'] === 'article') {
            /* the photo-consent rule still applies: a spotlight with photos needs an active consent */
            $a = $db->prepare('SELECT type, cover_image_path, (SELECT COUNT(*) FROM article_images i WHERE i.article_id = a.id) AS imgs,
                                      (SELECT COUNT(*) FROM photo_consents c WHERE c.article_id = a.id AND c.withdrawn_at IS NULL) AS consents
                               FROM articles a WHERE a.id = :id');
            $a->execute([':id' => $tid]);
            $art = $a->fetch();
            if (!$art) throw new RuntimeException('article gone');
            if ($art['type'] === 'artist_spotlight' && ((string) $art['cover_image_path'] !== '' || (int) $art['imgs'] > 0) && (int) $art['consents'] === 0) {
                $db->rollBack();
                $GLOBALS['OW_APPROVE_ERR'] = 'consent';
                return false;
            }
            $db->prepare("UPDATE articles SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id = :id")->execute([':id' => $tid]);
        }
        $db->prepare("UPDATE pending_changes SET status = 'approved', decided_at = NOW(), decided_by = :by WHERE id = :id")
           ->execute([':by' => $actor['id'], ':id' => $id]);
        $db->commit();
        if ($p['target_type'] === 'profile' && array_key_exists('signature', $d)) {   // the signature goes on the certificates now
            require_once __DIR__ . '/sig_lib.php';
            owSigApprovePending($tid, (string) $d['signature']);
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('owApproveChange: ' . $e->getMessage());
        return false;
    }
    if (!empty($GLOBALS['OW_APPROVE_MUSEUM_PLACE'])) { owMuseumPlaceAfter((array) ($d['museum_place'] ?? [])); }   // the waiting photo and the replaced upload
    if (!empty($GLOBALS['OW_APPROVE_OLD_IMG'])) { owDeletePendingArtworkPhoto((string) $GLOBALS['OW_APPROVE_OLD_IMG']); unset($GLOBALS['OW_APPROVE_OLD_IMG']); }   // the replaced photo, once nothing uses it
    /* the certificate follows the approved details (same number), or is made now if it was waiting for them */
    if ($p['target_type'] === 'artwork' && function_exists('owRefreshCertificate')) {
        try { owRefreshCertificate($tid); } catch (Throwable $e) { error_log('owRefreshCertificate: ' . $e->getMessage()); }
    }
    owLog('change_approve', $p['target_type'], $tid, '', $actor);
    if ($p['target_type'] === 'article' && ($art = owArticleOfArtist($tid, (int) $p['user_id']))) {
        owTellUser((int) $p['user_id'], 'Your article is published · تم نشر مقالك',
            'Good news: your article "' . $art['title_en'] . '" is approved and now published on ERTSSAM. Thank you for sharing it.',
            'خبر جميل: تمت الموافقة على مقالك «' . $art['title_ar'] . '» وهو منشور الآن في ارتسام. شكرا لمشاركتك.',
            'article.php?slug=' . rawurlencode((string) $art['slug']));
        return true;
    }
    $musPlace = !empty($GLOBALS['OW_APPROVE_MUSEUM_PLACE']); unset($GLOBALS['OW_APPROVE_MUSEUM_PLACE']);
    [$what, $whatAr] = array_keys($d) === ['signature'] ? ['signature', 'توقيعك'] : (!empty($GLOBALS['OW_APPROVE_MUSEUM']) ? ($musPlace ? ['museum details, ticket types and dates', 'بيانات متحفك وأنواع التذاكر والتواريخ'] : ['ticket types and dates', 'أنواع التذاكر والتواريخ']) : ($musPlace ? ['museum details', 'بيانات متحفك'] : owChangeWords($p['target_type'])));
    owTellUser((int) $p['user_id'], 'Approved · تمت الموافقة',
        "Good news: the changes to your $what are approved and now visible on ERTSSAM.",
        "خبر جميل: تمت الموافقة على التعديلات على {$whatAr}، وهي ظاهرة الآن في ارتسام.",
        array_keys($d) === ['signature'] ? 'signature.php' : ($musPlace ? 'museum_dashboard.php?tab=place' : (!empty($GLOBALS['OW_APPROVE_MUSEUM']) ? 'museum_dashboard.php?tab=setup' : (!empty($GLOBALS['OW_APPROVE_INST']) ? 'institute_dashboard.php?tab=profile' : ($p['target_type'] === 'profile' ? 'artist_dashboard.php?id=' . $tid : ($p['target_type'] === 'artwork' ? 'artwork.php?id=' . $tid : 'admin_articles.php'))))));
    return true;
}

/* Reject: the waiting change is dropped, visitors keep the approved version */
function owRejectChange(int $id, string $reason, array $actor): bool {
    $reason = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $reason)), 0, 500);
    if ($reason === '' || !owApprovalsReady()) return false;
    $st = getDB()->prepare("SELECT * FROM pending_changes WHERE id = :id AND status = 'pending'");
    $st->execute([':id' => $id]);
    $p = $st->fetch();
    if (!$p) return false;
    $d = json_decode((string) $p['data'], true) ?: [];
    getDB()->prepare("UPDATE pending_changes SET status = 'rejected', reason = :r, decided_at = NOW(), decided_by = :by WHERE id = :id")
           ->execute([':r' => $reason, ':by' => $actor['id'], ':id' => $id]);
    if (!empty($d['profile_picture'])) owDeletePendingFile((string) $d['profile_picture']);
    if (!empty($d['image_url'])) owDeletePendingArtworkPhoto((string) $d['image_url']);
    if ($p['target_type'] === 'profile' && array_key_exists('signature', $d)) { require_once __DIR__ . '/sig_lib.php'; owSigRemove((string) (int) $p['target_id'], true); }
    if (!empty($d['museum_place']['photo'])) { require_once __DIR__ . '/museum_lib.php'; owMuseumPhotoDelete((string) $d['museum_place']['photo']); }
    owLog('change_reject', $p['target_type'], (int) $p['target_id'], $reason, $actor);
    if ($p['target_type'] === 'article' && ($art = owArticleOfArtist((int) $p['target_id'], (int) $p['user_id']))) {
        owTellUser((int) $p['user_id'], 'About your article · بخصوص مقالك',
            'Thank you for your article "' . $art['title_en'] . "\". It was not approved yet. The reason: $reason\r\nYou can change it and send it again.",
            'شكرا لمقالك «' . $art['title_ar'] . "». لم تتم الموافقة عليه بعد. السبب: $reason\r\nيمكنك تعديله وإرساله مرة أخرى.",
            'my_articles.php?edit=' . (int) $p['target_id']);
        return true;
    }
    $isMus = array_key_exists('museum_setup', $d) || array_key_exists('museum_place', $d);
    [$what, $whatAr] = array_keys($d) === ['signature'] ? ['signature', 'توقيعك'] : ($isMus ? (array_key_exists('museum_setup', $d) ? (array_key_exists('museum_place', $d) ? ['museum details, ticket types and dates', 'بيانات متحفك وأنواع التذاكر والتواريخ'] : ['ticket types and dates', 'أنواع التذاكر والتواريخ']) : ['museum details', 'بيانات متحفك']) : owChangeWords($p['target_type']));
    owTellUser((int) $p['user_id'], 'About your changes · بخصوص تعديلاتك',
        "The changes to your $what were not approved. The reason: $reason\r\nVisitors still see the approved version. You can make the changes again.",
        "لم تتم الموافقة على التعديلات على {$whatAr}. السبب: $reason\r\nما زال الزوار يرون النسخة المعتمدة. يمكنك إعادة التعديل.",
        $isMus ? 'museum_dashboard.php?tab=' . (array_key_exists('museum_setup', $d) ? 'setup' : 'place') : ($p['target_type'] === 'artwork' ? 'artist_studio.php' : (array_keys($d) === ['signature'] ? 'signature.php' : 'edit_profile.php')));
    return true;
}

/* An article written by this artist or institute (my_articles.php), or null (a team member's article) */
function owArticleOfArtist(int $articleId, int $userId): ?array {
    try {
        $st = getDB()->prepare("SELECT a.title_en, a.title_ar, a.slug FROM articles a JOIN users u ON u.id = a.author_user_id
                                WHERE a.id = :a AND a.author_user_id = :u AND u.role IN ('artist', 'institute')");
        $st->execute([':a' => $articleId, ':u' => $userId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

function owChangeWords(string $type): array {
    return ['artwork' => ['artwork', 'عملك'], 'profile' => ['profile', 'ملفك'], 'article' => ['article', 'المقال']][$type] ?? ['work', 'عملك'];
}

/* Turn down a new artist account with a reason (the account stays, not approved) */
function owRejectArtistAccount(int $userId, string $reason, array $actor): bool {
    $reason = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $reason)), 0, 500);
    if ($reason === '') return false;
    $st = getDB()->prepare("SELECT 1 FROM users WHERE id = :id AND role = 'artist' AND is_approved = 0");
    $st->execute([':id' => $userId]);
    if (!$st->fetchColumn()) return false;
    owLog('user_reject', 'user', $userId, $reason, $actor);
    require_once __DIR__ . '/identity_lib.php'; owIdDecide($userId, 'refused', $reason);   // a refused sign-up: the keeping clock starts (27 Nov 2026)
    owTellUser($userId, 'About your ERTSSAM artist account · بخصوص حسابك',
        "Thank you for joining ERTSSAM. Your artist account was not approved yet. The reason: $reason\r\nReply to this email if you have questions.",
        "شكرا لانضمامك إلى ارتسام. لم تتم الموافقة على حسابك كفنان بعد. السبب: $reason\r\nرد على هذه الرسالة إن كان لديك سؤال.");
    return true;
}

/* Approve a new artist account and tell them */
function owApproveArtistAccount(int $userId, array $actor): bool {
    $st = getDB()->prepare("UPDATE users SET is_approved = 1 WHERE id = :id AND role = 'artist' AND is_approved = 0");
    $st->execute([':id' => $userId]);
    if ($st->rowCount() < 1) return false;
    owLog('user_approve', 'user', $userId, '', $actor);
    require_once __DIR__ . '/identity_lib.php'; owIdDecide($userId, 'approved');
    owTellUser($userId, 'Welcome to ERTSSAM · أهلا بك في ارتسام',
        'Your artist account is approved. Your profile is now visible, and you can start your first artwork.',
        'تمت الموافقة على حسابك كفنان. ملفك ظاهر الآن، ويمكنك البدء بعملك الأول.', 'artist_studio.php');
    return true;
}

/* For the artist's own pages: the latest decision or waiting change per thing.
   Returns ['artwork:12' => ['state' => 'pending'|'rejected'|'approved', 'reason' => '…'], 'profile:5' => …] */
function owMyChanges(int $userId): array {
    if (!owApprovalsReady()) return [];
    $st = getDB()->prepare("SELECT target_type, target_id, status, reason FROM pending_changes
                            WHERE user_id = :u AND status <> 'replaced' ORDER BY id ASC");
    $st->execute([':u' => $userId]);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[$r['target_type'] . ':' . (int) $r['target_id']] = ['state' => $r['status'], 'reason' => (string) $r['reason']];
    return $out;
}
