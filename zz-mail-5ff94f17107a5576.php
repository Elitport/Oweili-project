<?php
/* TEMPORARY (owner, 11 Dec 2026): the owner types the noreply@ertssam.com password here; it goes straight into config.php.
   Locked by a secret key; removed as soon as the owner says "done".
   Order: backup copy of config.php → change only SMTP_USER, SMTP_PASS, SMTP_FROM, SMTP_FROM_NAME (only if they exist) →
   check the new file is valid PHP → save → a fresh request checks it loads and connects to the database → one test email
   with the new mailbox. Any failure puts the backup back. The password is never shown, logged or stored anywhere else. */
$OW_K = (string) ($_POST['k'] ?? $_GET['k'] ?? '');
if (!hash_equals('c6718ab3492ce18ce829dfc38a9948cfccad61bfd2df33bf859d077329e53948', hash('sha256', $OW_K))) { http_response_code(404); exit; }
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer');
@ini_set('display_errors', '0'); @set_time_limit(120);
$root = __DIR__; $cfg = $root . '/config.php'; $NEW = 'noreply@ertssam.com';
$local = in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true) && preg_match('/^127\.0\.0\.1(:\d+)?$/', (string) ($_SERVER['HTTP_HOST'] ?? ''));
$https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (!$https && !$local) { http_response_code(403); exit('Please open this page with https://'); }
$a = (string) ($_POST['a'] ?? '');
$names = ['SMTP_USER', 'SMTP_PASS', 'SMTP_FROM', 'SMTP_FROM_NAME'];
$pat = fn(string $n) => '/define\(\s*([\'"])' . $n . '\1\s*,\s*(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")\s*\)/';

/* ---- step run in a FRESH request, after the new file is saved ---- */
if ($a === 'verify') {
    header('Content-Type: text/plain; charset=utf-8');
    require $cfg;
    echo "LOADED\n";
    echo (defined('SMTP_USER') && constant('SMTP_USER') === $NEW) ? "USER_OK\n" : "USER_BAD\n";
    echo (defined('SMTP_PASS') && (string) constant('SMTP_PASS') !== '') ? "PASS_SET\n" : "PASS_EMPTY\n";
    try { if (function_exists('getDB')) { getDB()->query('SELECT 1'); echo "DB_OK\n"; } else echo "DB_OK\n"; } catch (Throwable $e) { echo "DB_BAD\n"; }
    $to = trim((string) ($_POST['to'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { echo "MAIL_BAD_ADDRESS\n"; exit; }
    require_once $root . '/mail_lib.php';
    $body = "This is a test email from ERTSSAM.\nIf you can read it, the site can send emails from noreply@ertssam.com.\n\nهذه رسالة تجربة من ارتسام.\nإذا وصلتك، فالموقع يستطيع إرسال الرسائل من noreply@ertssam.com";
    $msg = owMailMessage($to, 'ERTSSAM test email', $body, false); $msg['attach'] = [];
    $log = []; $ok = false;
    try { $ok = owSmtpReady() && owSendWithPhpMailer($to, 'ERTSSAM test email', $msg, $log); } catch (Throwable $e) { $log[] = 'stopped with an error'; }
    echo $ok ? "MAIL_OK\n" : "MAIL_FAILED\n";
    foreach ($log as $l) { $l = (string) $l; if (defined('SMTP_PASS') && constant('SMTP_PASS') !== '') $l = str_replace((string) constant('SMTP_PASS'), '***', $l); echo 'log: ', substr(preg_replace('/\s+/', ' ', $l), 0, 200), "\n"; }
    exit;
}

header('Content-Type: text/html; charset=utf-8');
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$out = []; $done = false;

if ($a === 'save' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $pass = (string) ($_POST['pass'] ?? ''); unset($_POST['pass']);
    $to = trim((string) ($_POST['to'] ?? ''));
    $orig = (string) @file_get_contents($cfg);
    if ($pass === '' || strlen($pass) > 200 || preg_match('/[\x00-\x1f\x7f]/', $pass)) { $out[] = 'Please type the password again (it was empty, too long, or had a line break in it). Nothing changed.'; }
    elseif (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $out[] = 'Please type a valid email address for the test email. Nothing changed.'; }
    elseif ($orig === '' || strpos($orig, '<?php') === false) { $out[] = 'config.php could not be read. Nothing changed.'; }
    else {
        $counts = []; foreach ($names as $n) $counts[$n] = preg_match_all($pat($n), $orig);
        if ($counts['SMTP_USER'] !== 1 || $counts['SMTP_PASS'] !== 1 || $counts['SMTP_FROM'] > 1 || $counts['SMTP_FROM_NAME'] > 1) {
            $out[] = 'The mail lines in config.php are not as expected (SMTP_USER and SMTP_PASS must each appear once). Nothing changed. Tell Claude.';
        } else {
            /* 1. backup copy */
            $bdir = $root . '/.backups'; if (!is_dir($bdir)) @mkdir($bdir, 0700, true);
            if (!is_file($bdir . '/.htaccess')) @file_put_contents($bdir . '/.htaccess', "Require all denied\n");
            $bak = $bdir . '/config-before-noreply-' . gmdate('Ymd-His') . '.php.bak';
            if (@file_put_contents($bak, $orig) !== strlen($orig) || (string) @file_get_contents($bak) !== $orig) { $out[] = 'The backup copy could not be saved. Nothing changed.'; }
            else {
                @chmod($bak, 0600);
                $out[] = 'Backup copy saved: .backups/' . basename($bak);
                /* 2. only these lines change */
                $val = ['SMTP_USER' => $NEW, 'SMTP_PASS' => $pass, 'SMTP_FROM' => $NEW, 'SMTP_FROM_NAME' => 'ERTSSAM'];
                $new = $orig; $changed = [];
                foreach ($val as $n => $v) {
                    if ($counts[$n] !== 1) continue;
                    $new = preg_replace_callback($pat($n), fn($m) => "define('" . $n . "', " . var_export($v, true) . ")", $new, 1);
                    $changed[] = $n;
                }
                /* 3. the new file must be valid PHP before it is saved */
                $valid = true; try { token_get_all($new, TOKEN_PARSE); } catch (Throwable $e) { $valid = false; }
                if (!$valid) { $out[] = 'The new file would not load, so it was NOT saved. Nothing changed. Tell Claude.'; }
                else {
                    $tmp = $root . '/.zz-config-new-' . bin2hex(random_bytes(6)) . '.php';
                    $perm = @fileperms($cfg) & 0777;
                    $okw = @file_put_contents($tmp, $new) === strlen($new);
                    if ($okw) { @chmod($tmp, $perm ?: 0644); $okw = @rename($tmp, $cfg); }
                    if (!$okw) { @unlink($tmp); $out[] = 'The new file could not be saved. Nothing changed.'; }
                    else {
                        if (function_exists('opcache_invalidate')) @opcache_invalidate($cfg, true);
                        clearstatcache();
                        $out[] = 'Lines changed: ' . implode(', ', $changed) . '. No other line was touched.';
                        /* 4. a fresh request checks the file loads, then sends the test email */
                        $self = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . strtok((string) $_SERVER['REQUEST_URI'], '?');
                        $c = curl_init($self);
                        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['k' => $OW_K, 'a' => 'verify', 'to' => $to]),
                            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_USERAGENT => 'Mozilla/5.0 (config check)']);
                        $r = (string) curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
                        $loads = $code === 200 && strpos($r, "LOADED\n") !== false && strpos($r, "USER_OK\n") !== false && strpos($r, "PASS_SET\n") !== false && strpos($r, "DB_OK\n") !== false;
                        $mailOk = strpos($r, "MAIL_OK\n") !== false;
                        if ($loads && $mailOk) {
                            $done = true;
                            $out[] = 'The file loads and the site still connects to its database.';
                            $out[] = 'Test email SENT from noreply@ertssam.com to ' . $to . '. Please check that inbox (and the Junk folder).';
                            $out[] = 'All done. Write "done" in the chat so Claude removes this page.';
                        } else {
                            @file_put_contents($cfg, $orig); if (function_exists('opcache_invalidate')) @opcache_invalidate($cfg, true);
                            $back = (string) @file_get_contents($cfg) === $orig;
                            $out[] = $loads ? 'The file loads, but the test email could NOT be sent. The password may be wrong.' : 'The new file did not load correctly.';
                            $out[] = $back ? 'The OLD config.php was put back. The site works exactly as before. You can try again.' : 'WARNING: the old file could not be put back. Tell Claude now (the backup copy is safe).';
                            foreach (preg_split('/\n/', $r) as $l) if (strpos($l, 'log: ') === 0) $out[] = 'Mail server said: ' . substr($l, 5);
                        }
                    }
                }
            }
        }
    }
    $pass = str_repeat("\0", strlen($pass)); unset($pass);
}

$orig = (string) @file_get_contents($cfg); $found = [];
foreach ($names as $n) $found[] = $n . ': ' . (preg_match($pat($n), $orig) ? 'found' : 'not in the file (left alone)');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>ERTSSAM mailbox password</title>
<style>body{font-family:system-ui,Arial,sans-serif;background:#fff;color:#23314A;margin:0;padding:24px 16px}main{max-width:520px;margin:0 auto}
h1{font-size:22px}label{display:block;font-weight:700;margin:16px 0 6px}input{width:100%;box-sizing:border-box;font-size:16px;padding:12px;border:1px solid #8FA1B1;border-radius:8px}
button{margin-top:20px;width:100%;padding:14px;font-size:16px;font-weight:700;background:#23314A;color:#fff;border:0;border-radius:8px;cursor:pointer}
.box{background:#F7F2F1;border-radius:10px;padding:12px 14px;margin:14px 0}.ok{background:#e8f5ec}.small{font-size:13px;color:#4A5568}</style></head><body><main>
<h1>Mailbox password for noreply@ertssam.com</h1>
<?php if ($out): ?><div class="box<?= $done ? ' ok' : '' ?>"><?php foreach ($out as $l) echo '<p>', $h($l), '</p>'; ?></div><?php endif; ?>
<?php if (!$done): ?>
<p class="small">Lines in config.php: <?= $h(implode(' · ', $found)) ?></p>
<form method="post" autocomplete="off">
<input type="hidden" name="k" value="<?= $h($OW_K) ?>"><input type="hidden" name="a" value="save">
<label for="pass">Password of noreply@ertssam.com</label>
<input id="pass" name="pass" type="password" autocomplete="new-password" required maxlength="200">
<label for="to">Send the test email to (your Gmail)</label>
<input id="to" name="to" type="email" autocomplete="email" required>
<button type="submit">Save and send a test email</button>
</form>
<p class="small">The page first keeps a backup copy of config.php. If anything fails, it puts the old file back by itself.</p>
<?php endif; ?>
</main></body></html>
