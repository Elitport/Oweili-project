<?php
/* TEMPORARY (owner, 14 Dec 2026): old-name clean-up go-live. Locked by a secret key; removed straight after.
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

/* ---------- 14 Dec 2026 ---------- */
if (realpath($root) !== '/home/u405344949/domains/ertssam.com/public_html') { echo "STOPPED: this page must run on the ertssam.com website\n"; exit; }
$up = dirname($root);
$cfg = $root . '/config.php';
$OLDF = ['o' . 'weili-private', 'o' . 'weili-key-backup', 'o' . 'weili-private-backups'];
$NEWF = ['ertssam-private', 'ertssam-key-backup', 'ertssam-private-backups'];
$OLDW = 'o' . 'weili'; $OLDU = 'O' . 'WEILI';
$manifest = function (string $dir): array { $m = []; if (!is_dir($dir)) return $m;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $m[substr($f->getPathname(), strlen($dir) + 1)] = hash_file('sha256', $f->getPathname()) . ' ' . substr(sprintf('%o', fileperms($f->getPathname())), -4);
    ksort($m); return $m; };
$cfgBackup = function (string $tag) use ($root, $cfg): bool { $b = $root . '/.backups/config-' . $tag . '-' . gmdate('Ymd-His') . '.php.bak';
    $ok = @copy($cfg, $b); if ($ok) @chmod($b, 0600); echo 'config.php backup: ', $ok ? basename($b) : 'FAILED', "\n"; return $ok; };
$syntaxOk = function (string $code): bool { try { PhpToken::tokenize($code, TOKEN_PARSE); return true; } catch (Throwable $e) { return false; } };
/* the config.php changes, token by token: setting NAMES, comments and message texts only; setting VALUES are never changed */
$cfgTransform = function (string $code, bool $report) use ($OLDW, $OLDU) {
    $t = PhpToken::tokenize($code); $out = ''; $n = count($t); $notes = [];
    $prevSig = function (int $i, int $back) use ($t) { $k = $i; $c = 0; while ($k > 0) { $k--; if ($t[$k]->isIgnorable()) continue; if (++$c === $back) return $t[$k]; } return null; };
    $txt = fn(string $s) => str_ireplace([$OLDW . '.com', 'أويلي'], ['ertssam.com', 'ارتسام'], str_replace([$OLDU, 'O' . 'weili', $OLDW], ['ERTSSAM', 'ERTSSAM', 'ertssam'], $s));
    for ($i = 0; $i < $n; $i++) { $tk = $t[$i]; $s = $tk->text;
        if (stripos($s, $OLDW) === false && strpos($s, 'أويلي') === false) { $out .= $s; continue; }
        $line = $tk->line;
        if ($tk->is([T_COMMENT, T_DOC_COMMENT])) { $out .= $txt($s); $notes[] = "line $line: comment text"; continue; }
        if ($tk->is(T_STRING)) { $out .= str_replace($OLDU . '_', 'ERTSSAM_', $s); $notes[] = "line $line: name used in code: " . str_replace($OLDU . '_', 'ERTSSAM_', $s); continue; }
        if ($tk->is(T_CONSTANT_ENCAPSED_STRING)) {
            $p1 = $prevSig($i, 1); $p2 = $prevSig($i, 2);
            if ($p1 && $p1->text === '(' && $p2 && in_array(strtolower($p2->text), ['define', 'defined', 'constant'], true) && preg_match('/^[\'"]' . $OLDU . '_[A-Z0-9_]+[\'"]$/', $s)) {
                $out .= str_replace($OLDU . '_', 'ERTSSAM_', $s); $notes[] = "line $line: setting name " . trim(str_replace($OLDU . '_', 'ERTSSAM_', $s), '\'"'); continue; }
            /* find the call this string belongs to */
            $depth = 0; $fn = ''; $isDefVal = false;
            for ($k = $i - 1; $k >= 0; $k--) { $x = $t[$k]->text; if ($x === ')') $depth++; elseif ($x === '(') { if ($depth === 0) { $q = $k; do { $q--; } while ($q >= 0 && $t[$q]->isIgnorable()); $fn = $q >= 0 ? strtolower($t[$q]->text) : ''; break; } $depth--; } elseif ($x === ';' || $x === '{' || $x === '}') break; }
            if ($fn === 'define') { $out .= $s; $notes[] = "line $line: a setting VALUE contains the old name (NOT changed)"; continue; }
            if (in_array($fn, ['error_log', 'session_name', 'header'], true)) { $out .= $txt($s); $notes[] = "line $line: text inside $fn(…)"; continue; }
            $out .= $s; $notes[] = "line $line: other text inside " . ($fn ?: 'code') . " (NOT changed)"; continue; }
        $out .= $s; $notes[] = "line $line: other (" . $tk->getTokenName() . ", NOT changed)"; }
    return [$out, $notes]; };
$ALIAS_START = "\n/* TEMP-ALIAS-14DEC (removed the same day) */\n"; $ALIAS_END = "/* /TEMP-ALIAS-14DEC */\n";
if ($a === 'cfgscan') { $code = (string) file_get_contents($cfg); [, $notes] = $cfgTransform($code, true);
    echo 'config.php lines: ', substr_count($code, "\n") + 1, ' · alias block: ', strpos($code, 'TEMP-ALIAS-14DEC') !== false ? 'present' : 'none', "\n"; foreach ($notes as $x) echo $x, "\n"; exit; }
if ($a === 'cfgalias') {   /* phase 1: the new names point to the old ones, so old and new code both work */
    $code = (string) file_get_contents($cfg); if (strpos($code, 'TEMP-ALIAS-14DEC') !== false) { echo "alias block already there\n"; exit; }
    preg_match_all('/define\s*\(\s*[\'"](' . $OLDU . '_[A-Z0-9_]+)[\'"]/', $code, $m); $names = array_values(array_unique($m[1]));
    $blk = $ALIAS_START; foreach ($names as $nm) { $nn = str_replace($OLDU . '_', 'ERTSSAM_', $nm); $blk .= "if (defined('$nm') && !defined('$nn')) define('$nn', constant('$nm'));\n"; } $blk .= $ALIAS_END;
    $new = preg_match('/\?>\s*$/', $code) ? preg_replace('/\?>\s*$/', $blk . "?>\n", $code) : rtrim($code, "\n") . "\n" . $blk;
    if (!$syntaxOk($new)) { echo "STOPPED: the new config.php would not be valid PHP; nothing changed\n"; exit; }
    if (!$cfgBackup('before-alias')) exit; file_put_contents($cfg, $new, LOCK_EX);
    echo 'alias names: ', implode(', ', array_map(fn($x) => str_replace($OLDU . '_', 'ERTSSAM_', $x), $names)), "\n"; exit; }
if ($a === 'cfgfix') {     /* phase 2: rename in place, remove the alias block */
    $code = (string) file_get_contents($cfg); $s0 = strpos($code, $ALIAS_START); $e0 = strpos($code, $ALIAS_END);
    if ($s0 !== false && $e0 !== false) $code = substr($code, 0, $s0) . "\n" . substr($code, $e0 + strlen($ALIAS_END));
    [$new, $notes] = $cfgTransform($code, false);
    if (!$syntaxOk($new)) { echo "STOPPED: the new config.php would not be valid PHP; nothing changed\n"; exit; }
    if (!$cfgBackup('before-rename')) exit; file_put_contents($cfg, $new, LOCK_EX);
    foreach ($notes as $x) echo $x, "\n"; echo 'old name left in config.php: ', substr_count(strtolower($new), $OLDW), "\n"; exit; }
if ($a === 'folders') { foreach (array_merge($OLDF, $NEWF) as $f) { $p = "$up/$f"; echo $f, ': ', is_link($p) ? 'link → ' . readlink($p) : (is_dir($p) ? 'folder (' . count($manifest($p)) . ' files)' : 'none'), "\n"; } exit; }
if ($a === 'privbak') {   /* a packed copy of the private folders before the move (stays next to them, 0600) */
    $dst = "$up/" . $OLDF[2]; if (!is_dir($dst)) { echo "no backups folder\n"; exit; }
    $tar = "$dst/before-rename-" . gmdate('Ymd-His') . '.tar';
    try { $ph = new PharData($tar); $c = 0; foreach ([$OLDF[0], $OLDF[1]] as $f) foreach (array_keys($manifest("$up/$f")) as $rel) { $ph->addFile("$up/$f/$rel", "$f/$rel"); $c++; } } catch (Throwable $e) { echo "pack FAILED\n"; exit; }
    echo "files packed: $c\n";
    @chmod($tar, 0600); echo 'packed: ', basename($tar), ' (', filesize($tar), " bytes)\n"; exit; }
if ($a === 'move') {   /* rename each folder (same disk = the very same files), then check every file byte for byte. Never makes a key */
    foreach ($OLDF as $i => $f) { $o = "$up/$f"; $nw = "$up/" . $NEWF[$i];
        if (is_link($o)) { echo "$f: already a link, skipped\n"; continue; }
        if (!is_dir($o)) { echo "$f: not there, skipped\n"; continue; }
        if (file_exists($nw)) { echo "STOPPED: {$NEWF[$i]} already exists\n"; exit; }
        $before = $manifest($o);
        if (!@rename($o, $nw)) { echo "STOPPED: could not move $f\n"; exit; }
        $after = $manifest($nw);
        echo $f, ' → ', $NEWF[$i], ': ', count($before), ' files, ', $before === $after ? 'every file the same byte for byte (and same permissions)' : 'DIFFERENT!', "\n";
        if ($i === 0) echo '  temporary link for the old code: ', @symlink($nw, $o) ? 'made' : 'FAILED', "\n"; }
    $k1 = "$up/{$NEWF[0]}/id-docs/id.key"; $k2 = null;
    foreach ($manifest("$up/{$NEWF[1]}") as $rel => $h) if (basename($rel) === 'id.key') $k2 = "$up/{$NEWF[1]}/$rel";
    echo 'key file: ', is_file($k1) ? 'present' : 'MISSING', ' · same as the second copy: ', ($k2 && is_file($k1) && hash_file('sha256', $k1) === hash_file('sha256', $k2)) ? 'yes' : 'NO', "\n"; exit; }
if ($a === 'unlink') { $o = "$up/" . $OLDF[0]; echo is_link($o) ? (@unlink($o) ? "temporary link removed\n" : "FAILED\n") : "no link\n"; exit; }
if ($a === 'keycheck') {
    require_once __DIR__ . '/identity_lib.php';
    $p = function_exists('owIdKeyProblem') ? owIdKeyProblem() : 'n/a'; echo 'key problem: ', $p ?: 'none', "\n";
    try { $c = owIdEncrypt('g14-check-' . gmdate('His')); echo 'encrypt + decrypt: ', (strpos((string) owIdDecrypt($c), 'g14-check-') === 0 ? 'works' : 'FAILED'), "\n"; } catch (Throwable $e) { echo "encrypt + decrypt: FAILED\n"; }
    echo 'private folder: ', defined('OW_PRIVATE_DIR') ? OW_PRIVATE_DIR : '?', "\n";
    foreach ($db->query("SELECT (SELECT COUNT(*) FROM identity_checks) a, (SELECT COUNT(*) FROM bank_details) b, (SELECT COUNT(*) FROM shipping_addresses) c") as $r) echo 'encrypted records: identity ', $r['a'], ', bank ', $r['b'], ', addresses ', $r['c'], "\n"; exit; }
if ($a === 'mail') {
    require_once $root . '/mail_lib.php'; $log = [];
    $ok = owSendMail('contact@ertssam.com', 'ERTSSAM test email · رسالة تجربة من ارتسام', "Hello,\n\nThis is a test email sent by the ERTSSAM website after the update of 14 Dec 2026.\n\nمرحبا،\n\nهذه رسالة تجربة من موقع ارتسام بعد تحديث 14 ديسمبر 2026", false, $log);
    echo 'sent: ', $ok ? 'yes' : 'NO', "\n"; foreach ($log as $l) echo '  ', is_string($l) ? preg_replace('/(pass\w*\s*[:=]\s*)\S+/i', '$1***', $l) : json_encode($l), "\n"; exit; }
if ($a === 'dbscan' || $a === 'dbclean') {   /* every text column of every table: the old name, and OW- numbers */
    $hits = []; $cols = $db->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('char','varchar','text','tinytext','mediumtext','longtext','json','enum','set')")->fetchAll(PDO::FETCH_NUM);
    foreach ($db->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE '%$OLDW%' OR COLUMN_NAME LIKE '%$OLDW%')") as $r) echo 'NAME with old word: ', implode('.', $r), "\n";
    foreach ($cols as [$tb, $co]) { $pk = $db->query("SHOW KEYS FROM `$tb` WHERE Key_name = 'PRIMARY'")->fetch(PDO::FETCH_ASSOC); $id = $pk ? $pk['Column_name'] : null;
        $st = $db->prepare("SELECT " . ($id ? "`$id`" : "'?'") . " AS id, `$co` AS v FROM `$tb` WHERE `$co` LIKE ? OR `$co` LIKE ? OR BINARY `$co` LIKE ?"); $st->execute(["%$OLDW%", '%أويلي%', '%OW-2%']);
        foreach ($st as $r) { $v = (string) $r['v']; $pos = max(0, (int) stripos($v, $OLDW) - 40);
            $hits[] = [$tb, $co, $r['id']]; echo "$tb.$co id ", $r['id'], ': …', mb_substr(preg_replace('/\s+/', ' ', substr($v, $pos, 160)), 0, 120), "…\n"; } }
    echo 'rows found: ', count($hits), "\n";
    if ($a === 'dbclean') {
        $want = ['activity_log' => ['130', '162'], 'login_attempts' => ['14', '15']]; $got = [];
        foreach ($hits as [$tb, , $id]) $got[$tb][] = (string) $id; foreach ($got as &$g) sort($g); unset($g);
        if ($got != $want) { echo "STOPPED: not exactly the 4 known old rows; nothing deleted\n"; exit; }
        foreach ($hits as [$tb, , $id]) { $d = $db->prepare("DELETE FROM `$tb` WHERE id = ?"); $d->execute([(int) $id]); echo "deleted $tb id $id: ", $d->rowCount(), "\n"; } }
    exit; }
if ($a === 'search') {   /* the website files, config.php and the folder names */
    $n = 0; $skip = ['.backups', 'uploads', '.git', 'lib'];
    foreach ($walk($skip) as $rel) { if (preg_match('/\.(jpg|jpeg|png|webp|avif|gif|mp4|woff2?|ttf|pdf|gz|tar|mmdb|ico)$/i', $rel)) continue;
        $c = (string) @file_get_contents("$root/$rel"); $x = substr_count(strtolower($c), $OLDW) + substr_count($c, 'أويلي') + preg_match_all('/\bOW-\d/', $c) + preg_match_all('/\bow_[a-z]/', $c);
        if (stripos($rel, $OLDW) !== false || $x) { echo "$rel: $x\n"; $n++; } }
    foreach (scandir($up) as $f) if (stripos($f, $OLDW) !== false) { echo "folder next to the website: $f\n"; $n++; }
    echo 'files or folders with the old name: ', $n, "\n"; exit; }
echo "unknown action\n";
