<?php
/* ---------------------------------------------------------------------
 *  TEST accounts (owner, 13 Dec 2026)
 *  Four approved accounts the owner signs in with to see each dashboard:
 *  one artist, one collector, one art institute and one museum, all named
 *  TEST and with emails test-<role>@ertssam.com. They are hidden from the
 *  public site (Gallery, artwork pages, Art Styles, Art Map, Art Institutes,
 *  articles, the verify page, the sitemap), from the counts and statistics,
 *  from every email (nothing is sent to or because of them) and from Bashro.
 *
 *  Which accounts are test accounts is ONE setting: site_settings
 *  'test_accounts' = {"users":[ids], "emails":[...], "institutes":[ids],
 *  "places":[ids]}. No table or column was added.
 *  Made once by a temporary locked page (the owner types the one password);
 *  removed with one click: Owner settings → "Delete all test accounts".
 * ------------------------------------------------------------------- */

const OW_TEST_ROLES = [
    'artist'    => ['TEST Artist', 'TEST فنان'],
    'collector' => ['TEST Collector', 'TEST مقتني'],
    'institute' => ['TEST Institute', 'TEST معهد'],
    'museum'    => ['TEST Museum', 'TEST متحف'],
];

function owTestEmailOf(string $role): string { return 'test-' . $role . '@' . (defined('OW_SITE_HOST') ? OW_SITE_HOST : 'ertssam.com'); }

/* The list, read once per page */
function owTestAccounts(bool $fresh = false): array {
    static $c = null;
    if ($c !== null && !$fresh) return $c;
    $c = ['users' => [], 'emails' => [], 'institutes' => [], 'places' => []];
    try {
        $st = getDB()->prepare('SELECT setting_value FROM site_settings WHERE setting_key = :k');
        $st->execute([':k' => 'test_accounts']);
        $v = $st->fetchColumn();
        $j = $v === false ? null : json_decode((string) $v, true);
        if (is_array($j)) {
            foreach (['users', 'institutes', 'places'] as $k) $c[$k] = array_values(array_unique(array_filter(array_map('intval', (array) ($j[$k] ?? [])))));
            foreach ((array) ($j['emails'] ?? []) as $e) { $e = strtolower(trim((string) $e)); if ($e !== '') $c['emails'][] = $e; }
        }
    } catch (Throwable $e) {}
    return $c;
}
function owTestUserIds(): array { return owTestAccounts()['users']; }
function owIsTestUser($id): bool { return (int) $id > 0 && in_array((int) $id, owTestUserIds(), true); }
function owIsTestInstitute($id): bool { return (int) $id > 0 && in_array((int) $id, owTestAccounts()['institutes'], true); }
function owIsTestEmail(string $email): bool { $e = strtolower(trim($email)); return $e !== '' && in_array($e, owTestAccounts()['emails'], true); }
/* SQL pieces: " AND col NOT IN (…)", or '' while there are no test accounts */
function owNoTestSql(string $col): string { $ids = owTestUserIds(); return $ids ? ' AND ' . $col . ' NOT IN (' . implode(',', $ids) . ')' : ''; }
function owNoTestInstSql(string $col): string { $ids = owTestAccounts()['institutes']; return $ids ? ' AND ' . $col . ' NOT IN (' . implode(',', $ids) . ')' : ''; }
/* Is the person signed in right now a test account? (then no admin alert, no Bashro message, no statistics) */
function owActingAsTest(): bool {
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    return $uid > 0 && owIsTestUser($uid);
}

/* ---------------- make the four accounts (temporary locked page only) ---------------- */
function owTestCreate(string $password): array {
    $db = getDB();
    $have = owTestAccounts(true);
    if ($have['users']) return ['already' => true] + $have;
    $hash = function_exists('hashPassword') ? hashPassword($password) : password_hash($password, PASSWORD_DEFAULT);
    $withLang = owHasColumn('users', 'preferred_lang');
    $out = ['users' => [], 'emails' => [], 'institutes' => [], 'places' => []];
    $db->beginTransaction();
    try {
        foreach (OW_TEST_ROLES as $role => [$en, $ar]) {
            $email = owTestEmailOf($role);
            $chk = $db->prepare('SELECT id FROM users WHERE email = :e'); $chk->execute([':e' => $email]);
            if ($chk->fetchColumn()) throw new RuntimeException('email already used: ' . $email);
            $cols = ['email' => $email, 'password' => $hash, 'full_name_en' => $en, 'full_name_ar' => $ar, 'phone' => '', 'role' => $role,
                     'is_verified' => 1, 'is_approved' => 1, 'verification_token' => null, 'verification_expires' => null];
            if ($role === 'artist') $cols['artist_name'] = $en;
            if ($withLang) $cols['preferred_lang'] = 'en';
            $db->prepare('INSERT INTO users (' . implode(', ', array_keys($cols)) . ') VALUES (:' . implode(', :', array_keys($cols)) . ')')
               ->execute(array_combine(array_map(fn($k) => ':' . $k, array_keys($cols)), array_values($cols)));
            $uid = (int) $db->lastInsertId();
            $out['users'][] = $uid; $out['emails'][] = $email;
            if ($role === 'institute') {
                $ic = ['user_id' => $uid, 'name_en' => $en, 'name_ar' => $ar, 'city_en' => 'Riyadh', 'city_ar' => 'الرياض',
                       'description_en' => 'Test account for the owner. Never shown to visitors', 'description_ar' => 'حساب تجريبي للمالك، لا يظهر للزوار',
                       'contact_email' => $email, 'contact_phone' => '', 'website_url' => '', 'logo_path' => '', 'is_active' => 1];
                if (owHasColumn('institutes', 'via_signup')) $ic['via_signup'] = 1;
                if (owHasColumn('institutes', 'legal_name')) $ic['legal_name'] = $en;
                $db->prepare('INSERT INTO institutes (' . implode(', ', array_keys($ic)) . ') VALUES (:' . implode(', :', array_keys($ic)) . ')')
                   ->execute(array_combine(array_map(fn($k) => ':' . $k, array_keys($ic)), array_values($ic)));
                $out['institutes'][] = (int) $db->lastInsertId();
            }
            if ($role === 'museum' && owHasColumn('art_places', 'user_id')) {
                /* a DRAFT place: visitors never see drafts */
                $db->prepare("INSERT INTO art_places (kind, status, name_en, name_ar, city_en, city_ar, region, desc_en, desc_ar, phone, confidence, src_ref, user_id)
                              VALUES ('museum', 'draft', :ne, :na, 'Riyadh', 'الرياض', 'riyadh', 'Test account for the owner. Never shown to visitors', 'حساب تجريبي للمالك، لا يظهر للزوار', '', 'low', :src, :u)")
                   ->execute([':ne' => $en, ':na' => $ar, ':src' => 'test-museum-' . $uid, ':u' => $uid]);
                $pid = (int) $db->lastInsertId();
                $out['places'][] = $pid;
                if (owHasTable('museum_signups')) {
                    $db->prepare('DELETE FROM museum_signups WHERE user_id = :u')->execute([':u' => $uid]);   // only an old leftover row could have this new account's number
                    $db->prepare("INSERT INTO museum_signups (user_id, name_en, name_ar, legal_name, city_en, city_ar, contact_person, place_id, status, decided_at)
                                  VALUES (:u, :ne, :na, :ne2, 'Riyadh', 'الرياض', :ne3, :p, 'approved', NOW())")
                       ->execute([':u' => $uid, ':ne' => $en, ':na' => $ar, ':ne2' => $en, ':ne3' => $en, ':p' => $pid]);
                }
            }
        }
        $db->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = :v2')
           ->execute([':k' => 'test_accounts', ':v' => json_encode($out), ':v2' => json_encode($out)]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    owTestAccounts(true);
    if (function_exists('owLog')) owLog('test_accounts_made', null, null, implode(', ', $out['emails']), ['type' => 'admin', 'id' => null]);
    return $out;
}

/* ---------------- "Delete all test accounts" (Owner settings, launch day) ---------------- */
function owTestDeleteAll(): array {
    $t = owTestAccounts(true);
    $db = getDB();
    $ids = $t['users'];
    $n = ['users' => 0, 'artworks' => 0];
    $run = function (string $sql, array $p = []) use ($db): void { try { $db->prepare($sql)->execute($p); } catch (Throwable $e) { error_log('owTestDeleteAll: ' . $e->getMessage()); } };
    $has = fn(string $tb, string $c = '') => owHasTable($tb) && ($c === '' || owHasColumn($tb, $c));
    foreach ($ids as $uid) {
        /* their artworks, with every photo and line that belongs to them (test certificates are deleted too: they were never real) */
        $aw = $db->prepare('SELECT id, image_url FROM artworks WHERE artist_id = :u'); $aw->execute([':u' => $uid]);
        foreach ($aw->fetchAll() as $a) {
            $aid = (int) $a['id'];
            foreach (owGetStages($aid) as $s) owDeleteStageFile((string) $s['photo_path']);
            foreach (['artwork_stages', 'artwork_colors', 'favorites', 'certificates', 'artwork_inquiries'] as $tb) if ($has($tb, 'artwork_id')) $run("DELETE FROM `$tb` WHERE artwork_id = :a", [':a' => $aid]);
            $run("DELETE FROM pending_changes WHERE target_type = 'artwork' AND target_id = :a", [':a' => $aid]);
            $img = (string) $a['image_url'];
            if (strpos($img, 'uploads/artworks/') === 0 && is_file(__DIR__ . '/' . $img)) @unlink(__DIR__ . '/' . $img);
            $run('DELETE FROM artworks WHERE id = :a', [':a' => $aid]);
            $n['artworks']++;
        }
        /* everything else that names the account */
        foreach ([['portfolio_images', 'artist_id'], ['favorites', 'user_id'], ['sessions', 'user_id'], ['shipping_addresses', 'user_id'], ['pending_changes', 'user_id'],
                  ['artist_follows', 'artist_id'], ['artist_follows', 'collector_id'], ['bank_details', 'user_id'], ['crm_people', 'user_id'], ['sent_messages', 'user_id'],
                  ['notifications', 'user_id'], ['articles', 'author_user_id'], ['artist_workshop_requests', 'artist_id'], ['commission_nda', 'artist_id'],
                  ['gift_requests', 'user_id'], ['commissions', 'user_id'], ['commissions', 'artist_id'], ['course_registrations', 'user_id'], ['museum_tickets', 'user_id'],
                  ['museum_signups', 'user_id'], ['booking_payments', 'user_id'], ['auction_waitlist', 'user_id'], ['purchases', 'collector_id'], ['payouts', 'artist_id']] as [$tb, $c]) {
            if ($has($tb, $c)) $run("DELETE FROM `$tb` WHERE `$c` = :u", [':u' => $uid]);
        }
        if ($has('artist_workshops', 'artist_id')) {
            if ($has('workshop_bookings', 'workshop_id')) $run('DELETE FROM workshop_bookings WHERE workshop_id IN (SELECT id FROM artist_workshops WHERE artist_id = :u)', [':u' => $uid]);
            $run('DELETE FROM artist_workshops WHERE artist_id = :u', [':u' => $uid]);
        }
        if ($has('orders', 'id')) {
            foreach (['order_events', 'order_complaints'] as $tb) if ($has($tb, 'order_id')) $run("DELETE FROM `$tb` WHERE order_id IN (SELECT id FROM orders WHERE buyer_user_id = :u OR artist_id = :u2)", [':u' => $uid, ':u2' => $uid]);
            $run('DELETE FROM orders WHERE buyer_user_id = :u OR artist_id = :u2', [':u' => $uid, ':u2' => $uid]);
        }
        if ($has('identity_checks', 'user_id')) {
            require_once __DIR__ . '/identity_lib.php';
            $ic = $db->prepare('SELECT id FROM identity_checks WHERE user_id = :u'); $ic->execute([':u' => $uid]);
            foreach ($ic->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                if ($has('identity_photos', 'check_id')) {
                    $ph = $db->prepare('SELECT file_name FROM identity_photos WHERE check_id = :c'); $ph->execute([':c' => (int) $cid]);
                    foreach ($ph->fetchAll(PDO::FETCH_COLUMN) as $f) if (function_exists('owIdDeleteFile')) owIdDeleteFile((string) $f);
                    $run('DELETE FROM identity_photos WHERE check_id = :c', [':c' => (int) $cid]);
                }
            }
            $run('DELETE FROM identity_checks WHERE user_id = :u', [':u' => $uid]);
        }
        /* invoices are accounting records: kept (so the numbers keep no gap), only the link to the account goes */
        if ($has('invoices', 'user_id')) $run('UPDATE invoices SET user_id = NULL WHERE user_id = :u', [':u' => $uid]);
        if ($has('certificates', 'owner_user_id')) $run('UPDATE certificates SET owner_user_id = NULL WHERE owner_user_id = :u', [':u' => $uid]);
        if ($has('artwork_inquiries', 'buyer_id')) $run('UPDATE artwork_inquiries SET buyer_id = NULL WHERE buyer_id = :u', [':u' => $uid]);
    }
    /* the test institute, its courses and bookings */
    foreach ($t['institutes'] as $iid) {
        if ($has('courses', 'institute_id')) {
            if ($has('course_registrations', 'course_id')) $run('DELETE FROM course_registrations WHERE course_id IN (SELECT id FROM courses WHERE institute_id = :i)', [':i' => $iid]);
            $run("DELETE FROM pending_changes WHERE target_type = 'course' AND target_id IN (SELECT id FROM courses WHERE institute_id = :i)", [':i' => $iid]);
            $run('DELETE FROM courses WHERE institute_id = :i', [':i' => $iid]);
        }
        if ($has('course_leads', 'institute_id')) $run('DELETE FROM course_leads WHERE institute_id = :i', [':i' => $iid]);
        if ($has('partner_payouts', 'payee_kind')) $run("DELETE FROM partner_payouts WHERE payee_kind = 'institute' AND payee_id = :i", [':i' => $iid]);
        $run('DELETE FROM institutes WHERE id = :i', [':i' => $iid]);
    }
    /* the test museum's draft place and its ticket set-up */
    foreach ($t['places'] as $pid) {
        foreach (['museum_ticket_types', 'museum_ticket_dates', 'museum_tickets', 'museum_signups', 'art_place_claims', 'course_leads'] as $tb) if ($has($tb, 'place_id')) $run("DELETE FROM `$tb` WHERE place_id = :p", [':p' => $pid]);
        if ($has('partner_payouts', 'payee_kind')) $run("DELETE FROM partner_payouts WHERE payee_kind = 'museum' AND payee_id = :p", [':p' => $pid]);
        $run("DELETE FROM art_places WHERE id = :p AND status = 'draft'", [':p' => $pid]);
    }
    foreach ($ids as $uid) { $run('DELETE FROM users WHERE id = :u', [':u' => $uid]); $n['users']++; }
    foreach ($t['emails'] as $e) if ($has('login_attempts', 'email')) $run('DELETE FROM login_attempts WHERE email = :e', [':e' => $e]);
    $run('DELETE FROM site_settings WHERE setting_key = :k', [':k' => 'test_accounts']);
    $GLOBALS['OW_SETTINGS_CACHE'] = [];
    owTestAccounts(true);
    if (function_exists('owLog')) owLog('test_accounts_deleted', null, null, $n['users'] . ' accounts, ' . $n['artworks'] . ' artworks', ['type' => 'admin', 'id' => null]);
    return $n;
}
