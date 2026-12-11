<?php
/* TEMPORARY (owner, 11 Dec 2026): read-only check after putting the identity key change live. Locked by a secret key; removed straight after.
   ?a=files · ?a=key (never prints the key) · ?a=errors */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(300);
$a = (string) ($_GET['a'] ?? 'key'); $root = __DIR__;
if ($a === 'files') {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)); $out = [];
    foreach ($it as $f) { if (!$f->isFile()) continue; $rel = substr($f->getPathname(), strlen($root) + 1);
        if (in_array(explode('/', $rel)[0], ['.backups', 'uploads', '.logs', '.private', '.git'], true) || $rel === 'config.php') continue; $out[] = $rel; }
    sort($out);
    foreach ($out as $rel) { $c = (string) @file_get_contents("$root/$rel"); echo sha1('blob ' . strlen($c) . "\0" . $c), ' ', $rel, "\n"; }
    exit; }
if ($a === 'key') {
    require_once __DIR__ . '/identity_lib.php';
    echo 'OW_PRIVATE_DIR defined: ', defined('OW_PRIVATE_DIR') ? 'yes' : 'no', "\n";
    echo 'override in config.php: ', defined('OWEILI_PRIVATE_DIR') || defined('OWEILI_ID_DIR') ? 'yes' : 'no', "\n";
    echo 'private folder in use: ', owIdBase(), "\n";
    $p = owIdKeyProblem(); echo 'key problem: ', $p === '' ? '(none)' : $p, "\n";
    echo 'warning shown to owner: ', owIdKeyAlertHtml() === '' ? 'no' : 'YES', "\n";
    try { $t = 'test-' . bin2hex(random_bytes(6)); $b = owIdEncrypt($t); echo 'encrypt + decrypt: ', owIdDecrypt($b) === $t ? 'ok' : 'FAILED', "\n"; }
    catch (Throwable $e) { echo 'encrypt + decrypt: FAILED (', $e->getMessage(), ")\n"; }
    $n = 0; foreach (scandir(dirname($root)) ?: [] as $d) if ($d !== '.' && $d !== '..' && str_starts_with($d, 'oweili-')) { echo 'next to the website: ', $d, "\n"; $n++; }
    exit; }
if ($a === 'errors') { $f = $root . '/.logs/php-errors.log'; if (!is_file($f)) { echo "no error log\n"; exit; } $l = file($f); echo 'lines: ', count($l), "\n"; foreach (array_slice($l, -25) as $x) echo $x; exit; }
