<?php
/* TEMPORARY (owner, 12 Dec 2026): freeing oweili.com. Locked by a secret key; removed straight after.
   ?a=check · ?a=backup · ?a=errors · ?a=files · ?a=cfgshow · ?a=cfgfix · ?a=oldlist · ?a=compare · ?a=empty&go=yes · ?a=keycheck */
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
if ($a === 'mail') {
    require_once $root . '/mail_lib.php'; $log = [];
    $ok = owSendMail('contact@ertssam.com', 'ERTSSAM test email · رسالة تجربة من ارتسام', "Hello,\n\nThis is a test email sent by the ERTSSAM website after oweili.com was freed (12 Dec 2026).\n\nمرحبا،\n\nهذه رسالة تجربة من موقع ارتسام بعد تحرير oweili.com", false, $log);
    echo 'sent: ', $ok ? 'yes' : 'NO', "\n"; foreach ($log as $l) echo '  ', is_string($l) ? preg_replace('/(pass\w*\s*[:=]\s*)\S+/i', '$1***', $l) : json_encode($l), "\n"; exit; }
if ($a === 'ping') { echo "deploy-test 2\n"; exit; }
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

/* ---------- freeing oweili.com ---------- */
$OLD = '/home/u405344949/domains/oweili.com';
$NEW = '/home/u405344949/domains/ertssam.com';
if (realpath($root) !== $NEW . '/public_html') { echo "STOPPED: this page must run on the ertssam.com website\n"; exit; }
$cfg = $root . '/config.php';
$lineSafe = fn(string $l) => preg_match('/pass|key|secret|hash|token/i', $l) ? '(line hidden: it names a secret)' : rtrim($l);
if ($a === 'cfgshow') {
    $L = file($cfg); echo 'config.php lines: ', count($L), "\n";
    foreach ($L as $i => $l) if (stripos($l, 'oweili.com') !== false) echo 'line ', $i + 1, ': ', $lineSafe($l), "\n";
    exit; }
if ($a === 'cfgfix') {
    $L = file($cfg); $i = 67;
    if (!isset($L[$i]) || substr_count($L[$i], "'oweili.com'") !== 1) { echo "STOPPED: line 68 is not the expected line, nothing changed\n"; exit; }
    $other = 0; foreach ($L as $j => $l) if ($j !== $i && stripos($l, 'oweili.com') !== false && !preg_match('#^\s*(//|\*|/\*|\#)#', $l)) $other++;
    $bak = $root . '/.backups/config-before-free-oweili-' . gmdate('Ymd-His') . '.php.bak';
    if (!copy($cfg, $bak)) { echo "STOPPED: could not back up config.php, nothing changed\n"; exit; } @chmod($bak, 0600);
    $L[$i] = str_replace("'oweili.com'", "'ertssam.com'", $L[$i]); $src = implode('', $L);
    try { token_get_all($src, TOKEN_PARSE); } catch (Throwable $e) { echo "STOPPED: the new file would not run, nothing changed\n"; exit; }
    $tmp = $cfg . '.new'; if (file_put_contents($tmp, $src) !== strlen($src)) { @unlink($tmp); echo "STOPPED: could not write, nothing changed\n"; exit; }
    @chmod($tmp, fileperms($cfg) & 0777); if (!rename($tmp, $cfg)) { @unlink($tmp); echo "STOPPED: could not replace, nothing changed\n"; exit; }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($cfg, true);
    echo "backup: .backups/", basename($bak), "\nline 68 now: ", $lineSafe(file($cfg)[67]), "\nother non-comment lines naming oweili.com: $other\n"; exit; }
$tree = function (string $base): array { $out = []; if (!is_dir($base)) return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) { if ($f->isLink()) { $out[substr($f->getPathname(), strlen($base) + 1)] = 'link'; continue; } if ($f->isFile()) $out[substr($f->getPathname(), strlen($base) + 1)] = $f->getSize(); }
    ksort($out); return $out; };
if ($a === 'oldlist') {
    if (realpath($OLD) !== $OLD) { echo "old folder not found\n"; exit; }
    foreach (scandir($OLD) as $e) { if ($e === '.' || $e === '..') continue; $p = "$OLD/$e"; $t = is_dir($p) ? $tree($p) : null;
        echo $e, is_dir($p) ? '/  files: ' . count($t) . ', bytes: ' . array_sum(array_filter($t, 'is_int')) : '  (file, ' . filesize($p) . ' bytes)', "\n"; }
    echo "--- new folder ---\n"; foreach (scandir($NEW) as $e) { if ($e === '.' || $e === '..') continue; echo $e, is_dir("$NEW/$e") ? '/' : '', "\n"; }
    exit; }
/* the folders to compare: old → new */
$pairs = ['oweili-private' => 'oweili-private', 'oweili-key-backup' => 'oweili-key-backup', 'oweili-private-backups' => 'oweili-private-backups',
          'public_html/.backups' => 'public_html/.backups', 'public_html/uploads' => 'public_html/uploads', 'public_html/.private' => 'public_html/.private', 'public_html/.logs' => 'public_html/.logs'];
if ($a === 'compare' || $a === 'empty') {
    $miss = 0; $diff = 0; $same = 0; $rep = [];
    foreach ($pairs as $o => $n) { $ot = $tree("$OLD/$o"); $nt = $tree("$NEW/$n"); $m = 0; $d = 0;
        foreach ($ot as $rel => $sz) {
            if (!array_key_exists($rel, $nt)) { if ($o === 'public_html/.logs') continue; $m++; if ($m <= 5) $rep[] = "  missing in new: $o/$rel"; continue; }
            if ($o === 'public_html/.logs') { $same++; continue; }   /* logs keep growing on the new site: present is enough */
            if ($sz === 'link' || $nt[$rel] === 'link') { $same++; continue; }
            if ($sz !== $nt[$rel] || ($sz <= 60000000 && sha1_file("$OLD/$o/$rel") !== sha1_file("$NEW/$n/$rel"))) {   /* very big backups: the same size is enough */
                if ($o === 'public_html/uploads' && str_starts_with($rel, 'thumbs/')) { $same++; continue; }   /* picture copies are made again by themselves */
                $d++; if ($d <= 5) $rep[] = "  different: $o/$rel"; continue; }
            $same++; }
        echo "$o: old ", count($ot), " files, new ", count($nt), " files, missing in new $m, different $d\n"; $miss += $m; $diff += $d; }
    /* public_html code: every other file of the old website, compared with the new website */
    $ot = $tree("$OLD/public_html"); $nt = $tree("$NEW/public_html"); $m = 0; $d = 0;
    foreach ($ot as $rel => $sz) { $top = explode('/', $rel)[0]; if (in_array($top, ['.backups', 'uploads', '.private', '.logs', '.git'], true)) continue;
        if (!array_key_exists($rel, $nt)) { $m++; if ($m <= 8) $rep[] = "  old website file not on the new: $rel"; } }
    echo "public_html other files: old ", count($ot), " (all folders), missing in new $m\n";
    $ok = $miss === 0 && $diff === 0;
    /* the identity key: both copies on the new side must be the same as the old ones */
    foreach (['oweili-private/id-docs/id.key', 'oweili-key-backup/id.key'] as $k) {
        $same_k = is_file("$OLD/$k") && is_file("$NEW/$k") && hash_equals(hash_file('sha256', "$OLD/$k"), hash_file('sha256', "$NEW/$k"));
        echo "key copy $k: ", is_file("$NEW/$k") ? 'on the new side' : 'MISSING on the new side', ', ', $same_k ? 'the same as the old one' : 'NOT the same', "\n"; if (!$same_k) $ok = false; }
    echo $rep ? implode("\n", $rep) . "\n" : ''; echo $ok ? "RESULT: everything ERTSSAM needs is on the new side\n" : "RESULT: NOT safe to empty\n";
    if ($a === 'compare') exit;
    if (($_GET['go'] ?? '') !== 'yes' || !$ok || $m > 0) { echo "STOPPED: nothing deleted\n"; exit; }
    if (realpath($OLD) !== $OLD || str_starts_with(realpath($OLD), $NEW)) { echo "STOPPED: wrong folder\n"; exit; }
    $files = 0; $dirs = 0;
    $rm = function (string $p) use (&$rm, &$files, &$dirs, $OLD) { if (!str_starts_with($p, $OLD . '/')) return;
        if (is_link($p) || is_file($p)) { if (@unlink($p)) $files++; return; }
        if (is_dir($p)) { foreach (scandir($p) as $e) if ($e !== '.' && $e !== '..') $rm("$p/$e"); if (@rmdir($p)) $dirs++; } };
    foreach (scandir("$OLD/public_html") as $e) if ($e !== '.' && $e !== '..') $rm("$OLD/public_html/$e");   /* public_html itself stays, empty */
    foreach (['oweili-private', 'oweili-key-backup', 'oweili-private-backups'] as $f) if (is_dir("$OLD/$f")) $rm("$OLD/$f");
    echo "deleted: $files files, $dirs folders\nleft in the old folder:\n"; foreach (scandir($OLD) as $e) if ($e !== '.' && $e !== '..') echo '  ', $e, is_dir("$OLD/$e") ? '/ (' . count(array_diff(scandir("$OLD/$e"), ['.', '..'])) . ' items)' : '', "\n";
    exit; }
if ($a === 'keycheck') {
    require_once __DIR__ . '/identity_lib.php';
    $p = function_exists('owIdKeyProblem') ? owIdKeyProblem() : 'n/a'; echo 'key problem: ', $p ?: 'none', "\n";
    try { $c = owIdEncrypt('free-check-' . gmdate('His')); echo 'encrypt + decrypt: ', (strpos((string) owIdDecrypt($c), 'free-check-') === 0 ? 'works' : 'FAILED'), "\n"; } catch (Throwable $e) { echo "encrypt + decrypt: FAILED\n"; }
    echo 'private folder: ', defined('OW_PRIVATE_DIR') ? OW_PRIVATE_DIR : '?', "\n"; exit; }
