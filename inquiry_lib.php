<?php
require_once __DIR__ . '/er_paths.php';   // owContactEmail()
/* =====================================================================
 *  inquiry_lib.php — "I'm Interested" requests from the Gallery.
 *  A visitor leaves name, phone and email on an artwork; it is saved in
 *  artwork_inquiries and emailed to the ERTSSAM team.
 *  The table is created automatically the first time it is needed.
 *  Used by inquire.php (saving) and admin.php (Inquiries tab).
 * ===================================================================== */

define('OW_INQUIRY_TO', owContactEmail());   // who receives every new inquiry (one setting: er_paths.php)

/* Creates the table once (safe to call every time). */
function owEnsureInquiryTable(): void {
    static $done = false;
    if ($done) return;
    getDB()->exec(
        "CREATE TABLE IF NOT EXISTS artwork_inquiries (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            artwork_id  INT UNSIGNED NOT NULL,
            artist_id   INT UNSIGNED NOT NULL,
            buyer_name  VARCHAR(120) NOT NULL,
            buyer_phone VARCHAR(40)  NOT NULL,
            buyer_email VARCHAR(190) NOT NULL,
            created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_inq_artwork (artwork_id),
            KEY idx_inq_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

/* Checks the three fields. Returns [clean values, error code or ''] */
function owCheckInquiry(array $in): array {
    $one = fn($k, $max) => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string) ($in[$k] ?? ''))), 0, $max);
    $v = ['name' => $one('name', 120), 'phone' => $one('phone', 40), 'email' => strtolower($one('email', 190))];
    if ($v['name'] === '' || $v['phone'] === '' || $v['email'] === '') return [$v, 'required'];
    if (mb_strlen($v['name']) < 2)                                     return [$v, 'name'];
    if (!preg_match('/^\+?[0-9][0-9 \-()]{6,29}$/', $v['phone']))      return [$v, 'phone'];
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL))               return [$v, 'email'];
    return [$v, ''];
}

/* The artwork a visitor may ask about: approved, for sale, finished, artist not banned. */
function owInquiryArtwork(int $id): ?array {
    if ($id <= 0) return null;
    $st = getDB()->prepare(
        "SELECT a.id, a.artist_id, a.title_en, a.title_ar, a.price, " . (function_exists('owHasColumn') && owHasColumn('artworks', 'size_code') ? "a.size_code, a.orientation, " : "") . owArtistNameSql('u') . "
         FROM artworks a JOIN users u ON u.id = a.artist_id
         WHERE a.id = :id AND a.is_approved = 1 AND a.status IN ('available','auction') AND u.is_banned = 0"
         . owNotDraftSql('a') . owNoTestSql('u.id') . ' LIMIT 1'
    );
    $st->execute([':id' => $id]);
    return $st->fetch() ?: null;
}

/* Saves one inquiry and emails the team. Returns true when it was saved.
   $buyerId: the signed-in buyer's account (0 for guests), so the request
   shows in their Collector dashboard. */
function owSaveInquiry(array $aw, array $v, int $buyerId = 0): bool {
    owEnsureInquiryTable();
    /* the same person asking about the same artwork twice in a day is saved once */
    $dup = getDB()->prepare('SELECT 1 FROM artwork_inquiries WHERE artwork_id = :a AND buyer_email = :e
                             AND created_at > (NOW() - INTERVAL 1 DAY) LIMIT 1');
    $dup->execute([':a' => (int) $aw['id'], ':e' => $v['email']]);
    if ($dup->fetchColumn()) return true;

    $withBuyer = $buyerId > 0 && function_exists('owHasColumn') && owHasColumn('artwork_inquiries', 'buyer_id');
    getDB()->prepare('INSERT INTO artwork_inquiries (artwork_id, artist_id, buyer_name, buyer_phone, buyer_email' . ($withBuyer ? ', buyer_id' : '') . ')
                      VALUES (:a, :ar, :n, :p, :e' . ($withBuyer ? ', :b' : '') . ')')
           ->execute([':a' => (int) $aw['id'], ':ar' => (int) $aw['artist_id'],
                      ':n' => $v['name'], ':p' => $v['phone'], ':e' => $v['email']] + ($withBuyer ? [':b' => $buyerId] : []));
    $newId = (int) getDB()->lastInsertId();
    try {   // Bashro Sales (only when the door key is in config.php)
        require_once __DIR__ . '/bashro_send.php';
        owBashroInquiry($aw, $v, (($_POST['lang'] ?? '') === 'ar') ? 'ar' : 'en');
    } catch (Throwable $e) { error_log('bashro inquiry: ' . $e->getMessage()); }
    if (function_exists('owLog')) {
        owLog('inquiry_sent', 'inquiry', $newId, 'artwork ' . (int) $aw['id'],
              $buyerId > 0 ? ['type' => 'buyer', 'id' => $buyerId] : ['type' => 'guest', 'id' => null]);
    }

    $host = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? OW_SITE_HOST)) ?: OW_SITE_HOST;
    owNotifyArtistOfInterest($aw, $host);
    $body = "New interest in an artwork on ERTSSAM\r\n"
          . "اهتمام جديد بعمل فني على ارتسام\r\n\r\n"
          . 'Artwork / العمل: ' . $aw['title_en'] . ' · ' . $aw['title_ar'] . "\r\n"
          . 'Artist / الفنان: ' . $aw['artist_en'] . "\r\n"
          . 'Price / السعر: ' . number_format((float) $aw['price']) . " SAR\r\n"
          . 'Link: https://' . $host . '/marketplace.php#artwork-' . (int) $aw['id'] . "\r\n\r\n"
          . 'Collector name / الاسم: ' . $v['name'] . "\r\n"
          . 'Phone / الهاتف: ' . $v['phone'] . "\r\n"
          . 'Email / البريد: ' . $v['email'] . "\r\n\r\n"
          . "All inquiries: https://$host/admin.php#inquiries\r\n";
    if (!owSendMail(OW_INQUIRY_TO, 'ERTSSAM - New inquiry: ' . $aw['title_en'], $body)) {
        error_log('inquiry: email to the team failed for artwork ' . (int) $aw['id']);   // still saved; shows in admin
    }
    /* a short "we received your request" email to the visitor, in both languages (owner, 8 Nov 2026) */
    try {
        require_once __DIR__ . '/request_lib.php';
        $artEn = (string) ($aw['artist_en'] ?? ''); $artAr = (string) (($aw['artist_ar'] ?? '') ?: $artEn);
        owReqTellBuyer($v['email'], 'We received your request · وصلنا طلبك',
            'Thank you, ' . $v['name'] . '. We received your interest in "' . $aw['title_en'] . '" by ' . $artEn . '. The ERTSSAM team will contact you soon about this artwork. Nothing is charged yet.',
            'شكرا يا ' . $v['name'] . '. وصلنا اهتمامك بعمل «' . (($aw['title_ar'] ?? '') ?: $aw['title_en']) . '» للفنان ' . $artAr . '. سيتواصل معك فريق ارتسام قريبا بخصوص هذا العمل. لا يُدفع أي مبلغ الآن.',
            'artwork.php?id=' . (int) $aw['id']);
    } catch (Throwable $e) { error_log('inquiry: visitor email: ' . $e->getMessage()); }
    return true;
}

/* All inquiries for the admin panel, newest first. */
function owListInquiries(int $limit = 500): array {
    owEnsureInquiryTable();
    $st = getDB()->prepare(
        "SELECT q.*, a.title_en, a.title_ar, " . owArtistNameSql('u') . "
         FROM artwork_inquiries q
         LEFT JOIN artworks a ON a.id = q.artwork_id
         LEFT JOIN users u ON u.id = q.artist_id
         ORDER BY q.created_at DESC, q.id DESC LIMIT :lim"
    );
    $st->bindValue(':lim', $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

/* Tells the artist that someone is interested, without any buyer details
   (ERTSSAM is the middle party). Only when the artist kept the
   "Tell me when someone is interested" choice on (My Studio → Account). */
function owNotifyArtistOfInterest(array $aw, string $host): void {
    try {
        $hasPref = function_exists('owHasColumn') && owHasColumn('users', 'notify_inquiries');
        $st = getDB()->prepare('SELECT email' . ($hasPref ? ', notify_inquiries' : '') . ' FROM users WHERE id = :id AND role = \'artist\' LIMIT 1');
        $st->execute([':id' => (int) $aw['artist_id']]);
        $a = $st->fetch();
        if (!$a || ($hasPref && (int) $a['notify_inquiries'] !== 1) || !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) return;
        $body = "Good news: someone is interested in your artwork \"" . $aw['title_en'] . "\" on ERTSSAM.\r\n"
              . "Our team will talk to them and keep you posted. Collector details stay with ERTSSAM.\r\n"
              . "See your numbers: https://$host/artist_studio.php\r\n\r\n"
              . "خبر جميل: هناك من يهتم بعملك «" . $aw['title_ar'] . "» في ارتسام.\r\n"
              . "سيتواصل فريقنا معه ويطلعك على المستجدات. تبقى بيانات المقتني لدى ارتسام.\r\n"
              . "شاهد أرقامك: https://$host/artist_studio.php\r\n\r\n"
              . "To stop these emails: My Studio → Account. لإيقاف هذه الرسائل: مرسمي ← الحساب.\r\n";
        if (!owSendMail((string) $a['email'], 'Someone loves your work · هناك من أعجبه عملك', $body)) {
            error_log('inquiry: notice to the artist failed for artwork ' . (int) $aw['id']);
        }
    } catch (Throwable $e) { error_log('owNotifyArtistOfInterest: ' . $e->getMessage()); }
}
