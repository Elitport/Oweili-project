<?php
/* TEMPORARY (owner, 11 Dec 2026, evening): go-live helper for the one sign-in, the 4 Join cards and the museum sign-up.
   Locked by a secret key; removed straight after.
   ?a=check · ?a=files · ?a=backup · ?a=errors · ?a=restore&f=db-...sql.gz
   ?a=schema (a fresh full backup, then museum_signup.sql: only adds, safe twice)
   ?a=cert (read only: the TEST certificate OW-2026-CDC9-6VCY) · ?a=certdel (a fresh full backup, then that one TEST certificate is deleted, once; owner's one-time exception)
   ?a=mailtest (one email from noreply@ertssam.com to a fresh mail-tester.com address, once) · ?a=mailscore&id=test-... (reads its score) */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/platform_lib.php';
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(900); @ini_set('memory_limit', '768M');
$db = getDB();
$a = (string) ($_GET['a'] ?? 'check');
$root = __DIR__;
$walk = function (array $skipTop) use ($root): array {
    $out = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if (!$f->isFile()) continue; $rel = substr($f->getPathname(), strlen($root) + 1);
        $top = explode('/', $rel)[0]; if (in_array($top, $skipTop, true)) continue; $out[] = $rel; }
    sort($out); return $out; };
$setting = function (string $k) use ($db) { $s = $db->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ?'); $s->execute([$k]); $v = $s->fetchColumn(); return $v === false ? '(not set)' : (string) $v; };
$show = function () use ($db, $setting) {
    foreach (['users', 'artworks', 'activity_log', 'institutes', 'courses', 'course_registrations', 'orders', 'certificates', 'art_places', 'articles', 'workshop_bookings', 'museum_tickets'] as $t) {
        try { echo $t, ': ', $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), "\n"; } catch (Throwable $e) { echo $t, ': missing', "\n"; } }
    foreach (['vat', 'commission_rate', 'course_commission', 'courses_on', 'payments_enabled', 'artist_workshops_on', 'bookings_on', 'demo_content', 'museums_signup_on'] as $k) echo 'setting ', $k, ': ', $setting($k), "\n";
    echo 'brand: ', defined('OW_BRAND_EN') ? OW_BRAND_EN : '(old code)', ' · host: ', defined('OW_SITE_HOST') ? OW_SITE_HOST : '(old code)', ' · smtp user: ', defined('SMTP_USER') ? SMTP_USER : '-', "\n";
};
$backup = function () use ($db, $root, $walk): bool {
    $dir = $root . '/.backups'; if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    $stamp = gmdate('Ymd-His'); $dbName = preg_replace('/[^a-z0-9_]/i', '', (string) $db->query('SELECT DATABASE()')->fetchColumn());
    $file = "$dir/db-$dbName-$stamp.sql.gz"; $gz = gzopen($file, 'wb6'); if (!$gz) { echo "database backup FAILED\n"; return false; }
    gzwrite($gz, "-- full backup " . gmdate('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    $tables = $db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN); $rows = 0;
    foreach ($tables as $t) { $t = str_replace('`', '', (string) $t); $c = $db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
        gzwrite($gz, "\nDROP TABLE IF EXISTS `$t`;\n" . $c[1] . ";\n"); $st = $db->query("SELECT * FROM `$t`");
        while ($r = $st->fetch(PDO::FETCH_NUM)) { gzwrite($gz, "INSERT INTO `$t` VALUES (" . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string) $v), $r)) . ");\n"); $rows++; } }
    gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS=1;\n"); gzclose($gz);
    if (filesize($file) < 500) { echo "database backup FAILED (too small)\n"; return false; }
    echo "database backup ok: .backups/", basename($file), " (", count($tables), " tables, $rows rows, ", filesize($file), " bytes)\n";
    /* files: everything except the backups folder itself and the picture copies (they are made again by themselves) */
    $tar = "$dir/files-$stamp.tar.gz"; $g = gzopen($tar, 'wb6'); if (!$g) { echo "files backup FAILED\n"; return false; }
    $n = 0; $bytes = 0;
    foreach ($walk(['.backups']) as $rel) {
        if (strpos($rel, 'uploads/thumbs/') === 0) continue;
        $path = "$root/$rel"; $size = (int) @filesize($path); $fh = @fopen($path, 'rb'); if (!$fh) { echo "cannot read $rel\n"; continue; }
        $name = $rel; $prefix = '';
        if (strlen($name) > 100) { $cut = strrpos(substr($name, 0, 155), '/'); if ($cut === false) { echo "name too long, skipped: $rel\n"; fclose($fh); continue; } $prefix = substr($name, 0, $cut); $name = substr($name, $cut + 1); }
        $h = str_pad($name, 100, "\0") . str_pad(sprintf('%07o', 0644), 8, "\0") . str_pad('0000000', 8, "\0") . str_pad('0000000', 8, "\0")
           . str_pad(sprintf('%011o', $size), 12, "\0") . str_pad(sprintf('%011o', (int) @filemtime($path)), 12, "\0") . '        ' . '0' . str_repeat("\0", 100)
           . "ustar\0" . '00' . str_repeat("\0", 32) . str_repeat("\0", 32) . str_repeat("\0", 8) . str_repeat("\0", 8) . str_pad($prefix, 155, "\0") . str_repeat("\0", 12);
        $sum = 0; for ($i = 0; $i < 512; $i++) $sum += ord($h[$i]);
        $h = substr_replace($h, str_pad(sprintf('%06o', $sum), 6, '0', STR_PAD_LEFT) . "\0 ", 148, 8);
        gzwrite($g, $h); while (!feof($fh)) { $buf = fread($fh, 1 << 20); if ($buf === '' || $buf === false) break; gzwrite($g, $buf); }
        fclose($fh); if ($size % 512) gzwrite($g, str_repeat("\0", 512 - $size % 512)); $n++; $bytes += $size;
    }
    gzwrite($g, str_repeat("\0", 1024)); gzclose($g);
    echo "files backup ok: .backups/", basename($tar), " ($n files, $bytes bytes, ", filesize($tar), " bytes packed)\n";
    return $n > 50;
};
if ($a === 'check') { $show(); exit; }
if ($a === 'files') {
    foreach ($walk(['.backups', 'uploads', '.logs', '.private', '.git']) as $rel) {
        if ($rel === 'config.php') continue; $c = (string) @file_get_contents("$root/$rel");
        echo sha1('blob ' . strlen($c) . "\0" . $c), ' ', $rel, "\n"; }
    exit; }
if ($a === 'backup') { $show(); $backup(); exit; }
if ($a === 'errors') { $f = $root . '/.logs/php-errors.log'; if (!is_file($f)) { echo "no error log\n"; exit; } $l = file($f); echo 'lines: ', count($l), "\n"; foreach (array_slice($l, -40) as $x) echo $x; exit; }
if ($a === 'restore') {
    $f = basename((string) ($_GET['f'] ?? '')); $p = $root . '/.backups/' . $f;
    if (!preg_match('/^db-[A-Za-z0-9_]+-\d{8}-\d{6}\.sql\.gz$/', $f) || !is_file($p)) { echo "no such backup\n"; exit; }
    $sql = (string) gzdecode((string) file_get_contents($p)); if (strlen($sql) < 500) { echo "backup unreadable\n"; exit; }
    $n = 0; $buf = ''; $q = false; $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if ($q) { $buf .= $c; if ($c === '\\') { $buf .= $sql[++$i] ?? ''; continue; } if ($c === "'") $q = false; continue; }
        if ($c === '-' && substr($sql, $i, 3) === '-- ' && ($i === 0 || $sql[$i - 1] === "\n")) { $e = strpos($sql, "\n", $i); $i = $e === false ? $len : $e; continue; }
        $buf .= $c;
        if ($c === "'") { $q = true; continue; }
        if ($c === ';') { $s = trim($buf); $buf = ''; if ($s !== ';' && $s !== '') { $db->exec($s); $n++; } }
    }
    echo "restored: $n statements from $f\n"; $show(); exit; }

$TESTNO = 'OW-2026-CDC9-6VCY';
$certRows = function () use ($db, $TESTNO): array { $s = $db->prepare('SELECT * FROM certificates WHERE cert_no = ?'); $s->execute([$TESTNO]); return $s->fetchAll(PDO::FETCH_ASSOC); };
$certLogs = function () use ($db, $TESTNO): array { $s = $db->prepare("SELECT id, action, target_type, target_id, created_at FROM activity_log WHERE action LIKE 'cert\_%' AND details LIKE ?"); $s->execute([$TESTNO . '%']); return $s->fetchAll(PDO::FETCH_ASSOC); };
if ($a === 'schema') {
    if (is_file($root . '/.logs/zz-golive-museum-schema-done')) { echo "already run\n"; exit; }
    if (!$backup()) { echo "STOPPED: no backup, nothing changed\n"; exit; }
    $sql = (string) @file_get_contents($root . '/museum_signup.sql'); if (strlen($sql) < 200) { echo "museum_signup.sql missing\n"; exit; }
    $sql = preg_replace('/--[^\n]*/', '', $sql); $n = 0;
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $st) { $db->exec($st); $n++; }
    echo "museum_signup.sql: $n statements run\n";
    echo 'museum_signups table: ', $db->query("SHOW TABLES LIKE 'museum_signups'")->fetchColumn() ? 'yes' : 'NO', "\n";
    foreach (['hours_en', 'hours_ar'] as $c) echo "art_places.$c: ", $db->query("SHOW COLUMNS FROM art_places LIKE '$c'")->fetchColumn() ? 'yes' : 'NO', "\n";
    owLog('golive', null, null, 'museum_signup.sql run', ['type' => 'admin', 'id' => null]);
    @file_put_contents($root . '/.logs/zz-golive-museum-schema-done', gmdate('c')); $show(); exit; }
if ($a === 'cert') {
    foreach ($certRows() as $r) { foreach (['id', 'cert_no', 'status', 'artwork_id', 'artist_id', 'title_en', 'artist_name', 'issued_at', 'cancelled_at', 'cancel_reason', 'owner_user_id'] as $k) if (array_key_exists($k, $r)) echo "$k: ", (string) $r[$k], "\n";
        $aw = $db->prepare('SELECT COUNT(*) FROM artworks WHERE id = ?'); $aw->execute([(int) $r['artwork_id']]); echo 'artwork still there: ', $aw->fetchColumn() ? 'YES' : 'no', "\n"; }
    echo 'certificate rows: ', count($certRows()), "\n", 'activity rows about it: ', count($certLogs()), "\n";
    foreach ($certLogs() as $l) echo '  #', $l['id'], ' ', $l['action'], ' ', $l['created_at'], "\n";
    exit; }
if ($a === 'certdel') {
    if (is_file($root . '/.logs/zz-golive-testcert-done')) { echo "already run\n"; exit; }
    $rows = $certRows();
    if (count($rows) !== 1) { echo 'STOPPED: expected exactly 1 certificate row, found ', count($rows), "\n"; exit; }
    $r = $rows[0];
    $aw = $db->prepare('SELECT COUNT(*) FROM artworks WHERE id = ?'); $aw->execute([(int) $r['artwork_id']]);
    if ((string) $r['status'] !== 'cancelled' || $aw->fetchColumn()) { echo "STOPPED: not the cancelled test certificate of a deleted artwork; nothing changed\n"; exit; }
    if (!$backup()) { echo "STOPPED: no backup, nothing changed\n"; exit; }
    $db->beginTransaction();
    $d1 = $db->prepare('DELETE FROM certificates WHERE id = ? AND cert_no = ?'); $d1->execute([(int) $r['id'], $TESTNO]);
    $ids = array_map(fn($l) => (int) $l['id'], $certLogs()); $d2 = 0;
    if ($ids) { $d2 = $db->exec('DELETE FROM activity_log WHERE id IN (' . implode(',', $ids) . ')'); }
    $db->commit();
    echo 'certificate rows deleted: ', $d1->rowCount(), "\nactivity rows about it deleted: ", (int) $d2, "\ncertificate rows left: ", count($certRows()), "\n";
    owLog('golive', null, null, 'TEST certificate deleted (owner, one-time exception)', ['type' => 'admin', 'id' => null]);
    @file_put_contents($root . '/.logs/zz-golive-testcert-done', gmdate('c')); exit; }
$http = function (string $url): string { $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'Mozilla/5.0 (site email check)']); $o = (string) curl_exec($c); curl_close($c); return $o; };
if ($a === 'mtpage') {
    $c = curl_init('https://www.mail-tester.com/'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'Mozilla/5.0 (site email check)']);
    $o = (string) curl_exec($c); echo 'http: ', curl_getinfo($c, CURLINFO_HTTP_CODE), ' bytes: ', strlen($o), ' err: ', curl_error($c), "\n"; curl_close($c);
    preg_match_all('/[a-z0-9._+-]+@[a-z0-9.-]*mail-tester\.com/i', $o, $m); echo 'addresses: ', implode(' ', array_unique($m[0])), "\n";
    preg_match_all('/(?:id|data-[a-z-]+|value)="[^"]{0,60}(?:test|mail)[^"]{0,60}"/i', $o, $m2); echo 'hints: ', implode(' | ', array_slice(array_unique($m2[0]), 0, 15)), "\n"; exit; }
if ($a === 'mailtest') {
    if (is_file($root . '/.logs/zz-golive-mailtest-done')) { echo "already run\n"; exit; }
    $page = $http('https://www.mail-tester.com/');
    if (!preg_match('/data-prefix="([a-z0-9-]+)"/i', $page, $pp) || !preg_match('/data-domain="([a-z0-9.-]+\.mail-tester\.com)"/i', $page, $dd)) { echo "could not read the mail-tester page\n"; exit; }
    $al = 'abcdefghijklmnopqrstuvwxyz0123456789'; $rid = ''; for ($i = 0; $i < 9; $i++) $rid .= $al[random_int(0, 35)];
    $m = [1 => strtolower($pp[1]) . '-' . $rid, 2 => strtolower($dd[1])];
    $to = $m[1] . '@' . $m[2];
    require_once $root . '/mail_lib.php'; $log = [];
    $body = "Hello,\n\nThank you for joining ERTSSAM, the home of real art. This is a short service email to check that our emails reach your inbox.\n\nYou can visit us any time at https://ertssam.com\n\nمرحبا،\n\nشكرا لانضمامك إلى ارتسام، بيت الفن الأصيل. هذه رسالة خدمة قصيرة للتأكد من أن رسائلنا تصل إلى بريدك.\n\nيمكنك زيارتنا في أي وقت على https://ertssam.com";
    $ok = owSendMail($to, 'Welcome to ERTSSAM', $body, false, $log);
    echo 'id: ', $m[1], "\nsent: ", $ok ? 'yes' : 'NO', "\n"; foreach ($log as $l) echo '  ', is_string($l) ? preg_replace('/(pass\w*\s*[:=]\s*)\S+/i', '$1***', $l) : json_encode($l), "\n";
    @file_put_contents($root . '/.logs/zz-golive-mailtest-done', gmdate('c') . ' ' . $m[1]); exit; }
if ($a === 'mailscore') {
    $id = (string) ($_GET['id'] ?? ''); if (!preg_match('/^test-[a-z0-9]+$/i', $id)) { echo "bad id\n"; exit; }
    $raw = $http('https://www.mail-tester.com/' . $id . '&format=json'); $j = json_decode($raw, true);
    if (!is_array($j)) { $html = $http('https://www.mail-tester.com/' . $id);
        echo "no result yet\njson answer: ", strlen($raw), ' bytes: ', substr(trim(preg_replace('/\s+/', ' ', strip_tags($raw))), 0, 200), "\n";
        if (preg_match('/<title>(.*?)<\/title>/is', $html, $t)) echo 'page title: ', trim($t[1]), "\n";
        if (preg_match('/(\d+(?:\.\d+)?)\s*\/\s*10/', strip_tags($html), $sc)) echo 'page score: ', $sc[0], "\n";
        $txt = preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', $html)));
        if (preg_match_all('/.{0,140}(?:-\d+(?:\.\d+)?)(?![\d.]).{0,120}/u', $txt, $mm)) foreach (array_slice($mm[0], 0, 25) as $x) echo 'part: ', trim($x), "\n";
        foreach (['You lost', 'Your message could be improved', 'Score', 'SpamAssassin', 'authenticated', 'Blacklist', 'broken links', 'Message'] as $w) { $i = stripos($txt, $w); if ($i !== false) echo 'near "', $w, '": ', mb_substr(substr($txt, $i), 0, 220), "\n"; }
        exit; }
    foreach (['displayedMark', 'mark', 'title', 'status'] as $k) if (isset($j[$k]) && !is_array($j[$k])) echo "$k: ", $j[$k], "\n";
    $walk2 = function ($n, $path) use (&$walk2) { if (!is_array($n)) return;
        if (isset($n['title']) && is_string($n['title']) && ((isset($n['status']) && ($n['status'] === false || $n['status'] === 'failure' || $n['status'] === 'warning')) || (isset($n['points']) && is_numeric($n['points']) && $n['points'] < 0))) echo 'note: ', $path, ' · ', $n['title'], isset($n['points']) ? ' (' . $n['points'] . ')' : '', "\n";
        foreach ($n as $k => $v) if (is_array($v)) $walk2($v, $path . '/' . $k); };
    $walk2($j, ''); exit; }
