<?php
/* TEMPORARY (owner, 11 Dec 2026): read-only check before freeing oweili.com, and a full backup. Locked by a secret key; removed straight after.
   ?a=scan (names and counts only, never values) · ?a=backup (database + files + the private folder outside public_html) */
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

$tarDir = function (string $src, string $tarFile, string $prefixName) {
    $g = gzopen($tarFile, 'wb6'); if (!$g) return [0, 0];
    $n = 0; $bytes = 0; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if (!$f->isFile()) continue; $rel = $prefixName . '/' . substr($f->getPathname(), strlen($src) + 1);
        $path = $f->getPathname(); $size = (int) @filesize($path); $fh = @fopen($path, 'rb'); if (!$fh) continue;
        $name = $rel; $prefix = '';
        if (strlen($name) > 100) { $cut = strrpos(substr($name, 0, 155), '/'); if ($cut === false) { fclose($fh); continue; } $prefix = substr($name, 0, $cut); $name = substr($name, $cut + 1); }
        $h = str_pad($name, 100, "\0") . str_pad(sprintf('%07o', 0600), 8, "\0") . str_pad('0000000', 8, "\0") . str_pad('0000000', 8, "\0")
           . str_pad(sprintf('%011o', $size), 12, "\0") . str_pad(sprintf('%011o', (int) @filemtime($path)), 12, "\0") . '        ' . '0' . str_repeat("\0", 100)
           . "ustar\0" . '00' . str_repeat("\0", 32) . str_repeat("\0", 32) . str_repeat("\0", 8) . str_repeat("\0", 8) . str_pad($prefix, 155, "\0") . str_repeat("\0", 12);
        $sum = 0; for ($i = 0; $i < 512; $i++) $sum += ord($h[$i]);
        $h = substr_replace($h, str_pad(sprintf('%06o', $sum), 6, '0', STR_PAD_LEFT) . "\0 ", 148, 8);
        gzwrite($g, $h); while (!feof($fh)) { $buf = fread($fh, 1 << 20); if ($buf === '' || $buf === false) break; gzwrite($g, $buf); }
        fclose($fh); if ($size % 512) gzwrite($g, str_repeat("\0", 512 - $size % 512)); $n++; $bytes += $size; }
    gzwrite($g, str_repeat("\0", 1024)); gzclose($g); @chmod($tarFile, 0600); return [$n, $bytes]; };
$up = dirname($root);
if ($a === 'cfg') {
    foreach (preg_split('/\R/', (string) @file_get_contents($root . '/config.php')) as $i => $line) { if (stripos($line, 'oweili') === false) continue;
        $safe = preg_replace_callback('/(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/', fn($q) => (stripos($q[1], 'oweili') !== false && !preg_match('/\s/', $q[1]) && strlen($q[1]) < 60) ? $q[1] : "'***'", $line);
        echo 'line ', $i + 1, ': ', substr(trim($safe), 0, 200), "\n"; }
    exit; }
if ($a === 'scan') {
    echo "== folders\n";
    echo 'website folder: ', $root, "\n", 'folder above it: ', $up, "\n";
    echo 'items in the folder above (names only): ', implode(', ', array_map('basename', glob($up . '/{,.}[!.]*', GLOB_BRACE) ?: [])), "\n";
    foreach (['oweili-private', 'oweili-private/id-docs', 'oweili-key-backup'] as $d) { $p = "$up/$d"; echo "$d: ", is_dir($p) ? 'yes (' . count(glob("$p/*") ?: []) . ' items)' : 'no', "\n"; }
    $home = dirname($up, 2); echo 'home folder (two levels up): ', $home, "\n";
    foreach ([$up . '/oweili-private/id-docs/id.key', $up . '/oweili-key-backup/id.key', $home . '/oweili-key-backup/id.key', $root . '/.private/id-docs/id.key'] as $k) echo 'key file ', str_replace($home, '~', $k), ': ', is_file($k) ? 'present, ' . filesize($k) . ' bytes' : 'not here', "\n";
    echo 'OWEILI_ID_KEY set in config.php: ', defined('OWEILI_ID_KEY') ? 'yes' : 'no', "\n";
    echo "== config.php settings whose value mentions oweili (names only)\n";
    $cfg = (string) @file_get_contents($root . '/config.php');
    preg_match_all('/define\(\s*[\'"]([A-Z0-9_]+)[\'"]\s*,\s*((?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|[^)]*))\s*\)/', $cfg, $m, PREG_SET_ORDER);
    $hit = []; foreach ($m as $d) if (stripos($d[2], 'oweili') !== false) $hit[] = $d[1];
    echo $hit ? implode(', ', $hit) : '(none)', "\n";
    echo 'other places in config.php that mention oweili (outside define lines): ', max(0, substr_count(strtolower($cfg), 'oweili') - count($hit)), "\n";
    echo 'all setting names in config.php: ', implode(', ', array_map(fn($d) => $d[1], $m)), "\n";
    echo "== encrypted and private records (counts)\n";
    foreach (['identity_checks', 'identity_photos', 'bank_details', 'museum_signups', 'institutes'] as $t) { try { echo "$t: ", $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), "\n"; } catch (Throwable $e) { echo "$t: missing\n"; } }
    try { echo 'shipping_addresses with an encrypted address: ', $db->query("SELECT COUNT(*) FROM shipping_addresses WHERE addr_enc IS NOT NULL AND addr_enc <> ''")->fetchColumn(), "\n"; } catch (Throwable $e) { echo "shipping_addresses: missing\n"; }
    echo "== database text that mentions oweili (table.column: rows)\n";
    $tot = 0;
    foreach ($db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN) as $t) { $t = str_replace('`', '', (string) $t);
        foreach ($db->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_ASSOC) as $c) { if (!preg_match('/char|text|json/i', $c['Type'])) continue;
            $n = (int) $db->query("SELECT COUNT(*) FROM `$t` WHERE `{$c['Field']}` LIKE '%oweili%'")->fetchColumn(); if ($n) { echo "$t.{$c['Field']}: $n\n"; $tot += $n; } } }
    echo "total rows: $tot\n";
    echo "== site settings whose value mentions oweili (names only)\n";
    echo implode(', ', $db->query("SELECT setting_key FROM site_settings WHERE setting_value LIKE '%oweili%'")->fetchAll(PDO::FETCH_COLUMN)) ?: '(none)', "\n";
    echo "== counts\n"; $show(); exit; }
if ($a === 'backup') {
    if (is_file($root . '/.logs/zz-freeow-backup-done')) { echo "already run\n"; exit; }
    $show(); if (!$backup()) { echo "STOPPED: backup failed\n"; exit; }
    $pd = $up . '/oweili-private';
    if (is_dir($pd)) { $dest = $up . '/oweili-private-backups'; if (!is_dir($dest)) @mkdir($dest, 0700, true);
        $f = $dest . '/private-' . gmdate('Ymd-His') . '.tar.gz'; [$n, $b] = $tarDir($pd, $f, 'oweili-private');
        echo 'private folder backup ok: (folder above the website)/oweili-private-backups/', basename($f), " ($n files, $b bytes, ", @filesize($f), " bytes packed)\n"; }
    else echo "private folder not found above the website (nothing to copy)\n";
    owLog('backup', null, null, 'full backup before freeing oweili.com', ['type' => 'admin', 'id' => null]);
    @file_put_contents($root . '/.logs/zz-freeow-backup-done', gmdate('c')); exit; }
