<?php
/* TEMPORARY (owner, 12 Dec 2026): moving day, a fresh database backup just before ertssam.com is unparked. Locked by a secret key; removed straight after */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(300);
$root = __DIR__; $db = getDB();
if (is_file($root . '/.logs/zz-moveday-dbbak-done')) { echo "already run at ", trim((string) file_get_contents($root . '/.logs/zz-moveday-dbbak-done')), "\n";
    $f = glob($root . '/.backups/db-*.sql.gz') ?: []; usort($f, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($f, 0, 2) as $x) echo 'newest database backup: .backups/', basename($x), ' (', filesize($x), " bytes)\n";
    foreach (['users', 'artworks', 'articles', 'art_places', 'certificates', 'orders', 'activity_log'] as $t) echo $t, ': ', $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), "\n";
    exit; }
$dir = $root . '/.backups';
    $stamp = gmdate('Ymd-His'); $dbName = preg_replace('/[^a-z0-9_]/i', '', (string) $db->query('SELECT DATABASE()')->fetchColumn());
    $file = "$dir/db-$dbName-$stamp.sql.gz"; $gz = gzopen($file, 'wb6'); if (!$gz) { echo "database backup FAILED\n"; exit; }
    gzwrite($gz, "-- full backup " . gmdate('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    $tables = $db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN); $rows = 0;
    foreach ($tables as $t) { $t = str_replace('`', '', (string) $t); $c = $db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
        gzwrite($gz, "\nDROP TABLE IF EXISTS `$t`;\n" . $c[1] . ";\n"); $st = $db->query("SELECT * FROM `$t`");
        while ($r = $st->fetch(PDO::FETCH_NUM)) { gzwrite($gz, "INSERT INTO `$t` VALUES (" . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string) $v), $r)) . ");\n"); $rows++; } }
    gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS=1;\n"); gzclose($gz);
    if (filesize($file) < 500) { echo "database backup FAILED (too small)\n"; exit; }
    echo "database backup ok: .backups/", basename($file), " (", count($tables), " tables, $rows rows, ", filesize($file), " bytes)\n";
foreach (['users', 'artworks', 'articles', 'art_places', 'certificates', 'orders', 'activity_log'] as $t) echo $t, ': ', $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), "\n";
@file_put_contents($root . '/.logs/zz-moveday-dbbak-done', gmdate('c'));
