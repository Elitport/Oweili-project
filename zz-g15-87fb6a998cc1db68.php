<?php
/* TEMPORARY (owner, 14 Dec 2026): prefix rename + clean backups go-live. Locked by a secret key; removed straight after.
   ?a=check · ?a=backup · ?a=errors · ?a=files · ?a=cfgnames · ?a=keycheck · ?a=mail · ?a=testcheck */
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

/* ---------- 14 Dec 2026 (2) ---------- */
if (realpath($root) !== '/home/u405344949/domains/ertssam.com/public_html') { echo "STOPPED: this page must run on the ertssam.com website\n"; exit; }
$up = dirname($root); $cfg = $root . '/config.php';
$OLDW = 'o' . 'weili'; $OLDA = "\u{0623}\u{0648}\u{064A}\u{0644}\u{064A}"; $OLDN = '/\b' . 'O' . 'W-\d/';
$fn = function (string $er) { $ow = 'o' . 'w' . substr($er, 2); return function_exists($er) ? $er : $ow; };   // works before and after the rename
$isOld = function (string $s) use ($OLDW, $OLDA, $OLDN): bool { return stripos($s, $OLDW) !== false || strpos($s, $OLDA) !== false || preg_match($OLDN, $s) === 1; };
$manifest = function (string $dir): array { $m = []; if (!is_dir($dir)) return $m;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $m[substr($f->getPathname(), strlen($dir) + 1)] = hash_file('sha256', $f->getPathname());
    ksort($m); return $m; };
$syntaxOk = function (string $code): bool { try { PhpToken::tokenize($code, TOKEN_PARSE); return true; } catch (Throwable $e) { return false; } };
/* config.php: only NAMES that use the old short prefix (functions, constants, setting names); never a value */
$cfgPrefix = function (string $code, bool $apply) {
    $t = PhpToken::tokenize($code); $out = ''; $notes = [];
    $ren = function (string $s): string { $s = preg_replace('/\bo' . 'w([A-Z])/', 'er$1', $s); return preg_replace('/\bO' . 'W_/', 'ER_', $s); };
    foreach ($t as $i => $tk) { $s = $tk->text;
        $hit = preg_match('/\bo' . 'w[A-Z]|\bO' . 'W_/', $s) === 1;
        if (!$hit) { $out .= $s; continue; }
        if ($tk->is(T_STRING)) { $out .= $ren($s); $notes[] = 'line ' . $tk->line . ': name in code ' . $ren($s); continue; }
        if ($tk->is([T_COMMENT, T_DOC_COMMENT])) { $out .= $ren($s); $notes[] = 'line ' . $tk->line . ': comment'; continue; }
        if ($tk->is(T_CONSTANT_ENCAPSED_STRING) && preg_match('/^[\'"]O' . 'W_[A-Z0-9_]+[\'"]$/', $s)) { $out .= $ren($s); $notes[] = 'line ' . $tk->line . ': setting name ' . trim($ren($s), '\'"'); continue; }
        $p1 = null; $p2 = null; for ($k = $i - 1, $c = 0; $k >= 0 && $c < 2; $k--) { if ($t[$k]->isIgnorable()) continue; if ($c === 0) $p1 = $t[$k]; else $p2 = $t[$k]; $c++; }
        if ($tk->is(T_CONSTANT_ENCAPSED_STRING) && $p1 && $p1->text === '(' && $p2 && strtolower($p2->text) === 'function_exists' && preg_match('/^[\'"]o' . 'w[A-Z][A-Za-z0-9_]*[\'"]$/', $s)) { $out .= $ren($s); $notes[] = 'line ' . $tk->line . ': function name in quotes ' . trim($ren($s), '\'"'); continue; }
        $out .= $s; $notes[] = 'line ' . $tk->line . ': inside a value or other text (NOT changed)'; }
    return [$out, $notes]; };
if ($a === 'cfgscan') { $code = (string) file_get_contents($cfg); [, $notes] = $cfgPrefix($code, false);
    echo 'config.php lines: ', substr_count($code, "\n") + 1, ' · old short prefix names: ', count($notes), "\n"; foreach ($notes as $x) echo $x, "\n";
    echo 'old name in config.php: ', $isOld($code) ? 'YES' : 'none', "\n"; exit; }
if ($a === 'cfgfix') { $code = (string) file_get_contents($cfg); [$new, $notes] = $cfgPrefix($code, true);
    if ($new === $code) { echo "nothing to change\n"; exit; }
    if (!$syntaxOk($new)) { echo "STOPPED: not valid PHP; nothing changed\n"; exit; }
    $b = $root . '/.backups/config-before-prefix-' . gmdate('Ymd-His') . '.php.bak'; if (!@copy($cfg, $b)) { echo "STOPPED: backup failed\n"; exit; } @chmod($b, 0600);
    file_put_contents($cfg, $new, LOCK_EX); echo 'config.php backup: ', basename($b), "\n"; foreach ($notes as $x) echo $x, "\n"; exit; }
if ($a === 'keycheck') {
    require_once __DIR__ . '/identity_lib.php';
    $p = $fn('erIdKeyProblem')(); echo 'key problem: ', $p ?: 'none', "\n";
    try { $c = $fn('erIdEncrypt')('g15-check-' . gmdate('His')); echo 'encrypt + decrypt: ', (strpos((string) $fn('erIdDecrypt')($c), 'g15-check-') === 0 ? 'works' : 'FAILED'), "\n"; } catch (Throwable $e) { echo "encrypt + decrypt: FAILED\n"; }
    $k1 = "$up/ertssam-private/id-docs/id.key"; $k2 = null; foreach ($manifest("$up/ertssam-key-backup") as $rel => $h) if (basename($rel) === 'id.key') $k2 = "$up/ertssam-key-backup/$rel";
    echo 'key file present: ', is_file($k1) ? 'yes' : 'NO', ' · same as the second copy: ', ($k2 && is_file($k1) && hash_file('sha256', $k1) === hash_file('sha256', $k2)) ? 'yes' : 'NO', "\n"; exit; }
if ($a === 'mail') {
    require_once $root . '/mail_lib.php'; $log = [];
    $ok = $fn('erSendMail')('contact@ertssam.com', 'ERTSSAM test email · رسالة تجربة من ارتسام', "Hello,\n\nThis is a test email sent by the ERTSSAM website after the update of 14 Dec 2026.\n\nمرحبا،\n\nهذه رسالة تجربة من موقع ارتسام بعد تحديث 14 ديسمبر 2026", false, $log);
    echo 'sent: ', $ok ? 'yes' : 'NO', "\n"; foreach ($log as $l) echo '  ', is_string($l) ? preg_replace('/(pass\w*\s*[:=]\s*)\S+/i', '$1***', $l) : json_encode($l), "\n"; exit; }
if ($a === 'logclean') {   /* the private logs: remove only the lines that carry the old name */
    $n = 0; foreach (glob($root . '/.logs/*') ?: [] as $f) { if (!is_file($f) || filesize($f) > 20 << 20) continue; $c = (string) file_get_contents($f); if (!$isOld($c)) continue;
        $lines = preg_split('/(?<=\n)/', $c); $keep = array_filter($lines, fn($l) => !$isOld($l)); $gone = count($lines) - count($keep);
        if (str_ends_with($f, '.json')) { $j = json_decode($c, true); echo basename($f), ": JSON with the old name (not changed, listed only)\n"; continue; }
        file_put_contents($f, implode('', $keep), LOCK_EX); $n += $gone; echo basename($f), ": $gone lines removed\n"; }
    echo "lines removed: $n\n"; exit; }
if ($a === 'freshbackup') {   /* ONE new full backup of the clean site: database, files, private folders */
    $stamp = gmdate('Ymd-His'); $ok = $backup();
    $dst = "$up/ertssam-private-backups"; if (!is_dir($dst)) { echo "no private backups folder\n"; exit; }
    $tar = "$dst/private-$stamp.tar"; $c = 0;
    try { $ph = new PharData($tar); foreach (['ertssam-private', 'ertssam-key-backup'] as $f) foreach (array_keys($manifest("$up/$f")) as $rel) { $ph->addFile("$up/$f/$rel", "$f/$rel"); $c++; } } catch (Throwable $e) { echo "private pack FAILED\n"; exit; }
    @chmod($tar, 0600); echo 'private folders packed: ', basename($tar), " ($c files)\n"; echo 'all done: ', $ok ? 'yes' : 'NO', "\n"; exit; }
if ($a === 'verify') {   /* check the newest backups can be read back and match the site; and that they hold no old name */
    $db1 = glob($root . '/.backups/db-*.sql.gz'); $fl = glob($root . '/.backups/files-*.tar.gz'); $pv = glob("$up/ertssam-private-backups/private-*.tar"); sort($db1); sort($fl); sort($pv);
    $d = end($db1); $f = end($fl); $p = end($pv);
    $sql = (string) gzdecode((string) file_get_contents($d)); $tabs = substr_count($sql, "\nDROP TABLE IF EXISTS "); $rows = substr_count($sql, "\nINSERT INTO ");
    $live = 0; foreach ($db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN) as $t) $live += (int) $db->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $t) . '`')->fetchColumn();
    echo 'database backup: ', basename($d), " · $tabs tables, $rows rows (live now $live) · old name inside: ", $isOld($sql) ? 'YES' : 'none', "\n";
    $g = gzopen($f, 'rb'); $n = 0; $bad = 0; $oldIn = 0; $checked = 0; $sizes = 0;
    while (!gzeof($g)) { $h = gzread($g, 512); if (strlen($h) < 512 || trim($h, "\0") === '') break;
        $name = rtrim(substr($h, 0, 100), "\0"); $pre = rtrim(substr($h, 345, 155), "\0"); if ($pre !== '') $name = $pre . '/' . $name;
        $size = octdec(trim(substr($h, 124, 12), "\0 ")); $body = $size ? gzread($g, (int) $size) : ''; if ($size % 512) gzread($g, 512 - $size % 512);
        $n++; $sizes += $size; $src = "$root/$name";
        if (!preg_match('/\.(jpg|jpeg|png|webp|avif|gif|mp4|woff2?|ttf|pdf|mmdb|ico)$/i', $name) && $isOld($body) && strpos($name, 'zz-g15-') !== 0) { $oldIn++; echo "  old name inside: $name\n"; }
        if ($checked < 400 && is_file($src) && strpos($name, '.logs/') !== 0) { $checked++; if (hash('sha256', $body) !== hash_file('sha256', $src)) $bad++; } }
    gzclose($g); echo 'files backup: ', basename($f), " · $n files, $sizes bytes · $checked compared with the live files, $bad different · old name inside: ", $oldIn ? $oldIn : 'none', "\n";
    $ph = new PharData($p); $pn = 0; $pbad = 0;
    foreach (new RecursiveIteratorIterator($ph) as $e) { $pn++; $rel = substr($e->getPathname(), strlen('phar://' . $p) + 1); if (hash('sha256', file_get_contents($e->getPathname())) !== hash_file('sha256', "$up/$rel")) $pbad++; }
    echo 'private backup: ', basename($p), " · $pn files, $pbad different\n"; exit; }
if ($a === 'delold') {   /* delete every OLDER backup; keep the newest db, files and private backup, the deny file, the key and its second copy */
    $keepDb = basename((string) ($_GET['db'] ?? '')); $keepFl = basename((string) ($_GET['fl'] ?? '')); $keepPv = basename((string) ($_GET['pv'] ?? ''));
    if (!is_file("$root/.backups/$keepDb") || !is_file("$root/.backups/$keepFl") || !is_file("$up/ertssam-private-backups/$keepPv")) { echo "STOPPED: the new backups were not named exactly; nothing deleted\n"; exit; }
    $rm = function (string $p) use (&$rm): int { if (is_link($p) || is_file($p)) return @unlink($p) ? 1 : 0; $n = 0; foreach (scandir($p) ?: [] as $x) if ($x !== '.' && $x !== '..') $n += $rm("$p/$x"); @rmdir($p); return $n; };
    $n = 0; foreach (scandir("$root/.backups") as $x) { if (in_array($x, ['.', '..', '.htaccess', $keepDb, $keepFl], true)) continue; $n += $rm("$root/.backups/$x"); echo "deleted: .backups/$x\n"; }
    foreach (scandir("$up/ertssam-private-backups") as $x) { if (in_array($x, ['.', '..', $keepPv], true)) continue; $n += $rm("$up/ertssam-private-backups/$x"); echo "deleted: ertssam-private-backups/$x\n"; }
    echo "files deleted: $n\n"; echo 'left in .backups: ', implode(', ', array_diff(scandir("$root/.backups"), ['.', '..'])), "\n";
    echo 'left in ertssam-private-backups: ', implode(', ', array_diff(scandir("$up/ertssam-private-backups"), ['.', '..'])), "\n"; exit; }
if ($a === 'dbscan') {
    $cols = $db->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('char','varchar','text','tinytext','mediumtext','longtext','json','enum','set')")->fetchAll(PDO::FETCH_NUM); $hits = 0;
    foreach ($db->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE '%$OLDW%' OR COLUMN_NAME LIKE '%$OLDW%')") as $r) { echo 'name with old word: ', implode('.', $r), "\n"; $hits++; }
    foreach ($cols as [$tb, $co]) { $st = $db->prepare("SELECT COUNT(*) FROM `$tb` WHERE `$co` LIKE ? OR `$co` LIKE ? OR BINARY `$co` REGEXP ?"); $st->execute(["%$OLDW%", "%$OLDA%", '(^|[^A-Za-z0-9])O' . 'W-[0-9]']); $c = (int) $st->fetchColumn(); if ($c) { echo "$tb.$co: $c rows\n"; $hits += $c; } }
    echo 'rows with the old name or old-style numbers: ', $hits, "\n"; exit; }
if ($a === 'search') {
    $n = 0; $pre = 0; foreach ($walk(['.git']) as $rel) { if (strpos($rel, 'zz-g15-') === 0) continue;
        $big = preg_match('/\.(jpg|jpeg|png|webp|avif|gif|mp4|woff2?|ttf|pdf|gz|tar|mmdb|ico)$/i', $rel);
        if (stripos($rel, $OLDW) !== false) { echo "file name: $rel\n"; $n++; }
        if ($big) continue; $c = (string) @file_get_contents("$root/$rel");
        if ($isOld($c)) { echo "old name inside: $rel\n"; $n++; }
        if (strpos($rel, 'lib/') !== 0 && strpos($rel, 'assets/vendor/') !== 0 && strpos($rel, '.agents/') !== 0 && strpos($rel, '.claude/') !== 0 && preg_match('/\bo' . 'w[A-Z]|\bO' . 'W_|(?<![A-Za-z0-9_])o' . 'w-/', $c)) { echo "old short prefix: $rel\n"; $pre++; } }
    foreach (array_merge(scandir($up), scandir("$up/ertssam-private-backups")) as $f) if (stripos($f, $OLDW) !== false) { echo "folder or file next to the website: $f\n"; $n++; }
    echo "old name in files and folders: $n · old short prefix in our code: $pre\n"; exit; }
if ($a === 'folders') { foreach (scandir($up) as $f) if ($f[0] !== '.' || $f === '.builds') echo $f, is_dir("$up/$f") ? '/' : '', "\n"; echo "-- backups: ", implode(', ', array_diff(scandir("$root/.backups"), ['.', '..'])), "\n-- private backups: ", implode(', ', array_diff(scandir("$up/ertssam-private-backups"), ['.', '..'])), "\n"; exit; }
if ($a === 'testacc') { $s = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'test_accounts'"); $s->execute(); echo "test accounts setting: ", (string) ($s->fetchColumn() ?: "(none)"), "\n"; exit; }
echo "unknown action\n";
