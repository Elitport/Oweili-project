<?php
/* TEMPORARY (owner, 10 Dec 2026): READ-ONLY check for the rename to ertssam.com. Locked by a secret key; removed straight after. Changes nothing. */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(120);
$a = (string) ($_GET['a'] ?? 'dns');
if ($a === 'dns') {
  $names = ['ertssam.com','www.ertssam.com','_dmarc.ertssam.com','hostingermail-a._domainkey.ertssam.com','hostingermail-b._domainkey.ertssam.com','hostingermail-c._domainkey.ertssam.com',
            'oweili.com','www.oweili.com','_dmarc.oweili.com','hostingermail-a._domainkey.oweili.com','hostingermail-b._domainkey.oweili.com','hostingermail-c._domainkey.oweili.com','autodiscover.oweili.com','autoconfig.oweili.com'];
  $types = ['NS'=>DNS_NS,'SOA'=>DNS_SOA,'A'=>DNS_A,'AAAA'=>DNS_AAAA,'CNAME'=>DNS_CNAME,'MX'=>DNS_MX,'TXT'=>DNS_TXT,'CAA'=>defined('DNS_CAA')?DNS_CAA:0];
  foreach ($names as $n) { echo "### $n\n";
    foreach ($types as $tn => $t) { if (!$t) continue; $r = @dns_get_record($n, $t); if (!$r) continue;
      foreach ($r as $x) { $v = $x['target'] ?? $x['ip'] ?? $x['ipv6'] ?? (isset($x['txt']) ? $x['txt'] : null) ?? ($x['mname'] ?? null) ?? ($x['value'] ?? json_encode($x));
        if ($tn === 'MX') $v = $x['pri'] . ' ' . $x['target']; if ($tn === 'SOA') $v = $x['mname'] . ' ' . $x['rname'];
        if ($tn === 'CAA') $v = ($x['tag'] ?? '') . ' ' . ($x['value'] ?? '');
        echo "$tn\t", substr((string) $v, 0, 300), "\n"; } } }
  echo "### server\nSERVER_ADDR ", $_SERVER['SERVER_ADDR'] ?? '?', "\n";
  exit; }
if ($a === 'http') {
  foreach (['https://ertssam.com/','http://ertssam.com/','https://www.ertssam.com/','http://www.ertssam.com/','https://oweili.com/','http://oweili.com/','https://www.oweili.com/','https://oweili.com/verify'] as $u) {
    $c = curl_init($u); curl_setopt_array($c, [CURLOPT_NOBODY=>false, CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_TIMEOUT=>12, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_CERTINFO=>true, CURLOPT_USERAGENT=>'Mozilla/5.0 (rename check)']);
    $r = curl_exec($c); $i = curl_getinfo($c); $e = curl_error($c); curl_close($c);
    echo "### $u\nstatus ", $i['http_code'], ' ip ', $i['primary_ip'] ?? '', $e ? "  error: $e" : '', "\n";
    if ($r) { $hs = substr($r, 0, $i['header_size']); foreach (explode("\n", $hs) as $l) if (preg_match('/^(location|server|x-powered-by|cf-ray|platform):/i', trim($l))) echo trim($l), "\n";
      if (preg_match('/<title>(.*?)<\/title>/is', $r, $m)) echo 'title: ', trim(substr($m[1], 0, 120)), "\n"; }
    foreach (($i['certinfo'] ?? []) as $k => $ci) { if ($k > 0) break; echo 'cert subject: ', $ci['Subject'] ?? '', "\ncert issuer: ", $ci['Issuer'] ?? '', "\ncert expires: ", $ci['Expire date'] ?? '', "\ncert names: ", substr($ci['X509v3 Subject Alternative Name'] ?? '', 0, 200), "\n"; } }
  exit; }
if ($a === 'host') {
  $dom = dirname(dirname(__DIR__)); echo "domains folder: ", basename(dirname($dom)), '/', basename($dom), "\n";
  foreach ((array) @scandir($dom) as $d) if ($d !== '.' && $d !== '..' && is_dir("$dom/$d")) echo "  domain folder: $d\n";
  echo 'ertssam.com folder: ', is_dir("$dom/ertssam.com") ? 'yes' : 'no', "\n";
  if (is_dir("$dom/ertssam.com")) foreach ((array) @scandir("$dom/ertssam.com") as $d) if ($d !== '.' && $d !== '..') echo "  ertssam.com/$d\n";
  exit; }
if ($a === 'db') {
  require_once __DIR__ . '/config.php'; $db = getDB();
  foreach (['certificates','invoices','users','artworks','articles','art_places','orders'] as $t) { try { echo "$t rows: ", $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), "\n"; } catch (Throwable $e) {} }
  try { foreach ($db->query("SELECT status, COUNT(*) c FROM certificates GROUP BY status") as $r) echo "  certificates ", $r['status'], ': ', $r['c'], "\n"; } catch (Throwable $e) {}
  $cols = $db->query("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('char','varchar','text','mediumtext','longtext','tinytext','json')")->fetchAll(PDO::FETCH_NUM);
  foreach ($cols as [$t, $c]) { try { $s = $db->query("SELECT COUNT(*) FROM `$t` WHERE `$c` LIKE '%oweili%' OR `$c` LIKE '%أويلي%'"); $n = (int) $s->fetchColumn();
      if ($n) echo "mentions: $t.$c = $n\n"; } catch (Throwable $e) {} }
  exit; }
