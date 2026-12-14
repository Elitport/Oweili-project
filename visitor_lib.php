<?php
/* =====================================================================
 *  visitor_lib.php — the ONE place that reads a visitor's address.
 *
 *  config.php's clientIp() believes the X-Forwarded-For header, which any
 *  visitor can fake, so rate limits could be dodged. On Hostinger the real
 *  visitor address is REMOTE_ADDR (checked on the live server, 3 Nov 2026:
 *  a faked X-Forwarded-For was ignored by REMOTE_ADDR, and X-Real-IP was
 *  equal to it). Every ERTSSAM rate limit, log code and sign-in record uses
 *  erVisitorIp() from this file. Never call clientIp() in new code.
 *
 *    erVisitorIp()          the real visitor address (never a header)
 *    erLoginBlocked()       too many wrong sign-ins from this address
 *    erLoginRecord()        writes one sign-in try (login_attempts)
 *    erLoginStart($uid)     signs in (config.php loginUser) and saves the
 *                           real address on the new session row
 *    erAdminGateBlocked()   too many wrong admin passwords (admin.php)
 *    erAdminGateRecord()    writes one admin password try
 *  Tables: login_attempts, sessions
 * ===================================================================== */

if (!function_exists('erVisitorIp')) {

function erVisitorIp(): string {
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? substr($ip, 0, 45) : '';
}

function erLoginMax(): int    { return defined('LOGIN_MAX_ATTEMPTS') ? (int) LOGIN_MAX_ATTEMPTS : 5; }
function erLoginWindow(): int { return defined('LOGIN_WINDOW_SECONDS') ? (int) LOGIN_WINDOW_SECONDS : 600; }

/* Wrong tries from this address in the window; $email = '' counts sign-in tries, a tag counts that tag only */
function erAttemptFails(?string $only = null, ?string $not = null): int {
    try {
        $sql = 'SELECT COUNT(*) FROM login_attempts WHERE ip_address = :ip AND success = 0
                AND created_at > (NOW() - INTERVAL :win SECOND)';
        if ($only !== null) $sql .= ' AND email = :only';
        if ($not !== null)  $sql .= ' AND email <> :not';
        $st = getDB()->prepare($sql);
        $st->bindValue(':ip', erVisitorIp());
        $st->bindValue(':win', erLoginWindow(), PDO::PARAM_INT);
        if ($only !== null) $st->bindValue(':only', $only);
        if ($not !== null)  $st->bindValue(':not', $not);
        $st->execute();
        return (int) $st->fetchColumn();
    } catch (Throwable $e) { error_log('visitor_lib: ' . $e->getMessage()); return 0; }
}

function erAttemptWrite(string $email, bool $ok): void {
    try {
        getDB()->prepare('INSERT INTO login_attempts (ip_address, email, success) VALUES (:ip, :e, :ok)')
               ->execute([':ip' => erVisitorIp(), ':e' => mb_substr($email, 0, 190), ':ok' => $ok ? 1 : 0]);
    } catch (Throwable $e) { error_log('visitor_lib: ' . $e->getMessage()); }
}

if (!defined('ER_ADMIN_GATE_TAG')) define('ER_ADMIN_GATE_TAG', '(admin.php password)');

function erLoginBlocked(): bool { return erAttemptFails(null, ER_ADMIN_GATE_TAG) >= erLoginMax(); }
function erLoginRecord(string $email, bool $ok): void { erAttemptWrite($email, $ok); }

function erLoginStart(int $userId): string {
    $token = loginUser($userId);
    try {
        getDB()->prepare('UPDATE sessions SET ip_address = :ip WHERE session_token = :t')
               ->execute([':ip' => erVisitorIp(), ':t' => $token]);
    } catch (Throwable $e) { error_log('visitor_lib: ' . $e->getMessage()); }
    return $token;
}

/* The admin password: 5 wrong tries in 10 minutes from one address, and also (security review, 15 Dec 2026)
   ER_ADMIN_SITE_MAX wrong tries in one hour from ALL addresses together, so guessing from many addresses stops too.
   While that whole-site lock is on, the owner waits up to an hour like everyone else. */
if (!defined('ER_ADMIN_SITE_MAX')) define('ER_ADMIN_SITE_MAX', 20);
function erAdminGateBlocked(): bool {
    if (erAttemptFails(ER_ADMIN_GATE_TAG) >= erLoginMax()) return true;
    try {
        $st = getDB()->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = :e AND success = 0 AND created_at > NOW() - INTERVAL 1 HOUR');
        $st->execute([':e' => ER_ADMIN_GATE_TAG]);
        return (int) $st->fetchColumn() >= ER_ADMIN_SITE_MAX;
    } catch (Throwable $e) { error_log('visitor_lib: ' . $e->getMessage()); return false; }
}
function erAdminGateRecord(bool $ok): void { erAttemptWrite(ER_ADMIN_GATE_TAG, $ok); }

}
