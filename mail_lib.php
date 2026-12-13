<?php
/* =====================================================================
 *  mail_lib.php — sends the site's emails (password reset, account
 *  verification, welcome) through the Hostinger mailbox.
 *
 *  owSendMail($to, $subject, $body, $isHtml = false, &$log = null)
 *    1. Talks to the mail server directly (SMTP) with the mailbox set in
 *       config.php: SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS and
 *       optionally SMTP_FROM / SMTP_FROM_NAME. Port 465 (SSL) and 587
 *       (STARTTLS) are both tried, so a blocked port does not stop mail.
 *    2. If that fails, tries the older sendEmail() from config.php.
 *    3. Last, PHP mail() from the same mailbox address.
 *  Every failure is written to the PHP error log with the server's reply
 *  (never the password). $log receives the same notes for the admin
 *  Email check (admin.php?mail_check=1).
 *  No secrets live in this file: they stay in config.php on the server.
 * ===================================================================== */

require_once __DIR__ . '/ow_paths.php';   // owContactEmail(): the one admin / contact address
require_once __DIR__ . '/test_lib.php';   // the owner's TEST accounts never get email (13 Dec 2026)

if (!function_exists('owMailSetting')) {
    function owMailSetting(string $name, string $default = ''): string {
        return defined($name) ? trim((string) constant($name)) : $default;
    }
}

/* The address emails come from. Hostinger only accepts mail "from" the
   mailbox that signs in, so that is the default. */
function owMailFrom(): string {
    $from = owMailSetting('SMTP_FROM', owMailSetting('SMTP_USER'));
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $host = preg_replace('/^www\./', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? OW_SITE_HOST)));
        $from = preg_match('/^[a-z0-9.-]+$/', $host) ? 'noreply@' . $host : OW_NOREPLY_EMAIL;
    }
    return $from;
}

/* True when config.php has a mailbox and a real password (not the sample). */
function owSmtpReady(): bool {
    $pass = owMailSetting('SMTP_PASS');
    return owMailSetting('SMTP_HOST') !== '' && owMailSetting('SMTP_USER') !== ''
        && $pass !== '' && !preg_match('/^(your[_ -]?(smtp[_ -]?|email[_ -]?)?pass(word)?|change[_ -]?me|x{3,}|\*+)$/i', $pass);
}

/* ---------------------------------------------------------------------
 *  Every email goes out the same, trusted way (owMailMessage):
 *   - From "ERTSSAM · ارتسام" <noreply@ertssam.com>, Reply-To contact@ertssam.com
 *   - two versions in one email (multipart/alternative): plain text AND HTML,
 *     made from whichever one the page wrote
 *   - the same footer: ERTSSAM, Elitport Company Ltd. · شركة إيليتبورت المحدودة, Saudi Arabia,
 *     contact@ertssam.com, ertssam.com (+ the commercial registration number
 *     once it is set in ow_paths.php / config.php)
 *   - a correct Date and a unique Message-ID on ertssam.com (the address in config.php)
 * ------------------------------------------------------------------- */
const OW_MAIL_FROM_NAME = 'ERTSSAM';   // plain letters, like "ElitCV" on elitcv.com (the site whose emails reach the inbox)

/* The footer, as plain text and as HTML */
function owMailFooter(string $unsub = ''): array {
    $site = OW_SITE_URL;
    $cr = owCompanyCr();
    $text = "--\r\nERTSSAM · ارتسام, the home of real art · بيت الفن الأصيل\r\n" . OW_COMPANY_NAME . ' · ' . OW_COMPANY_NAME_AR . ' · ' . OW_COMPANY_CITY . "\r\n"
          . owContactEmail() . ' · ' . $site . "\r\n" . ($cr !== '' ? 'Commercial Registration No. ' . $cr . "\r\n" : '')
          . ($unsub === '' ? "This is a service email from ERTSSAM. · هذه رسالة خدمة من ارتسام."
             : "You get this email because you chose to receive ERTSSAM news. Unsubscribe: " . $unsub . "\r\n"
             . "وصلتك هذه الرسالة لأنك اخترت استلام أخبار ارتسام. لإلغاء الاشتراك: " . $unsub);
    $h = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:16px auto 0;font-family:Arial,sans-serif">'
          . '<tr><td style="padding:16px 28px;border-top:1px solid #E2E8F0;font-size:12px;line-height:1.7;color:#4A5568;text-align:center">'
          . '<strong style="color:#23314A">ERTSSAM · ارتسام</strong>, the home of real art · بيت الفن الأصيل<br>'
          . $h(OW_COMPANY_NAME) . ' · <span dir="rtl">' . $h(OW_COMPANY_NAME_AR) . '</span> · ' . $h(OW_COMPANY_CITY) . '<br>'
          . '<a href="mailto:' . $h(owContactEmail()) . '" style="color:#23314A">' . $h(owContactEmail()) . '</a> · <a href="' . $site . '" style="color:#23314A">' . $h(OW_SITE_HOST) . '</a>'
          . ($cr !== '' ? '<br>Commercial Registration No. ' . $h($cr) : '')
          . ($unsub === '' ? '<br>This is a service email from ERTSSAM. · <span dir="rtl">هذه رسالة خدمة من ارتسام.</span>'
             : '<br>You get this email because you chose to receive ERTSSAM news. <a href="' . $h($unsub) . '" style="color:#23314A">Unsubscribe</a>'
             . '<br><span dir="rtl">وصلتك هذه الرسالة لأنك اخترت استلام أخبار ارتسام. <a href="' . $h($unsub) . '" style="color:#23314A">إلغاء الاشتراك</a></span>')
          . '</td></tr></table>';
    return [$text, $html];
}

/* Plain text → simple HTML (links clickable, Arabic lines right to left) */
function owMailTextToHtml(string $text): string {
    $h = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $out = '';
    foreach (preg_split("/(\r\n|\n){2,}/", trim($text)) as $para) {
        $lines = array_map(function ($l) use ($h) {
            $l = $h(rtrim($l));
            return preg_replace('#(https?://[^\s<]+)#', '<a href="$1" style="color:#23314A;word-break:break-all">$1</a>', $l);
        }, preg_split("/\r\n|\n/", $para));
        $rtl = preg_match('/\p{Arabic}/u', $para) && !preg_match('/[A-Za-z]{4,}/', preg_replace('#https?://\S+#', '', $para));
        $out .= '<p dir="' . ($rtl ? 'rtl' : 'ltr') . '" style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#23314A;text-align:' . ($rtl ? 'right' : 'left') . '">' . implode('<br>', $lines) . '</p>';
    }
    return owMailCard($out);
}

/* The ERTSSAM email card around any content (every email has the same look, owner 12 Dec 2026) */
function owMailCard(string $inner): string {
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"></head>'
         . '<body style="margin:0;padding:24px;background:#F4F6F8;font-family:Arial,sans-serif">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #E2E8F0;border-radius:16px">'
         . '<tr><td style="padding:24px 28px 10px"><div style="font-size:15px;font-weight:700;letter-spacing:.24em;color:#23314A">ERTSSAM · ارتسام</div></td></tr>'
         . '<tr><td style="padding:8px 28px 14px">' . $inner . '</td></tr></table></body></html>';
}

/* Order, booking, invoice and certificate numbers (O-2026-BBB222, B-2026-K2, OW-2026-00001,
   OW-2026-T000-K000) stay one left-to-right piece that never breaks, also inside Arabic
   sentences. Only the text between tags is touched, never a link address. */
function owMailLtrCodes(string $html): string {
    $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $skip = false;
    foreach ($parts as $i => $p) {
        if ($p === '') continue;
        if ($p[0] === '<') { if (preg_match('#^<(head|style|title)\b#i', $p)) $skip = true; elseif (preg_match('#^</(head|style|title)>#i', $p)) $skip = false; continue; }
        if ($skip) continue;
        $parts[$i] = preg_replace('/\b[A-Z]{1,3}-\d{4}-[A-Z0-9]{2,}(?:-[A-Z0-9]{2,})*\b/', '<span dir="ltr" style="white-space:nowrap;unicode-bidi:embed">$0</span>', $p);
    }
    return implode('', $parts);
}

/* HTML → plain text (keeps the words and the link addresses) */
function owMailHtmlToText(string $html): string {
    $t = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#is', '', $html);
    $t = preg_replace('#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2: $1', $t);
    $t = preg_replace('#<(br|/p|/div|/tr|/h\d|/li)[^>]*>#i', "\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace("/[ \t]+/", ' ', $t);
    $t = preg_replace("/\n\s*\n\s*\n+/", "\n\n", preg_replace("/ *\n */", "\n", $t));
    return str_replace("\n", "\r\n", trim($t));
}

/* Builds the full message (headers + both versions) once, for every way of sending. */
function owMailMessage(string $to, string $subject, string $body, bool $isHtml, array $opt = []): array {
    $unsub = (string) ($opt['unsub'] ?? '');
    $from     = owMailFrom();
    $fromName = defined('OWEILI_FROM_NAME') ? (string) OWEILI_FROM_NAME : OW_MAIL_FROM_NAME;
    $domain   = substr(strrchr($from, '@'), 1) ?: OW_SITE_HOST;
    $enc = fn(string $s) => preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    [$footText, $footHtml] = owMailFooter($unsub);
    if ($isHtml) { $html = stripos($body, '<body') === false ? owMailCard($body) : $body; $text = owMailHtmlToText($body); }
    else { $text = str_replace(["\r\n", "\n"], ["\n", "\r\n"], trim($body)); $html = owMailTextToHtml($body); }
    $text .= "\r\n\r\n" . $footText;
    $html = stripos($html, '</body>') !== false ? substr_replace($html, $footHtml, strripos($html, '</body>'), 0) : $html . $footHtml;
    $text = owMailLangLinks($to, $text); $html = owMailLangLinks($to, $html);   // Arabic readers: links open the site in Arabic
    $html = owMailLtrCodes($html);
    $boundary = 'ow_' . bin2hex(random_bytes(12));
    $part = fn(string $type, string $content) => '--' . $boundary . "\r\n"
        . 'Content-Type: ' . $type . '; charset=UTF-8' . "\r\n" . 'Content-Transfer-Encoding: quoted-printable' . "\r\n\r\n"
        . quoted_printable_encode(str_replace(["\r\n", "\n"], ["\n", "\r\n"], $content)) . "\r\n";
    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: ' . $enc($fromName) . ' <' . $from . '>',
        'Reply-To: ERTSSAM <' . owContactEmail() . '>',          // replies reach ERTSSAM's contact mailbox
        'Message-ID: <' . bin2hex(random_bytes(16)) . '.' . time() . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $extra = owMailListHeaders($unsub);
    foreach ($extra as $k => $v) $headers[] = $k . ': ' . $v;
    return [
        'from'    => $from,
        'subject' => $enc($subject),
        'headers' => $headers,
        'extra'   => $extra,
        'html'    => $html,
        'text'    => $text,
        'body'    => $part('text/plain', $text) . $part('text/html', $html) . '--' . $boundary . "--",
    ];
}

/* One SMTP conversation. Returns true when the server accepted the email. */
/* $loginOnly = true only signs in and signs out (used by config_setup.php to
   check the mailbox and password without sending anything). */
/* $pass: test a different password than the one in config.php (config_setup.php). */
function owSmtpSend(string $to, array $msg, string $host, int $port, array &$log, bool $loginOnly = false,
                    #[\SensitiveParameter] ?string $pass = null): bool {
    $secure = $port === 465 ? 'ssl://' : 'tcp://';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $fp = @stream_socket_client($secure . $host . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);   // 10s: never keep a visitor waiting long
    if (!$fp) { $log[] = "Could not connect to $host:$port ($errstr)"; return false; }
    stream_set_timeout($fp, 20);

    $read = function () use ($fp): string {
        $all = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $all .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;      // last line of the reply
        }
        return $all;
    };
    $cmd = function (string $c, array $okCodes, string $show = '') use ($fp, $read, &$log): bool {
        fwrite($fp, $c . "\r\n");
        $r = $read();
        $code = (int) substr($r, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            $log[] = ($show !== '' ? $show : strtok($c, ' ')) . ' → ' . trim($r ?: 'no answer');
            return false;
        }
        return true;
    };

    $hello = preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? OW_SITE_HOST)) ?: OW_SITE_HOST;
    $greet = $read();
    $ok = (int) substr($greet, 0, 3) === 220;
    if (!$ok) $log[] = "$host:$port greeting → " . trim($greet ?: 'no answer');
    $ok = $ok && $cmd('EHLO ' . $hello, [250]);
    if ($ok && $port !== 465) {
        $ok = $cmd('STARTTLS', [220]);
        if ($ok && !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $log[] = "$host:$port secure connection (STARTTLS) failed";
            $ok = false;
        }
        $ok = $ok && $cmd('EHLO ' . $hello, [250]);
    }
    $ok = $ok && $cmd('AUTH LOGIN', [334])
              && $cmd(base64_encode(owMailSetting('SMTP_USER')), [334], 'Mailbox name')
              && $cmd(base64_encode($pass ?? owMailSetting('SMTP_PASS')), [235], 'Password');
    if ($ok && $loginOnly) {
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        $log[] = "$host:$port: mailbox and password accepted";
        return true;
    }
    $ok = $ok && $cmd('MAIL FROM:<' . $msg['from'] . '>', [250])
              && $cmd('RCPT TO:<' . $to . '>', [250, 251])
              && $cmd('DATA', [354]);
    if ($ok) {
        $data = implode("\r\n", array_merge(['To: ' . $to, 'Subject: ' . $msg['subject']], $msg['headers']))
              . "\r\n\r\n" . preg_replace('/^\./m', '..', $msg['body']) . "\r\n.";   // a line that starts with "." is doubled (SMTP rule)
        $ok = $cmd($data, [250], 'Sending the message');
    }
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    if ($ok) $log[] = "Sent through $host:$port";
    return $ok;
}

/* Links in an email open the site in the reader's language: the account's saved
   language when the address belongs to an account, otherwise the language of the
   visitor who caused the email (a sign-up, a gift or a commission request).
   ERTSSAM's own address (admin alerts) is left as it is. Adds lang=ar only. */
function owMailReaderLang(string $to): string {
    require_once __DIR__ . '/lang_lib.php';
    if (strcasecmp($to, function_exists('owContactEmail') ? owContactEmail() : '') === 0) return 'en';   // ERTSSAM's own mailbox: English
    static $seen = [];
    $key = strtolower($to);
    $lang = $seen[$key] ?? null;
    if ($lang === null) try {
        if (function_exists('getDB') && function_exists('owHasColumn') && owHasColumn('users', 'preferred_lang')) {
            $st = getDB()->prepare('SELECT preferred_lang FROM users WHERE email = ? LIMIT 1');
            $st->execute([mb_strtolower(trim($to))]);
            $v = $st->fetchColumn();
            if ($v === 'ar' || $v === 'en') $lang = $v;
        }
    } catch (Throwable $e) { $lang = null; }
    if ($lang === null) $lang = owLang();
    $seen[$key] = $lang;
    return $lang;
}
function owMailLangLinks(string $to, string $body): string {
    if (strcasecmp($to, function_exists('owContactEmail') ? owContactEmail() : '') === 0) return $body;
    if (owMailReaderLang($to) !== 'ar') return $body;
    $hosts = implode('|', array_map(fn($x) => preg_quote($x, '#'), [OW_SITE_HOST]));   // our address (oweili.com freed, owner 12 Dec 2026)
    return preg_replace_callback('#https://(?:www\.)?(?:' . $hosts . ')(/[^\s"\'<>]*)?#', function ($m) {
        $u = $m[0];
        if (preg_match('#\.(jpe?g|png|webp|avif|gif|svg|css|js|pdf)(\?|$)#i', $u)) return $u;   // pictures and files stay as they are
        $tail = '';
        if (preg_match('#[.,;:!?)]+$#', $u, $t)) { $tail = $t[0]; $u = substr($u, 0, -strlen($tail)); }
        if (strpos($u, '&amp;') !== false || strpos($u, '?') !== false && preg_match('#&amp;#', $u)) {
            return (preg_match('/[?&](amp;)?lang=/', $u) ? $u : $u . (strpos($u, '?') === false ? '?' : '&amp;') . 'lang=ar') . $tail;
        }
        return owLangUrl($u, 'ar') . $tail;
    }, $body);
}

function owSendMail(string $to, string $subject, string $body, bool $isHtml = false, ?array &$log = null, array $opt = []): bool {
    $log = [];
    if (defined('OW_PREVIEW') && OW_PREVIEW) { $log[] = 'Preview: not sent'; return true; }   // the owner's Preview pages never send anything (27 Nov 2026)
    $to  = trim($to);
    if (owIsTestEmail($to)) { $log[] = 'TEST account: not sent'; return true; }   // the owner's TEST accounts never get email (13 Dec 2026)
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
        $log[] = 'Not a valid email address';
        return false;
    }
    $subject = owMailSubjectFor($to, $subject);   // one language per subject: the reader's (owner, 27 Nov 2026)
    $msg = owMailMessage($to, $subject, $body, $isHtml, $opt);
    $msg['attach'] = array_values(array_filter((array) ($opt['attach'] ?? []), fn($a) => is_array($a) && isset($a['name'], $a['data'])));   // PDFs (invoice, certificate; 27 Nov 2026). Only PHPMailer sends them

    /* 0. PHPMailer, exactly like elitcv.com (smtp.hostinger.com, SSL, port 465) */
    if (owSmtpReady() && owSendWithPhpMailer($to, $subject, $msg, $log)) return true;

    /* 1. Our own SMTP sender, with the mailbox from config.php (if PHPMailer could not send) */
    if (owSmtpReady()) {
        $host  = owMailSetting('SMTP_HOST');
        $first = (int) owMailSetting('SMTP_PORT', '465') ?: 465;
        foreach (array_unique([$first, $first === 465 ? 587 : 465]) as $port) {
            if (owSmtpSend($to, $msg, $host, $port, $log)) return true;
        }
    } else {
        $log[] = 'SMTP settings are missing in config.php (SMTP_HOST, SMTP_USER, SMTP_PASS)';
    }

    /* 2. The older sender in config.php, if there is one */
    if (function_exists('sendEmail')) {
        try {
            if (sendEmail($to, $subject, $msg['html'], true)) { $log[] = 'Sent by sendEmail() in config.php'; return true; }
            $log[] = 'sendEmail() in config.php also failed';
        } catch (Throwable $e) { $log[] = 'sendEmail() in config.php stopped with an error'; }
    }

    /* 3. PHP mail(), from the same mailbox */
    if (function_exists('mail')
        && @mail($to, $msg['subject'], $msg['body'], implode("\r\n", $msg['headers']), '-f' . $msg['from'])) {
        $log[] = 'Handed to PHP mail() (delivery not guaranteed)';
        return true;
    }
    $log[] = 'PHP mail() failed too';
    error_log('ERTSSAM mail to ' . $to . ' failed: ' . implode(' | ', $log));
    return false;
}


/* ---------------------------------------------------------------------
 *  PHPMailer 7.0.2 (lib/PHPMailer, the same library and version as
 *  elitcv.com, copied from the EliteCV2 project; MIT-style licence in
 *  lib/PHPMailer/LICENSE). Same settings as elitcv.com's mailer.php:
 *  smtp.hostinger.com, SMTPAuth, SSL on port 465, UTF-8, HTML body.
 *  ERTSSAM adds a plain-text version (AltBody), the company footer and
 *  the Reply-To contact@ertssam.com.
 * ------------------------------------------------------------------- */
function owSendWithPhpMailer(string $to, string $subject, array $msg, array &$log): bool {
    $dir = __DIR__ . '/lib/PHPMailer/';
    if (!is_file($dir . 'PHPMailer.php')) return false;
    require_once $dir . 'Exception.php';
    require_once $dir . 'PHPMailer.php';
    require_once $dir . 'SMTP.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = owMailSetting('SMTP_HOST', 'smtp.hostinger.com');
        $mail->SMTPAuth   = true;
        $mail->Username   = owMailSetting('SMTP_USER');
        $mail->Password   = owMailSetting('SMTP_PASS');
        $port             = (int) owMailSetting('SMTP_PORT', '465') ?: 465;
        $mail->Port       = $port;
        $mail->SMTPSecure = $port === 465 ? 'ssl' : 'tls';
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 10;
        $mail->setFrom(owMailFrom(), defined('OWEILI_FROM_NAME') ? (string) OWEILI_FROM_NAME : OW_MAIL_FROM_NAME);
        $mail->addReplyTo(owContactEmail(), 'ERTSSAM');
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $msg['html'];
        $mail->AltBody = $msg['text'];
        foreach ($msg['extra'] ?? [] as $k => $v) $mail->addCustomHeader($k, $v);   // List-Unsubscribe (news only)
        foreach ($msg['attach'] ?? [] as $a) $mail->addStringAttachment((string) $a['data'], basename((string) $a['name']), 'base64', (string) ($a['type'] ?? 'application/pdf'));
        $mail->send();
        $log[] = 'Sent with PHPMailer through ' . $mail->Host . ':' . $port;
        return true;
    } catch (\Throwable $e) {
        $log[] = 'PHPMailer could not send: ' . $mail->ErrorInfo;
        error_log('ERTSSAM PHPMailer to ' . $to . ' failed: ' . $mail->ErrorInfo);
        return false;
    }
}


/* ---------------------------------------------------------------------
 *  One language per subject (owner, 27 Nov 2026): a subject written as
 *  "English · العربية" (sometimes with a title or a number after it, such as
 *  "… · …: Title" or "… · … (C-2026-…)") is sent in the reader's language
 *  only. A subject without that shape is sent as it is.
 * ------------------------------------------------------------------- */
function owMailSubjectFor(string $to, string $subject): string {
    $parts = explode(' · ', $subject);
    if (count($parts) < 2) return $subject;
    for ($i = 1; $i < count($parts); $i++) {
        $en = implode(' · ', array_slice($parts, 0, $i));
        $ar = implode(' · ', array_slice($parts, $i));
        if (preg_match('/\p{Arabic}/u', $en) || !preg_match('/^\s*\p{Arabic}/u', $ar)) continue;
        $tail = '';   // a title or reference written after the Arabic words belongs to both languages
        if (preg_match('/(:\s|\s\()(?!.*\p{Arabic}).*$/u', $ar, $m, PREG_OFFSET_CAPTURE)) $tail = substr($ar, $m[0][1]);
        return owMailReaderLang($to) === 'ar' ? trim($ar) : trim($en) . $tail;
    }
    return $subject;
}

/* The two standard hidden headers of a news email (RFC 2369 and RFC 8058):
   mail apps show their own "Unsubscribe" button, which works in one click */
function owMailListHeaders(string $unsub): array {
    if ($unsub === '' || !preg_match('#^https://#', $unsub)) return [];
    return ['List-Unsubscribe' => '<' . $unsub . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'];
}
