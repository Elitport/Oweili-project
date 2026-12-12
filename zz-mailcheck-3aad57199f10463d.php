<?php
/* TEMPORARY (owner, 12 Dec 2026): after the move, one test email from noreply@ertssam.com to contact@ertssam.com and to a fresh mail-tester.com address, then its score.
   Locked by a secret key; removed straight after. ?a=send (once) · ?a=score&id=test-... · ?a=dns (the published mail records, read only) */
if (!hash_equals('d78abfb425e6ae02367385ba623c44fadfacbcc1c668df99488d8747c13f1eeb', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
@set_time_limit(120);
$root = __DIR__; $a = (string) ($_GET['a'] ?? '');
$http = function (string $url): string { $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40, CURLOPT_USERAGENT => 'Mozilla/5.0 (site email check)']); $o = (string) curl_exec($c); curl_close($c); return $o; };
if ($a === 'send') {
    $done = $root . '/.logs/zz-moveday-mailtest-done';
    if (is_file($done)) { echo 'already run: ', trim((string) file_get_contents($done)), "\n"; exit; }
    $id = 'test-' . bin2hex(random_bytes(5));
    @file_put_contents($done, gmdate('c') . ' ' . $id);
    require_once $root . '/mail_lib.php';
    $body = "Hello,\n\nThank you for joining ERTSSAM, the home of real art. This is a short service email to check that our emails reach your inbox after our website moved.\n\nYou can visit us any time at https://ertssam.com\n\nمرحبا،\n\nشكرا لانضمامك إلى ارتسام، بيت الفن الأصيل. هذه رسالة خدمة قصيرة للتأكد من أن رسائلنا تصل إلى بريدك بعد نقل موقعنا.\n\nيمكنك زيارتنا في أي وقت على https://ertssam.com";
    foreach ([$id . '@srv1.mail-tester.com', 'contact@ertssam.com'] as $to) {
        $log = []; $ok = owSendMail($to, 'Welcome to ERTSSAM', $body, false, $log);
        echo 'to ', $to === 'contact@ertssam.com' ? $to : 'mail-tester', ': ', $ok ? 'sent' : 'NOT sent', "\n";
        foreach ($log as $l) echo '  ', is_string($l) ? preg_replace('/(pass\w*\s*[:=]\s*)\S+/i', '$1***', $l) : json_encode($l), "\n";
    }
    echo 'id: ', $id, "\n"; exit; }
if ($a === 'score') {
    $id = (string) ($_GET['id'] ?? ''); if (!preg_match('/^test-[a-z0-9]+$/i', $id)) { echo "bad id\n"; exit; }
    $raw = $http('https://www.mail-tester.com/' . $id);
    $t = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#si', ' ', $raw)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (preg_match('#(-?\d+(?:\.\d+)?)\s*/\s*10#', $t, $m)) echo 'score: ', $m[1], " / 10\n"; else echo "no score yet\n";
    foreach (['DKIM', 'SPF', 'DMARC', 'blocklist', 'listed', 'Spamhaus', 'SpamCop', 'reverse', 'too young', 'registered'] as $w)
        if (preg_match_all('#[^.!?]{0,140}' . preg_quote($w, '#') . '[^.!?]{0,160}#i', $t, $mm)) foreach (array_slice(array_unique($mm[0]), 0, 3) as $x) echo $w, ': ', trim($x), "\n";
    exit; }
if ($a === 'dns') {
    foreach (['ertssam.com' => DNS_TXT, '_dmarc.ertssam.com' => DNS_TXT, 'hostingermail-a._domainkey.ertssam.com' => DNS_TXT, 'hostingermail-b._domainkey.ertssam.com' => DNS_TXT, 'hostingermail-c._domainkey.ertssam.com' => DNS_TXT] as $h => $ty) {
        $r = @dns_get_record($h, $ty) ?: []; $txt = array_map(fn ($x) => implode('', $x['entries'] ?? [$x['txt'] ?? '']), $r);
        echo $h, ': ', $txt ? implode(' | ', array_map(fn ($s) => strlen($s) > 90 ? substr($s, 0, 60) . '… (' . strlen($s) . ' chars, sha1 ' . substr(sha1($s), 0, 10) . ')' : $s, $txt)) : '(none)', "\n"; }
    foreach (@dns_get_record('ertssam.com', DNS_MX) ?: [] as $m) echo 'MX: ', $m['target'], "\n";
    exit; }
http_response_code(404);
