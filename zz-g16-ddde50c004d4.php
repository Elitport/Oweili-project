<?php
/* TEMPORARY (owner, 15 Dec 2026): go-live of the security fixes, buying (off), tracking, Google and report fixes. Locked by a secret key; removed straight after.
   ?a=check · ?a=backup · ?a=errors · ?a=files · ?a=cfgnames · ?a=keycheck · ?a=mail · ?a=testcheck */
if (!hash_equals('939063dd89f674dd2ce324f97fb3a63a1c160a4811c8a4819d27c305f69c7b41', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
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
    echo 'brand: ', defined('ER_BRAND_EN') ? ER_BRAND_EN : '(old code)', ' · host: ', defined('ER_SITE_HOST') ? ER_SITE_HOST : '(old code)', ' · smtp user: ', defined('SMTP_USER') ? SMTP_USER : '-', "\n";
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
    foreach ($walk(['.backups', '.git']) as $rel) {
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


if (realpath($root) !== '/home/u405344949/domains/ertssam.com/public_html') { echo "STOPPED: this page must run on the ertssam.com website\n"; exit; }
$up = dirname($root);
if ($a === 'sql') {   /* shipping_update.sql: two new columns, nothing else */
    $want = ['ship_company' => "ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `ship_company` VARCHAR(20) NOT NULL DEFAULT '' AFTER `shipped_at`",
             'ship_tracking' => "ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `ship_tracking` VARCHAR(40) NOT NULL DEFAULT '' AFTER `ship_company`"];
    $before = $db->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    foreach ($want as $c => $q) { $db->exec($q); }
    $cols = $db->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN);
    echo 'orders rows before ', $before, ' after ', $db->query('SELECT COUNT(*) FROM orders')->fetchColumn(), "\n";
    foreach (array_keys($want) as $c) echo $c, ': ', in_array($c, $cols, true) ? 'present' : 'MISSING', "\n";
    @unlink($root . '/.logs/schema_cache.json'); exit; }
if ($a === 'keycheck') {
    require_once __DIR__ . '/identity_lib.php';
    $p = erIdKeyProblem(); echo 'key problem: ', $p ?: 'none', "\n";
    try { $c = erIdEncrypt('g16-check-' . gmdate('His')); echo 'encrypt + decrypt: ', (strpos((string) erIdDecrypt($c), 'g16-check-') === 0 ? 'works' : 'FAILED'), "\n"; } catch (Throwable $e) { echo "encrypt + decrypt: FAILED\n"; }
    $k1 = "$up/ertssam-private/id-docs/id.key"; $k2 = null;
    if (is_dir("$up/ertssam-key-backup")) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$up/ertssam-key-backup", FilesystemIterator::SKIP_DOTS)); foreach ($it as $f) if ($f->isFile() && $f->getFilename() === 'id.key') $k2 = $f->getPathname(); }
    echo 'key file present: ', is_file($k1) ? 'yes' : 'NO', ' · same as the second copy: ', ($k2 && is_file($k1) && hash_file('sha256', $k1) === hash_file('sha256', $k2)) ? 'yes' : 'NO', "\n";
    echo 'payment key file present: ', is_file("$up/ertssam-private/pay-keys.php") ? 'yes' : 'no', "\n"; exit; }
if ($a === 'mail') {
    require_once $root . '/mail_lib.php'; $log = [];
    $ok = erSendMail('contact@ertssam.com', 'ERTSSAM test email · رسالة تجربة من ارتسام', "Hello,\n\nThis is a test email sent by the ERTSSAM website after the update of 15 Dec 2026.\n\nمرحبا،\n\nهذه رسالة تجربة من موقع ارتسام بعد تحديث 15 ديسمبر 2026", false, $log);
    echo 'sent: ', $ok ? 'yes' : 'NO', "\n"; foreach ($log as $l) echo '  ', is_string($l) ? preg_replace('/(pass\w*\s*[:=]\s*)\S+/i', '$1***', $l) : json_encode($l), "\n"; exit; }
if ($a === 'state') { require_once $root . '/order_lib.php'; require_once $root . '/vat_lib.php'; require_once $root . '/booking_lib.php';
    echo 'payments on: ', erPaymentsOn() ? 'YES' : 'no', ' · buying on: ', erArtworkBuyOn() ? 'YES' : 'no', ' · VAT active: ', erVatActive() ? 'YES' : 'no', ' · museum tickets: ', erBookingsOn() ? 'YES' : 'no', ' · workshops: ', erSetting('artist_workshops_on', '0') === '1' ? 'YES' : 'no', "\n"; exit; }
echo "unknown action\n";
