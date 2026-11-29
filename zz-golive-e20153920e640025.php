<?php
/* TEMPORARY (owner, 29 Nov 2026): go-live helper for the delivery address and the bank details for payouts.
   Locked by a secret key; removed straight after.
   ?a=check (read only) · ?a=files (read only: live files with git fingerprints) · ?a=backup (full database + files backup into .backups)
   ?a=run (a fresh full backup, then only the add-only database files address_update.sql and bank_update.sql, once)
   ?a=idkey (makes the identity key file if missing; shows only where it is, never the key) · ?a=errors (the newest error log lines)
   ?a=restore&f=db-...sql.gz (puts the database back from that backup) */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/platform_lib.php';
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(900); @ini_set('memory_limit', '768M');
$db = getDB();
$a = (string) ($_GET['a'] ?? 'check');
$root = __DIR__;
$SQL = ['address_update.sql' => 'LS0gPT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09Ci0tICBhZGRyZXNzX3VwZGF0ZS5zcWwg4oCUIHRoZSBjb2xsZWN0b3IncyBkZWxpdmVyeSBhZGRyZXNzIChvd25lciwgMjkgTm92IDIwMjYpCi0tICBPbmx5IGFkZHMuIFNhZmUgdG8gcnVuIG1vcmUgdGhhbiBvbmNlLgotLSAgc2hpcHBpbmdfYWRkcmVzc2VzIGFscmVhZHkgZXhpc3RzIChkYXNoYm9hcmRzX3VwZGF0ZS5zcWwsIGVtcHR5IHVudGlsIG5vdyk7Ci0tICB0aGlzIGFkZHMgdGhlIFNhdWRpIE5hdGlvbmFsIEFkZHJlc3MgcGFydHMsIHRoZSBub3RlcywgYW5kIHRoZSBsaW5rIHRvIGFuCi0tICBvcmRlciAoYW4gb3JkZXIga2VlcHMgaXRzIG93biBmcm96ZW4gY29weSBvZiB0aGUgYWRkcmVzcykuCi0tID09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PQpDUkVBVEUgVEFCTEUgSUYgTk9UIEVYSVNUUyBgc2hpcHBpbmdfYWRkcmVzc2VzYCAoCiAgYGlkYCAgICAgICAgICBCSUdJTlQgVU5TSUdORUQgTk9UIE5VTEwgQVVUT19JTkNSRU1FTlQgUFJJTUFSWSBLRVksCiAgYHB1YmxpY19pZGAgICBDSEFSKDM2KSAgICAgICAgTk9UIE5VTEwgREVGQVVMVCAoVVVJRCgpKSwKICBgdXNlcl9pZGAgICAgIEJJR0lOVCBVTlNJR05FRCBOT1QgTlVMTCwKICBgZnVsbF9uYW1lYCAgIFZBUkNIQVIoMTUwKSAgICBOT1QgTlVMTCwKICBgcGhvbmVgICAgICAgIFZBUkNIQVIoNDApICAgICBOT1QgTlVMTCwKICBgY291bnRyeWAgICAgIFZBUkNIQVIoODApICAgICBOT1QgTlVMTCwKICBgY2l0eWAgICAgICAgIFZBUkNIQVIoMTAwKSAgICBOT1QgTlVMTCwKICBgZGlzdHJpY3RgICAgIFZBUkNIQVIoMTAwKSAgICBOVUxMIERFRkFVTFQgTlVMTCwKICBgc3RyZWV0YCAgICAgIFZBUkNIQVIoMjU1KSAgICBOT1QgTlVMTCwKICBgcG9zdGFsX2NvZGVgIFZBUkNIQVIoMjApICAgICBOVUxMIERFRkFVTFQgTlVMTCwKICBgaXNfZGVmYXVsdGAgIFRJTllJTlQoMSkgICAgICBOT1QgTlVMTCBERUZBVUxUIDAsCiAgYHN0YXR1c2AgICAgICBFTlVNKCdhY3RpdmUnLCdhcmNoaXZlZCcpIE5PVCBOVUxMIERFRkFVTFQgJ2FjdGl2ZScsCiAgYGNyZWF0ZWRfYXRgICBUSU1FU1RBTVAgICAgICAgTk9UIE5VTEwgREVGQVVMVCBDVVJSRU5UX1RJTUVTVEFNUCwKICBgdXBkYXRlZF9hdGAgIFRJTUVTVEFNUCAgICAgICBOT1QgTlVMTCBERUZBVUxUIENVUlJFTlRfVElNRVNUQU1QIE9OIFVQREFURSBDVVJSRU5UX1RJTUVTVEFNUCwKICBVTklRVUUgS0VZIGB1cV9zaGlwX3B1YmxpY19pZGAgKGBwdWJsaWNfaWRgKSwKICBLRVkgYGlkeF9zaGlwX3VzZXJgIChgdXNlcl9pZGApCikgRU5HSU5FPUlubm9EQiBERUZBVUxUIENIQVJTRVQ9dXRmOG1iNCBDT0xMQVRFPXV0ZjhtYjRfdW5pY29kZV9jaTsKCkFMVEVSIFRBQkxFIGBzaGlwcGluZ19hZGRyZXNzZXNgIEFERCBDT0xVTU4gSUYgTk9UIEVYSVNUUyBgYnVpbGRpbmdfbm9gICAgVkFSQ0hBUigxMCkgIE5PVCBOVUxMIERFRkFVTFQgJycgQUZURVIgYHN0cmVldGA7CkFMVEVSIFRBQkxFIGBzaGlwcGluZ19hZGRyZXNzZXNgIEFERCBDT0xVTU4gSUYgTk9UIEVYSVNUUyBgYWRkaXRpb25hbF9ub2AgVkFSQ0hBUigxMCkgIE5PVCBOVUxMIERFRkFVTFQgJycgQUZURVIgYGJ1aWxkaW5nX25vYDsKQUxURVIgVEFCTEUgYHNoaXBwaW5nX2FkZHJlc3Nlc2AgQUREIENPTFVNTiBJRiBOT1QgRVhJU1RTIGBzaG9ydF9jb2RlYCAgICBWQVJDSEFSKDEwKSAgTk9UIE5VTEwgREVGQVVMVCAnJyBBRlRFUiBgcG9zdGFsX2NvZGVgOwpBTFRFUiBUQUJMRSBgc2hpcHBpbmdfYWRkcmVzc2VzYCBBREQgQ09MVU1OIElGIE5PVCBFWElTVFMgYG5vdGVzYCAgICAgICAgIFZBUkNIQVIoMzAwKSBOT1QgTlVMTCBERUZBVUxUICcnIEFGVEVSIGBzaG9ydF9jb2RlYDsKLS0gTlVMTCA9IHRoZSBjb2xsZWN0b3IncyBzYXZlZCBhZGRyZXNzIChQcm9maWxlKTsgYSBudW1iZXIgPSB0aGUgZnJvemVuIGNvcHkga2VwdCB3aXRoIHRoYXQgb3JkZXIKQUxURVIgVEFCTEUgYHNoaXBwaW5nX2FkZHJlc3Nlc2AgQUREIENPTFVNTiBJRiBOT1QgRVhJU1RTIGBvcmRlcl9pZGAgICAgICBCSUdJTlQgVU5TSUdORUQgTlVMTCBERUZBVUxUIE5VTEwgQUZURVIgYHVzZXJfaWRgOwpBTFRFUiBUQUJMRSBgc2hpcHBpbmdfYWRkcmVzc2VzYCBBREQgSU5ERVggSUYgTk9UIEVYSVNUUyBgaWR4X3NoaXBfb3JkZXJgIChgb3JkZXJfaWRgKTsKLS0gdGhlIHdob2xlIGFkZHJlc3MsIEVOQ1JZUFRFRCB3aXRoIHRoZSBpZGVudGl0eSBkb2N1bWVudHMnIGtleSAob3duZXIsIDI5IE5vdiAyMDI2KTsgdGhlIG90aGVyIGFkZHJlc3MgY29sdW1ucyBzdGF5IGVtcHR5CkFMVEVSIFRBQkxFIGBzaGlwcGluZ19hZGRyZXNzZXNgIEFERCBDT0xVTU4gSUYgTk9UIEVYSVNUUyBgYWRkcl9lbmNgICAgICAgVEVYVCAgICAgICAgIE5VTEwgQUZURVIgYG5vdGVzYDsKCkFMVEVSIFRBQkxFIGBvcmRlcnNgIEFERCBDT0xVTU4gSUYgTk9UIEVYSVNUUyBgYWRkcmVzc19pZGAgQklHSU5UIFVOU0lHTkVEIE5VTEwgREVGQVVMVCBOVUxMIEFGVEVSIGBidXllcl9waG9uZWA7Cg==', 'bank_update.sql' => 'LS0gPT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09Ci0tICBiYW5rX3VwZGF0ZS5zcWwg4oCUIGJhbmsgZGV0YWlscyBmb3IgcGF5b3V0cyAob3duZXIsIDI5IE5vdiAyMDI2KQotLSAgQXJ0aXN0cyAoTXkgU3R1ZGlvIOKGkiBTYWxlcyBhbmQgcGF5b3V0cykgYW5kIGFydCBpbnN0aXR1dGVzICh0aGVpcgotLSAgZGFzaGJvYXJkIOKGkiBFYXJuaW5ncyBhbmQgcGF5b3V0cykuIFRoZSBJQkFOIGlzIGVuY3J5cHRlZCAodGhlIHNhbWUga2V5IGFzCi0tICB0aGUgaWRlbnRpdHkgZG9jdW1lbnRzKTsgb25seSBpdHMgbGFzdCA0IGRpZ2l0cyBhcmUga2VwdCBpbiBjbGVhci4KLS0gIEV2ZXJ5IG5ldyBvciBjaGFuZ2VkIHNldCB3YWl0cyBmb3IgdGhlIG93bmVyJ3MgYXBwcm92YWwuCi0tICBPbmx5IGFkZHMuIFNhZmUgdG8gcnVuIG1vcmUgdGhhbiBvbmNlLgotLSA9PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0KQ1JFQVRFIFRBQkxFIElGIE5PVCBFWElTVFMgYGJhbmtfZGV0YWlsc2AgKAogIGBpZGAgICAgICAgICAgIEJJR0lOVCBVTlNJR05FRCBOT1QgTlVMTCBBVVRPX0lOQ1JFTUVOVCwKICBgdXNlcl9pZGAgICAgICBCSUdJTlQgVU5TSUdORUQgTk9UIE5VTEwsICAgICAgICAgICAgICAgICAgICAgLS0gdGhlIGFydGlzdCdzIG9yIHRoZSBpbnN0aXR1dGUncyBhY2NvdW50CiAgYHJvbGVgICAgICAgICAgVkFSQ0hBUigxMikgICAgIE5PVCBOVUxMIERFRkFVTFQgJ2FydGlzdCcsICAgIC0tIGFydGlzdCAvIGluc3RpdHV0ZQogIGBob2xkZXJfbmFtZWAgIFZBUkNIQVIoMTUwKSAgICBOT1QgTlVMTCBERUZBVUxUICcnLAogIGBiYW5rX25hbWVgICAgIFZBUkNIQVIoMTAwKSAgICBOT1QgTlVMTCBERUZBVUxUICcnLAogIGBpYmFuX2VuY2AgICAgIFRFWFQgICAgICAgICAgICBOVUxMLCAgICAgICAgICAgICAgICAgICAgICAgICAgLS0gZW5jcnlwdGVkOyBlbXB0aWVkIG9uY2UgcmVwbGFjZWQgb3IgcmVmdXNlZAogIGBpYmFuX2xhc3Q0YCAgIFZBUkNIQVIoNCkgICAgICBOT1QgTlVMTCBERUZBVUxUICcnLAogIGBzdGF0dXNgICAgICAgIFZBUkNIQVIoMTApICAgICBOT1QgTlVMTCBERUZBVUxUICdwZW5kaW5nJywgICAgLS0gcGVuZGluZyAvIGFwcHJvdmVkIC8gcmVmdXNlZCAvIHJlcGxhY2VkIC8gd2l0aGRyYXduCiAgYHJlYXNvbmAgICAgICAgVkFSQ0hBUig1MDApICAgIE5PVCBOVUxMIERFRkFVTFQgJycsCiAgYGNyZWF0ZWRfYXRgICAgVElNRVNUQU1QICAgICAgIE5PVCBOVUxMIERFRkFVTFQgQ1VSUkVOVF9USU1FU1RBTVAsCiAgYGRlY2lkZWRfYXRgICAgREFURVRJTUUgICAgICAgIE5VTEwgREVGQVVMVCBOVUxMLAogIFBSSU1BUlkgS0VZIChgaWRgKSwKICBLRVkgYGlkeF9iYW5rX3VzZXJgIChgdXNlcl9pZGAsIGBzdGF0dXNgKSwKICBLRVkgYGlkeF9iYW5rX3N0YXR1c2AgKGBzdGF0dXNgKQopIEVOR0lORT1Jbm5vREIgREVGQVVMVCBDSEFSU0VUPXV0ZjhtYjQgQ09MTEFURT11dGY4bWI0X3VuaWNvZGVfY2k7Cg=='];
$walk = function (array $skipTop) use ($root): array {
    $out = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if (!$f->isFile()) continue; $rel = substr($f->getPathname(), strlen($root) + 1);
        $top = explode('/', $rel)[0]; if (in_array($top, $skipTop, true)) continue; $out[] = $rel; }
    sort($out); return $out; };
$setting = function (string $k) use ($db) { $s = $db->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ?'); $s->execute([$k]); $v = $s->fetchColumn(); return $v === false ? '(not set)' : (string) $v; };
$show = function () use ($db, $setting) {
    foreach (['users', 'artworks', 'activity_log', 'institutes', 'courses', 'course_registrations', 'orders', 'certificates', 'art_places', 'articles', 'workshop_bookings', 'museum_tickets'] as $t) {
        try { echo $t, ': ', $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), "\n"; } catch (Throwable $e) { echo $t, ': missing', "\n"; } }
    foreach (['invoices', 'identity_checks', 'shipping_addresses', 'bank_details'] as $t) echo 'table ', $t, ': ', $db->query("SHOW TABLES LIKE " . $db->quote($t))->fetchColumn() ? 'yes' : 'no', "\n";
    foreach (['shipping_addresses' => ['addr_enc', 'building_no', 'order_id'], 'orders' => ['address_id']] as $t => $cols) foreach ($cols as $c) { try { echo $t, '.', $c, ': ', $db->query("SHOW COLUMNS FROM `$t` LIKE " . $db->quote($c))->fetchColumn() ? 'yes' : 'no', "\n"; } catch (Throwable $e) { echo $t, '.', $c, ": table missing\n"; } }
    try { echo 'shipping_addresses rows: ', $db->query('SELECT COUNT(*) FROM shipping_addresses')->fetchColumn(), "\n"; } catch (Throwable $e) {}
    foreach (['vat', 'commission_rate', 'course_commission', 'courses_on', 'payments_enabled', 'artist_workshops_on', 'bookings_on', 'demo_content', 'addr_keep_years'] as $k) echo 'setting ', $k, ': ', $setting($k), "\n";
    try { $db->exec('CREATE TEMPORARY TABLE zz_tmp_check (id INT)'); $db->exec('DROP TEMPORARY TABLE zz_tmp_check'); echo "temporary tables (Preview pages): allowed\n"; } catch (Throwable $e) { echo "temporary tables (Preview pages): NOT allowed: ", $e->getMessage(), "\n"; }
    $above = dirname(__DIR__) . '/oweili-private/'; echo 'folder above public_html for private files: ', is_dir($above) ? 'exists' : (is_writable(dirname(__DIR__)) ? 'can be made' : 'cannot be made (the blocked .private folder will be used)'), "\n";
};
$backup = function () use ($db, $root, $walk): bool {
    $dir = $root . '/.backups'; if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    $stamp = gmdate('Ymd-His'); $dbName = preg_replace('/[^a-z0-9_]/i', '', (string) $db->query('SELECT DATABASE()')->fetchColumn());
    $file = "$dir/db-$dbName-$stamp.sql.gz"; $gz = gzopen($file, 'wb6'); if (!$gz) { echo "database backup FAILED\n"; return false; }
    gzwrite($gz, "-- Oweili full backup " . gmdate('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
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
if ($a === 'idkey') {
    if (!is_file($root . '/identity_lib.php')) { echo "identity_lib.php not published yet\n"; exit; }
    require_once $root . '/identity_lib.php';
    if (defined('OWEILI_ID_KEY') && preg_match('/^[a-f0-9]{64}$/i', (string) OWEILI_ID_KEY)) { echo "the key is in config.php (OWEILI_ID_KEY); no file is used\n"; exit; }
    try { owIdKey(); } catch (Throwable $e) { echo "FAILED: ", $e->getMessage(), "\n"; exit; }
    $f = owIdDir() . 'id.key'; $rel = strpos($f, dirname(__DIR__)) === 0 ? substr($f, strlen(dirname(__DIR__)) + 1) : $f;
    echo 'key file: ', $rel, "\n", 'outside public_html: ', strpos($f, $root . '/') === 0 ? 'no' : 'yes', "\n", 'size: ', filesize($f), " bytes\n", 'permissions: ', substr(sprintf('%o', fileperms($f)), -4), "\n";
    exit; }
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
if ($a !== 'run') exit;
if (is_file($root . '/.logs/zz-golive-addr-bank-done')) { echo "already run\n"; $show(); exit; }
$show();
if (!$backup()) { echo "STOPPED: no backup, nothing changed\n"; exit; }
$n = 0;
foreach ($SQL as $name => $b64) {
    $text = base64_decode($b64); $text = preg_replace('/^\s*--.*$/m', '', $text); $text = preg_replace('/\s--\s.*$/m', '', $text);
    foreach (array_filter(array_map('trim', explode(';', $text))) as $st) {
        if (!preg_match('/^(CREATE TABLE IF NOT EXISTS|ALTER TABLE `(shipping_addresses|orders)` ADD (COLUMN|INDEX) IF NOT EXISTS)/i', $st)) { echo "STOPPED: unexpected line in $name: ", substr($st, 0, 80), "\n"; exit; }
        $db->exec($st); $n++; } }
echo "database lines run: $n\n";
owLog('golive', null, null, 'delivery address and bank details tables (add-only)', ['type' => 'admin', 'id' => null]);
@file_put_contents($root . '/.logs/zz-golive-addr-bank-done', gmdate('c'));
echo "after:\n"; $show();
