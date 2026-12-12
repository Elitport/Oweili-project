<?php
/* TEMPORARY (owner, 12 Dec 2026): moving the website to its own ertssam.com website on the same Hostinger account.
   Locked by a secret key. SWITCHED OFF everywhere except inside domains/ertssam.com/public_html (on any other website it answers 404, also with the key).
   It only READS the old website folder (domains/oweili.com) and only ADDS files to the new one: it never deletes, moves or changes a file in the old folder,
   and never overwrites a file that already exists in the new folder. The same database is used (config.php is copied as it is). Never prints a secret.
   ?a=check   read only: what would be copied, what is already there
   ?a=copy    config.php, uploads/, .private/, .logs/ into the new public_html; oweili-private, oweili-key-backup, oweili-private-backups next to it
   ?a=backups .backups/ (large), in parts: run again until it says "all done" (&t= seconds per run, 1 to 240, for tests)
   ?a=files   the new website's code files with their git fingerprints · ?a=errors  the newest lines of the new website's error log
   ?a=verify  every copied file checked against the old one, the identity key, the database, uploads
   Removed after the move. */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
$dst = realpath(__DIR__);                       // the new public_html
$dstDom = dirname($dst);                        // .../domains/ertssam.com
$srcDom = dirname($dstDom) . '/oweili.com';     // .../domains/oweili.com
$src = $srcDom . '/public_html';
if (basename($dst) !== 'public_html' || basename($dstDom) !== 'ertssam.com' || basename(dirname($dstDom)) !== 'domains' || !is_dir($src) || !is_file($src . '/config.php')) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(290); @ignore_user_abort(true);
$a = (string) ($_GET['a'] ?? 'check');
$t0 = microtime(true);

// what to copy: [label, source path, target path]
$ESSENTIAL = [
    ['config.php', "$src/config.php", "$dst/config.php"],
    ['uploads', "$src/uploads", "$dst/uploads"],
    ['.private', "$src/.private", "$dst/.private"],
    ['.logs', "$src/.logs", "$dst/.logs"],
    ['oweili-private', "$srcDom/oweili-private", "$dstDom/oweili-private"],
    ['oweili-key-backup', "$srcDom/oweili-key-backup", "$dstDom/oweili-key-backup"],
    ['oweili-private-backups', "$srcDom/oweili-private-backups", "$dstDom/oweili-private-backups"],
];
$BACKUPS = [['.backups', "$src/.backups", "$dst/.backups"]];

// every file under a path (a single file is itself); symbolic links are never followed
$files = function (string $p): array {
    if (is_link($p)) return [];
    if (is_file($p)) return [''];
    if (!is_dir($p)) return [];
    $out = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) { if ($f->isLink()) continue; if ($f->isFile()) $out[] = substr($f->getPathname(), strlen($p)); }
    sort($out); return $out;
};
$same = function (string $s, string $d): bool { return is_file($d) && filesize($s) === filesize($d) && hash_file('sha1', $s) === hash_file('sha1', $d); };
$mkdirs = function (string $sDir, string $dDir) use (&$mkdirs): void {   // make the folder with the old folder's permissions
    if (is_dir($dDir)) return;
    $mkdirs(dirname($sDir), dirname($dDir));
    @mkdir($dDir, is_dir($sDir) ? (fileperms($sDir) & 0777) : 0755);
    if (is_dir($sDir)) @chmod($dDir, fileperms($sDir) & 0777);
};
$quick = fn (string $s, string $d): bool => is_file($d) && filesize($s) === filesize($d) && filemtime($s) === filemtime($d);   // copied by this page earlier (the full check is in verify)
$fmt = fn (int $b): string => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024, 1) . ' KB';

// copy a set; $budget = seconds before stopping (run again to continue)
$copySet = function (array $set, float $budget) use ($files, $same, $quick, $mkdirs, $fmt, $t0): bool {
    $allDone = true;
    foreach ($set as [$label, $s, $d]) {
        $list = $files($s);
        if (!$list) { echo $label, ": nothing in the old folder\n"; continue; }
        $new = 0; $ok = 0; $kept = 0; $bad = 0; $bytes = 0;
        foreach ($list as $rel) {
            if (microtime(true) - $t0 > $budget) { $allDone = false; echo $label, ": stopped for time, run again to continue\n"; break; }
            $sf = $s . $rel; $df = $d . $rel;
            if (file_exists($df) || is_link($df)) {
                if ($quick($sf, $df) || $same($sf, $df)) $ok++; else { $kept++; echo '  kept (already in the new folder, different): ', $label, $rel, "\n"; }
                continue;
            }
            $mkdirs(dirname($sf), dirname($df));
            $tmp = $df . '.zz-copying';
            if (!@copy($sf, $tmp)) { $bad++; @unlink($tmp); echo '  FAILED to copy: ', $label, $rel, "\n"; continue; }
            @chmod($tmp, fileperms($sf) & 0777);
            @touch($tmp, filemtime($sf));
            if (!$same($sf, $tmp) || !@rename($tmp, $df)) { $bad++; @unlink($tmp); echo '  FAILED check after copy: ', $label, $rel, "\n"; continue; }
            $new++; $bytes += filesize($df);
        }
        echo $label, ': ', count($list), ' files · copied now ', $new, ' (', $fmt($bytes), ') · already the same ', $ok, ' · kept ', $kept, ' · failed ', $bad, "\n";
        if ($bad) $allDone = false;
    }
    return $allDone;
};

// compare old and new: missing / different
$compare = function (array $set) use ($files, $same): int {
    $problems = 0;
    foreach ($set as [$label, $s, $d]) {
        $list = $files($s); $miss = 0; $diff = 0; $permDiff = 0;
        foreach ($list as $rel) {
            $sf = $s . $rel; $df = $d . $rel;
            if (!is_file($df)) { $miss++; continue; }
            if (!$same($sf, $df)) $diff++;
            elseif ((fileperms($sf) & 0777) !== (fileperms($df) & 0777)) $permDiff++;
        }
        echo $label, ': ', count($list), ' files · missing ', $miss, ' · different ', $diff, ' · other permissions ', $permDiff, "\n";
        $problems += $miss + $diff + $permDiff;
    }
    return $problems;
};

echo 'old website: ', $src, "\nnew website: ", $dst, "\n";
if ($a === 'check') {
    foreach (array_merge($ESSENTIAL, $BACKUPS) as [$label, $s, $d]) {
        $list = $files($s); $b = 0; $there = 0;
        foreach ($list as $rel) { $b += filesize($s . $rel); if (file_exists($d . $rel)) $there++; }
        echo $label, ': ', count($list), ' files (', $fmt($b), ') · already in the new folder: ', $there, "\n";
    }
    echo 'code in the new folder (from GitHub): ', is_file("$dst/index.php") && is_file("$dst/identity_lib.php") ? 'yes' : 'NO', "\n";
    exit;
}
$budget = max(1, min(240, (int) ($_GET['t'] ?? 240)));
if ($a === 'copy') { echo $copySet($ESSENTIAL, $budget) ? "essential files: all done\n" : "essential files: NOT done, see above\n"; exit; }
if ($a === 'backups') { echo $copySet($BACKUPS, $budget) ? ".backups: all done\n" : ".backups: run again to continue\n"; exit; }
if ($a === 'verify') {
    $p = $compare(array_values(array_filter($ESSENTIAL, fn ($x) => $x[0] !== '.logs')));
    echo 'only for information (logs the new website may already have written; .backups once copied):', "\n"; $compare([$ESSENTIAL[3]]); $compare($BACKUPS);
    echo 'essential files: ', $p === 0 ? 'all the same' : "PROBLEMS: $p", "\n";
    if (!is_file("$dst/config.php") || !is_file("$dst/identity_lib.php")) { echo "config.php or the code is missing: stop\n"; exit; }
    try {
        require_once $dst . '/config.php';
        require_once $dst . '/identity_lib.php';
        echo 'private folder in use: ', owIdBase(), "\n";
        $kp = owIdKeyProblem(); echo 'key problem: ', $kp === '' ? '(none)' : $kp, "\n";
        if ($kp === '') { $t = 'test-' . bin2hex(random_bytes(6)); echo 'encrypt + decrypt: ', owIdDecrypt(owIdEncrypt($t)) === $t ? 'ok' : 'FAILED', "\n"; }
        $db = getDB(); echo 'database: ', (int) $db->query('SELECT 1')->fetchColumn() === 1 ? 'connects' : 'FAILED', ' · users: ', $db->query('SELECT COUNT(*) FROM users')->fetchColumn(), ' · art places: ', $db->query('SELECT COUNT(*) FROM art_places')->fetchColumn(), "\n";
        echo 'uploads readable: ', is_dir("$dst/uploads") && is_readable("$dst/uploads") ? 'yes' : 'NO', "\n";
    } catch (Throwable $e) { echo 'CHECK FAILED: ', get_class($e), "\n"; }
    exit;
}
if ($a === 'files') {   // every code file of the new website with its git fingerprint (server-only folders left out)
    $out = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dst, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if (!$f->isFile()) continue; $rel = substr($f->getPathname(), strlen($dst) + 1);
        if (in_array(explode('/', $rel)[0], ['.backups', 'uploads', '.logs', '.private', '.git', '.builds'], true) || $rel === 'config.php') continue; $out[] = $rel; }
    sort($out); foreach ($out as $rel) { $c = (string) @file_get_contents("$dst/$rel"); echo sha1('blob ' . strlen($c) . "\0" . $c), ' ', $rel, "\n"; }
    exit; }
if ($a === 'errors') { $f = $dst . '/.logs/php-errors.log'; if (!is_file($f)) { echo "no error log\n"; exit; } $l = file($f); echo 'lines: ', count($l), "\n"; foreach (array_slice($l, -15) as $x) echo $x; exit; }
http_response_code(404);
