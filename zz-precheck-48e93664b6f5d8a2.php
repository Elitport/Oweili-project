<?php
/* TEMPORARY (owner, 12 Dec 2026): read-only check before moving the website to its own ertssam.com website. Locked by a secret key; removed straight after. Never prints secrets */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(300);
$root = __DIR__; $dom = dirname($root); $home = dirname(dirname($dom));
echo 'php version: ', PHP_VERSION, ' (', PHP_SAPI, ")\n";
$ext = get_loaded_extensions(); sort($ext, SORT_FLAG_CASE | SORT_STRING); echo 'php add-ons: ', implode(' ', $ext), "\n";
foreach (['open_basedir', 'memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size', 'disable_functions'] as $k) echo $k, ': ', (string) ini_get($k) ?: '(empty)', "\n";
echo 'server address: ', $_SERVER['SERVER_ADDR'] ?? '?', "\n";
echo 'website folder: ', $root, "\n";
echo 'home folder: ', $home, "\n";
$df = @disk_free_space($home); echo 'free disk (server view): ', $df === false ? '?' : round($df / 1048576) . ' MB', "\n";
$size = function (string $p) use (&$size): array { if (is_file($p)) return [1, (int) filesize($p)]; $n = 0; $b = 0; if (!is_dir($p)) return [0, 0];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) { $n++; $b += $f->getSize(); } return [$n, $b]; };
$tot = 0;
foreach (['public_html (whole)' => $root, 'config.php' => "$root/config.php", 'uploads' => "$root/uploads", '.private' => "$root/.private", '.backups' => "$root/.backups", '.logs' => "$root/.logs",
          'oweili-private' => "$dom/oweili-private", 'oweili-key-backup' => "$dom/oweili-key-backup", 'oweili-private-backups' => "$dom/oweili-private-backups"] as $l => $p) {
    [$n, $b] = $size($p); if ($l !== 'public_html (whole)') $tot += $b; echo 'size ', $l, ': ', $n, ' files, ', round($b / 1048576, 1), " MB\n"; }
echo 'to copy besides the code: ', round($tot / 1048576, 1), " MB\n";
echo 'can list the domains folder: ', is_readable("$home/domains") && @scandir("$home/domains") !== false ? 'yes' : 'no', "\n";
foreach (@scandir("$home/domains") ?: [] as $d) if ($d[0] !== '.') echo '  domains/', $d, (is_dir("$home/domains/$d/public_html") ? ' (has public_html)' : ''), "\n";
echo 'domains folder writable: ', is_writable("$home/domains") ? 'yes' : 'no', "\n";
echo 'ertssam.com folder exists now: ', is_dir("$home/domains/ertssam.com") ? 'yes' : 'no', "\n";
$c = (string) @file_get_contents("$root/config.php");
echo 'config.php lines naming /home/: ', preg_match_all('#/home/#', $c), ' · naming oweili.com: ', preg_match_all('#oweili\.com#i', $c), ' · __DIR__ used: ', substr_count($c, '__DIR__'), "\n";
foreach (['copy', 'rename', 'symlink', 'exec', 'shell_exec', 'proc_open'] as $f) echo 'function ', $f, ': ', function_exists($f) && !in_array($f, array_map('trim', explode(',', (string) ini_get('disable_functions'))), true) ? 'yes' : 'no', "\n";
