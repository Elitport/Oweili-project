<?php
/* =====================================================================
 *  museum_doc.php — opens one museum's private file (owner, 11 Dec 2026):
 *    ?m=SIGNUP&d=reg      the registration (Commercial Register, or the
 *                         official letter or licence) sent at sign-up
 *    ?c=CHANGE&d=photo    a new photo the museum sent, waiting for approval
 *  The registration: only the owner (the admin) and the sub-admins the owner
 *  ticks ("Museum documents" in Owner settings and team). A waiting photo:
 *  only the owner. Everyone else, the museum itself included, gets 404.
 *  Never cached or indexed. Every opening is written to the activity log.
 *  (The National Address certificate and the museum photos open through
 *  id_doc.php, like the institutes'.)
 *  Tables: museum_signups, pending_changes, activity_log
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/museum_lib.php';
require_once __DIR__ . '/admin_shell.php';
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
$nf = function () { http_response_code(404); require __DIR__ . '/404.php'; exit; };
$d = (string) ($_GET['d'] ?? '');
if (!owMuseumSignupReady()) $nf();
$actor = owIsAdmin() ? ['type' => 'admin', 'id' => null] : ['type' => 'sub_admin', 'id' => (int) (currentUser()['id'] ?? 0)];
if ($d === 'reg') {
    $id = (int) ($_GET['m'] ?? 0);
    if ($id <= 0 || !owMuseumDocsAllowed()) $nf();
    $st = getDB()->prepare('SELECT reg_file FROM museum_signups WHERE id = :id'); $st->execute([':id' => $id]);
    $path = owInstDocPath((string) $st->fetchColumn());
    if ($path === '' || !is_file($path)) $nf();
    owLog('museum_doc_open', 'museum_signup', $id, 'reg', $actor);
    $pdf = str_ends_with($path, '.pdf');
    header('Content-Type: ' . ($pdf ? 'application/pdf' : 'image/jpeg'));
    header('Content-Disposition: inline; filename="museum-' . $id . '-registration' . ($pdf ? '.pdf' : '.jpg') . '"');
} elseif ($d === 'photo') {
    $cid = (int) ($_GET['c'] ?? 0);
    if ($cid <= 0 || !owIsAdmin()) $nf();
    $st = getDB()->prepare("SELECT data FROM pending_changes WHERE id = :id AND status = 'pending' AND target_type = 'profile'"); $st->execute([':id' => $cid]);
    $data = json_decode((string) $st->fetchColumn(), true) ?: [];
    $path = owMuseumPhotoPath((string) ($data['museum_place']['photo'] ?? ''));
    if ($path === '' || !is_file($path)) $nf();
    owLog('museum_doc_open', 'pending_change', $cid, 'photo', $actor);
    header('Content-Type: image/jpeg');
    header('Content-Disposition: inline; filename="museum-photo-' . $cid . '.jpg"');
} else $nf();
header('Content-Length: ' . filesize($path));
readfile($path);
