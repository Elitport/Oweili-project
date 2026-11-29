<?php
/* =====================================================================
 *  bank_admin.php — the owner approves or refuses bank details for payouts
 *  (owner, 29 Nov 2026). POST only, from Admin → Waiting for approval.
 *  Owner only (sub-admins never see the full IBAN, so they never decide).
 *  Tables: bank_details, activity_log
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/bank_lib.php';
require_once __DIR__ . '/admin_shell.php';
owAdminGate();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !verifyCsrf($_POST['csrf_token'] ?? null)) { header('Location: admin.php#bank'); exit; }
$id = (int) ($_POST['id'] ?? 0); $do = (string) ($_POST['do'] ?? ''); $reason = trim((string) ($_POST['reason'] ?? ''));
if ($do === 'bank_refuse' && $reason === '') { $_SESSION['admin_err'] = 'Please write the reason · يرجى كتابة السبب'; header('Location: admin.php#bank'); exit; }
$ok = in_array($do, ['bank_approve', 'bank_refuse'], true) && owBankDecide($id, $do === 'bank_approve', $reason, owAdminActor());
header('Location: admin.php' . ($ok ? '?ok=1' : '') . '#bank'); exit;
