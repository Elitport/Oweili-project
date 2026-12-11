<?php
/* TEMPORARY (owner, 11 Dec 2026): go-live helper for the ERTSSAM rename. Locked by a secret key; removed straight after.
   ?a=check · ?a=files · ?a=backup · ?a=errors · ?a=restore&f=db-...sql.gz
   ?a=articles (read only: where the articles name Oweili) · ?a=fixart (a fresh full backup, then Oweili -> ERTSSAM in the articles only, once)
   ?a=mail (one test email from the site to contact@ertssam.com) */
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

$TEXTCOLS = function () use ($db): array { $c = []; foreach ($db->query('SHOW COLUMNS FROM articles')->fetchAll(PDO::FETCH_ASSOC) as $r) if (preg_match('/char|text/i', $r['Type']) && !in_array($r['Field'], ['slug', 'cover_image_path', 'public_id', 'type', 'status'], true)) $c[] = $r['Field']; return $c; };
$RX = '/oweili|أويلي|اويلي|آويلي/iu';
$MAP = ['https://www.oweili.com' => 'https://ertssam.com', 'https://oweili.com' => 'https://ertssam.com', 'www.oweili.com' => 'ertssam.com', 'oweili.com' => 'ertssam.com', 'Oweili' => 'ERTSSAM', 'OWEILI' => 'ERTSSAM', 'أويلي' => 'ارتسام'];
$scan = function () use ($db, $TEXTCOLS, $RX): array { $cols = $TEXTCOLS(); $out = [];
    foreach ($db->query('SELECT id, slug, status, ' . implode(',', array_map(fn($c) => "`$c`", $cols)) . ' FROM articles ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $r)
        foreach ($cols as $c) { $v = (string) $r[$c]; if (preg_match_all($RX, $v, $m, PREG_OFFSET_CAPTURE)) foreach ($m[0] as $hit) $out[] = [$r['id'], $r['slug'], $r['status'], $c, $hit[0], mb_strcut($v, max(0, $hit[1] - 60), 140 + strlen($hit[0]))]; }
    return $out; };
if ($a === 'articles') { foreach ($scan() as $h) echo "#{$h[0]} {$h[1]} [{$h[2]}] {$h[3]}: «{$h[4]}» … ", str_replace("\n", ' ', $h[5]), "\n"; echo 'total mentions: ', count($scan()), "\n"; exit; }
if ($a === 'fixart') {
    if (is_file($root . '/.logs/zz-golive-ertssam-articles-done')) { echo "already run\n"; exit; }
    echo 'mentions before: ', count($scan()), "\n";
    if (!$backup()) { echo "STOPPED: no backup, nothing changed\n"; exit; }
    $cols = $TEXTCOLS(); $rows = 0;
    $db->beginTransaction();
    foreach ($db->query('SELECT id, ' . implode(',', array_map(fn($c) => "`$c`", $cols)) . ' FROM articles')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $set = []; $args = [];
        foreach ($cols as $c) { $v = (string) $r[$c]; if ($r[$c] === null || !preg_match($RX, $v)) continue; $n = strtr($v, $MAP); if ($n !== $v) { $set[] = "`$c` = ?"; $args[] = $n; } }
        if ($set) { $args[] = $r['id']; $db->prepare('UPDATE articles SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($args); $rows++; echo "article #{$r['id']}: ", count($set), " fields\n"; } }
    $db->commit();
    echo "articles changed: $rows\nmentions left: ", count($scan()), "\n";
    foreach ($scan() as $h) echo "left: #{$h[0]} {$h[3]}: «{$h[4]}» … ", str_replace("\n", ' ', $h[5]), "\n";
    owLog('golive', null, null, 'ERTSSAM rename: Oweili -> ERTSSAM in the articles', ['type' => 'admin', 'id' => null]);
    @file_put_contents($root . '/.logs/zz-golive-ertssam-articles-done', gmdate('c')); exit; }
if ($a === 'mail') {
    require_once $root . '/mail_lib.php'; $log = [];
    $ok = owSendMail('contact@ertssam.com', 'ERTSSAM test email · رسالة تجربة من ارتسام', "Hello,\n\nThis is a test email sent by the ERTSSAM website after the move to ertssam.com.\n\nمرحبا،\n\nهذه رسالة تجربة من موقع ارتسام بعد الانتقال إلى ertssam.com", false, $log);
    echo 'sent: ', $ok ? 'yes' : 'NO', "\n"; foreach ($log as $l) echo '  ', is_string($l) ? preg_replace('/(pass\w*\s*[:=]\s*)\S+/i', '$1***', $l) : json_encode($l), "\n"; exit; }
