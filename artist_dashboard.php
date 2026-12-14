<?php
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; if (isset($_GET['id']) && (int) $_GET['id'] !== (int) ($_SESSION['user_id'] ?? 0)) owPublicPage();   // the public profile only, never the artist's own panel
require_once __DIR__ . '/artwork_lib.php';
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/cert_lib.php';      // a deleted artwork's certificate is cancelled

/* ---------------------------------------------------------------------
 *  Check 1 — Session check.
 *  A public profile (?id=N) can be viewed by anyone, logged in or not.
 *  Your own dashboard (no id) needs you to be logged in.
 * ------------------------------------------------------------------- */
$hasId = isset($_GET['id']) && (int) $_GET['id'] > 0;
if (!isLoggedIn() && !$hasId) {
    header('Location: login.php');
    exit;
}
$viewerId = isLoggedIn() ? (int) $_SESSION['user_id'] : 0;

/* Artwork types (shared list) */
$ART_TYPES = require __DIR__ . '/art_types.php';

/* Which profile are we viewing?
 *  - ?id=N  -> that user's profile
 *  - no id  -> the logged-in user's own profile
 */
$profileId = $hasId ? (int) $_GET['id'] : $viewerId;
$isSelf    = $viewerId === $profileId;

/* This is the artist dashboard. Any non-artist landing on their OWN dashboard
   is redirected to the correct one for their role. (Viewing another artist's
   public profile by ?id is still allowed — private data stays owner-only.) */
$viewer = currentUser();
if ($isSelf && $viewer && ($viewer['role'] ?? '') !== 'artist') {
    header('Location: ' . dashboardUrl($viewer['role'] ?? ''));
    exit;
}
/* One home for the artist (owner, 11 Nov 2026): My Studio. The old dashboard address goes there;
   ?saved=1 (after Edit Profile) shows its "saved" message there. */
if (!$hasId && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: artist_studio.php' . (isset($_GET['saved']) ? '?done=saved' : ''), true, 301);
    exit;
}
/* This page is now only the public profile, also for the artist looking at their own page
   ("My public page" in My Studio): the same as visitors see. Editing, deleting, drafts and
   the money figures are in My Studio. */
$isOwner = false;

/* ---------------------------------------------------------------------
 *  POST handlers (owner-only, CSRF-protected). PRG pattern.
 * ------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $artId  = (int) ($_POST['artwork_id'] ?? 0);
    /* Signed out in the meantime: sign in again, then come back here */
    if (!isLoggedIn()) { header('Location: login.php?next=' . rawurlencode('artist_studio.php')); exit; }
    /* An old or expired form: say so clearly (and keep a record) instead of a bare error page */
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        owLog('artwork_delete_fail', 'artwork', $artId ?: null, 'expired form', ['type' => 'artist', 'id' => $viewerId]);
        $_SESSION['dash_msg'] = 'expired';
        header('Location: artist_studio.php');
        exit;
    }

    /* ---- Delete an artwork (must own it — verified on backend) ---- */
    if ($action === 'delete') {
        $stmt = getDB()->prepare('SELECT image_url, title_en FROM artworks WHERE id = :id AND artist_id = :uid LIMIT 1');
        $stmt->execute([':id' => $artId, ':uid' => $viewerId]);
        $row = $stmt->fetch();
        $done = false;
        $stageFiles = $row ? array_map(fn($st) => (string) $st['photo_path'], owGetStages($artId)) : [];
        if ($row) {
            $del = getDB()->prepare('DELETE FROM artworks WHERE id = :id AND artist_id = :uid');
            $del->execute([':id' => $artId, ':uid' => $viewerId]);
            $done = $del->rowCount() === 1;
        }
        if ($done) {
            /* gone from the Gallery, the profile and the admin counts; tidy what pointed at it */
            foreach ($stageFiles as $sf) owDeleteStageFile($sf);   // the stage rows went with the artwork
            try { getDB()->prepare('DELETE FROM artwork_stages WHERE artwork_id = :id')->execute([':id' => $artId]); } catch (Throwable $e) {}
            try { getDB()->prepare('DELETE FROM favorites WHERE artwork_id = :id')->execute([':id' => $artId]); } catch (Throwable $e) {}
            try { getDB()->prepare("UPDATE pending_changes SET status = 'replaced', decided_at = NOW() WHERE target_type = 'artwork' AND target_id = :id AND status = 'pending'")
                       ->execute([':id' => $artId]); } catch (Throwable $e) {}
            if (function_exists('owCancelCertificatesOfArtwork')) owCancelCertificatesOfArtwork($artId, 'Artwork deleted by the artist');
            owLog('artwork_delete', 'artwork', $artId, (string) $row['title_en'], ['type' => 'artist', 'id' => $viewerId]);
            $path = __DIR__ . '/' . ltrim((string) $row['image_url'], '/');
            if ($row['image_url'] && strpos($row['image_url'], 'uploads/artworks/') === 0 && is_file($path)) @unlink($path);
            $_SESSION['dash_msg'] = 'deleted';
        } else {
            owLog('artwork_delete_fail', 'artwork', $artId ?: null, $row ? 'not removed' : 'not found or not yours', ['type' => 'artist', 'id' => $viewerId]);
            $_SESSION['dash_msg'] = 'not_deleted';
        }
        header('Location: artist_studio.php');
        exit;
    }
    header('Location: artist_studio.php');
    exit;
}

/* ---------------------------------------------------------------------
 *  Load profile + artworks.
 * ------------------------------------------------------------------- */
$stmt = getDB()->prepare('SELECT u.*, ' . owArtistNameSql('u') . ' FROM users u WHERE u.id = :id LIMIT 1');
$stmt->execute([':id' => $profileId]);
$artist = $stmt->fetch();

/* Visitors can only see real, active artist profiles (not collectors, admins or banned accounts). */
/* A new artist's profile stays hidden until the admin approves the account. */
if ($artist && !$isSelf && (($artist['role'] ?? '') !== 'artist' || !empty($artist['is_banned']) || (int) ($artist['is_approved'] ?? 0) !== 1 || owIsTestUser((int) $artist['id']))) {   // TEST accounts: only they see their page (13 Dec 2026)
    $artist = null;
}
if (!$artist) {
    // If the logged-in user's own record is missing, the session is stale -> login.
    if ($isSelf) {
        header('Location: login.php');
        exit;
    }
    http_response_code(404);
    $artist = null;
}

$artworks = [];
$soldCount = 0;
if ($artist) {
    // Unfinished drafts are listed separately (owner only); visitors only see approved work.
    $stmt = getDB()->prepare('SELECT * FROM artworks WHERE artist_id = :id' . owNotDraftSql()
        . ($isOwner ? '' : ' AND is_approved = 1') . ' ORDER BY created_at DESC');
    $stmt->execute([':id' => $profileId]);
    $artworks = $stmt->fetchAll();
    foreach ($artworks as $a) {
        if ($a['status'] === 'sold') $soldCount++;
    }
}

/* Creation Journey for each artwork shown (stage photos + colors) */
$artStages = owGetStagesFor(array_column($artworks, 'id'));
$artColors = owGetColorsFor(array_column($artworks, 'id'));

$memberSince = $artist && !empty($artist['created_at']) ? date('Y', strtotime($artist['created_at'])) : 'N/A';
$totalCount  = count($artworks);

/* "Articles by this artist" (owner, 16 Nov 2026): only their published articles; no section when there are none */
$byArts = [];
if ($artist) {
    try {
        require_once __DIR__ . '/article_lib.php';
        if (owArticlesReady()) {
            $stmt = getDB()->prepare('SELECT a.slug, a.type, a.title_en, a.title_ar, a.published_at FROM articles a
                                      WHERE a.author_user_id = :id AND ' . owArticlePublicSql('a') . ' ORDER BY a.published_at DESC, a.id DESC LIMIT 24');
            $stmt->execute([':id' => $profileId]);
            $byArts = $stmt->fetchAll();
        }
    } catch (Throwable $e) { error_log('artist articles: ' . $e->getMessage()); $byArts = []; }
}

/* helpers for optional social columns (may not exist in older schemas) */
$ig  = $artist['instagram'] ?? '';
$tw  = $artist['twitter']   ?? '';
$web = $artist['website']   ?? '';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; owHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php';
$seoImg = '';
foreach ($artworks as $sa) { if ((int) $sa['is_approved'] === 1 && ($si = owImgSrc((string) $sa['image_url'])) !== '') { $seoImg = owImgSized($si, 800); break; } }
if ($seoImg === '' && $artist && ($pp = owImgSrc((string) ($artist['profile_picture'] ?? ''))) !== '') $seoImg = $pp;
owSeo($artist ? ['en' => $artist['artist_en'] . ', artist on ERTSSAM', 'ar' => $artist['artist_ar'] . '، فنان في ارتسام',
                 'desc_en' => trim(mb_substr((string) ($artist['bio_en'] ?: 'Original works, made by hand'), 0, 150)),
                 'desc_ar' => trim(mb_substr((string) ($artist['bio_ar'] ?: 'أعمال أصلية مصنوعة باليد'), 0, 150)),
                 'image' => $seoImg, 'path' => 'artist_dashboard.php?id=' . (int) $profileId, 'type' => 'profile', 'noindex' => !$hasId]
              : ['en' => 'Artist not found', 'ar' => 'الفنان غير موجود', 'path' => 'marketplace.php', 'noindex' => true]); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= owAsset('assets/css/ertssam.css') ?>">
<style>
/* Artist dashboard / public profile — layout only; cards, buttons, stats, tables,
   artwork cards and stage squares come from ertssam.css (role color: artist pink) */
.page{position:relative;z-index:10;}
.p-styles{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0;}.p-styles .type-pill{text-decoration:none;}
.aw-reason{font-size:var(--fs-caption);color:var(--color-dark);background:var(--color-tint-pink);border:1px solid rgba(var(--rgb-primary),.3);border-radius:var(--radius-input);padding:6px 10px;margin:6px 0 0;}
.section-title{font-size:var(--fs-subtitle);font-weight:700;color:var(--color-dark);margin:var(--space-xl) 0 var(--space-sm);}
.section-title:first-child{margin-top:0;}
/* PROFILE HEADER */
.profile-head{display:flex;gap:var(--space-lg);align-items:center;padding:var(--space-lg);}
.avatar{width:120px;height:120px;border-radius:50%;object-fit:cover;flex-shrink:0;border:3px solid var(--color-bg);box-shadow:var(--shadow-card);background:var(--color-artist);display:flex;align-items:center;justify-content:center;color:var(--color-on-primary);font-size:42px;font-weight:700;}
.profile-info{flex:1;min-width:0;}
.profile-info h1{font-size:var(--fs-section);margin:0 0 4px;}
.profile-info .name-ar{font-size:var(--fs-subtitle);color:var(--color-body);margin-bottom:var(--space-xs);}
.profile-info .city{font-size:15px;font-weight:600;color:var(--color-dark);margin-bottom:var(--space-xs);display:flex;align-items:center;gap:6px;}
.profile-info .bio,.profile-info .bio-ar{max-width:640px;margin:0 0 var(--space-xs);}
.stats-row{display:flex;flex-wrap:wrap;gap:var(--space-lg);margin-top:var(--space-sm);}
.stat .num{font-size:var(--fs-card);font-weight:700;color:var(--color-dark);}
.stat .lbl{font-size:var(--fs-label);font-weight:600;color:var(--color-body);}
.head-actions{display:flex;flex-direction:column;gap:var(--space-sm);align-items:flex-end;flex-shrink:0;}
[dir="rtl"] .head-actions{align-items:flex-start;}
.fw-form{display:flex;flex-direction:column;gap:6px;align-items:inherit;margin:0;}.fw-btn{min-width:140px;}.fw-note{font-size:var(--fs-caption);color:var(--color-body);max-width:220px;}
.socials{display:flex;gap:var(--space-xs);}
.socials a{width:40px;height:40px;border-radius:var(--radius-btn);display:flex;align-items:center;justify-content:center;border:1px solid var(--color-border-strong);color:var(--color-dark);transition:background var(--ease),color var(--ease);}
.socials a:hover{background:var(--color-dark);color:var(--color-on-dark);}
.socials svg{width:16px;height:16px;fill:currentColor;}
/* ARTWORKS — 4 columns desktop, 2 tablet, 1 phone */
.art-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:var(--space-md);}
.aw-review{background:var(--color-dark);color:var(--color-on-dark);border-color:var(--color-dark);}
.art-actions{display:flex;gap:var(--space-xs);margin-top:var(--space-sm);}
.art-actions > *{flex:1;}
.art-actions form{margin:0;display:flex;}
.art-actions form .btn{flex:1;}
.aw-body .stages{margin-top:var(--space-xs);}
.aw-body .stages-strip{--stage-size:56px;}
.journey-toggle{margin-top:var(--space-xs);}
.journey-toggle summary{cursor:pointer;font-size:var(--fs-label);font-weight:700;color:var(--color-accent);padding:6px 0;list-style:none;}
.journey-toggle summary::-webkit-details-marker{display:none;}
.journey-toggle summary::after{content:' +';}
.journey-toggle[open] summary::after{content:' −';}
.journey-toggle summary:hover{text-decoration:underline;}
.journey-toggle summary:focus-visible{outline:2px solid var(--color-accent);outline-offset:2px;border-radius:4px;}
.journey-toggle .pj{margin-top:6px;}
/* NEW ARTWORK + DRAFTS */
.start-card{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:var(--space-sm);}
.start-card p{max-width:560px;margin:0;}
.draft-list{display:grid;gap:var(--space-sm);}
.draft{display:flex;align-items:center;gap:var(--space-md);flex-wrap:wrap;}
.draft-info{flex:1;min-width:220px;}
.draft-title{font-size:var(--fs-body);font-weight:700;color:var(--color-dark);margin-bottom:var(--space-xs);}
.draft .stages{--stage-size:64px;}
.draft .art-actions{margin-top:0;flex-shrink:0;}
/* FINANCIAL REPORT */
.fin-price{font-weight:700;white-space:nowrap;}
.art-title-ar{font-size:var(--fs-caption);color:var(--color-body);}
.fin-empty{text-align:center;color:var(--color-body);padding:var(--space-md);}
@media(max-width:1024px){.art-grid{grid-template-columns:repeat(2,1fr);}}
@media(max-width:768px){.profile-head{flex-direction:column;text-align:center;padding:var(--space-md);}.head-actions{align-items:center;}[dir="rtl"] .head-actions{align-items:center;}.stats-row{justify-content:center;}.art-grid{gap:var(--space-sm);}}
@media(max-width:480px){.art-grid{grid-template-columns:1fr;}.draft .art-actions{width:100%;}}
.by-arts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:var(--space-sm);margin-bottom:var(--space-lg);}
.by-art{display:flex;flex-direction:column;gap:6px;text-decoration:none;color:inherit;padding:var(--space-md);}
.by-type{font-size:var(--fs-caption);font-weight:700;color:var(--color-body);}
.by-title{font-size:16px;font-weight:700;color:var(--color-dark);line-height:1.4;}
.by-date{font-size:var(--fs-caption);color:var(--color-body);}
@media (max-width:900px){.by-arts{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media (max-width:560px){.by-arts{grid-template-columns:1fr;}}
.self-note{margin:0 0 var(--space-sm);padding:12px 18px;border-radius:var(--radius-card);border:1px solid var(--studio-glass-edge);background:var(--studio-glass);
  -webkit-backdrop-filter:blur(14px) saturate(1.15);backdrop-filter:blur(14px) saturate(1.15);color:var(--color-dark);font-size:15px;line-height:1.5;}
.self-note a{color:var(--color-dark);font-weight:700;text-decoration:underline;}
@supports not ((-webkit-backdrop-filter:blur(1px)) or (backdrop-filter:blur(1px))){.self-note{background:var(--color-surface);}}
</style>
<link rel="stylesheet" href="<?= owAsset('assets/css/proof.css') ?>">
</head>
<body>
<?php require_once __DIR__ . '/studio_lib.php'; echo owStudioBackdrop('easels-class');   /* the classroom with easels, one of our approved photos (owner, 13 Nov 2026) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>

<!-- NAV (shared brand navbar) -->
<?php include __DIR__ . "/nav.php"; ?>

<div class="page dash role-artist dash-wrap" id="pg">
<?php if (!$artist): ?>
  <div class="card empty-state">Artist not found</div>
<?php else: ?>

  <?php if ($isSelf): /* on a frosted card, easy to read over the photo (owner, 13 Nov 2026) */ ?><div class="self-note" role="status"><?= owBi('This is your public page, as visitors see it', 'هذه صفحتك العامة كما يراها الزوار') ?> <a href="artist_studio.php"><?= owBi('Back to My Studio', 'العودة إلى مرسمي') ?></a></div><?php endif; ?>
  <!-- SECTION 1: PROFILE HEADER -->
  <p class="section-title" id="t-profile-title">Artist Profile</p>
  <div class="card profile-head">
    <?php if (!empty($artist['profile_picture'])): ?>
      <img class="avatar" src="<?= e($artist['profile_picture']) ?>" alt="<?= e($artist['artist_en'] . ($artist['artist_ar'] !== $artist['artist_en'] ? ' · ' . $artist['artist_ar'] : '')) ?>">
    <?php else: ?>
      <div class="avatar"><?= e(mb_strtoupper(mb_substr($artist['artist_en'] ?: 'A', 0, 1))) ?></div>
    <?php endif; ?>

    <div class="profile-info">
      <h1><?= owBiName((string) $artist['artist_en'], (string) ($artist['artist_ar'] ?: $artist['artist_en'])) /* the page language only (owner, 11 Nov 2026) */ ?></h1>
      <?php if ((int) ($artist['is_verified_artist'] ?? 0) === 1): require_once __DIR__ . '/gallery_lib.php'; ?><div class="p-verified"><?= owVerifiedBadge() ?></div><?php endif; ?>
      <?php if (!empty($artist['city']) || !empty($artist['country'])): ?>
        <div class="city">📍 <?= e(implode(', ', array_filter([(string) ($artist['city'] ?? ''), (string) ($artist['country'] ?? '')]))) ?></div>
      <?php endif; ?>
      <?php $pStyles = array_filter(explode(',', (string) ($artist['art_styles'] ?? '')), fn($x) => isset($ART_TYPES[$x]) && (owMoreStylesOn() || !in_array($x, OW_MORE_STYLES, true)));   // the 15 hidden styles do not show (owner, 8 Nov 2026)
      if ($pStyles): ?>
        <div class="p-styles"><?php foreach ($pStyles as $ps): ?><a class="type-pill" href="explore.php#<?= e($ps) ?>"><?= owBi($ART_TYPES[$ps]['en'], $ART_TYPES[$ps]['ar']) ?></a><?php endforeach; ?></div>
      <?php endif; ?>
      <?php if (!empty($artist['bio_en'])): ?>
        <p class="bio"><?= e($artist['bio_en']) ?></p>
      <?php endif; ?>
      <?php if (!empty($artist['bio_ar'])): ?>
        <p class="bio-ar" dir="rtl"><?= e($artist['bio_ar']) ?></p>
      <?php endif; ?>

      <div class="stats-row">
        <div class="stat"><div class="num"><?= (int) $totalCount ?></div><div class="lbl" id="t-stat-total">Total Artworks</div></div>
        <div class="stat"><div class="num"><?= (int) $soldCount ?></div><div class="lbl" id="t-stat-sold">Artworks Sold</div></div>
        <div class="stat"><div class="num"><?= e($memberSince) ?></div><div class="lbl" id="t-stat-since">Member Since</div></div>
      </div>
    </div>

    <div class="head-actions">
      <?php /* Follow (owner, 24 Nov 2026): signed-in collectors only; the artist sees only how many follow, never who */
      if (!$isSelf && $viewer && ($viewer['role'] ?? '') === 'collector' && empty($viewer['is_banned'])):
        require_once __DIR__ . '/collector_lib.php';
        if (owFollowReady()): $fwOn = owIsFollowing((int) $viewer['id'], (int) $profileId); ?>
        <form method="post" action="follow.php" id="follow" class="fw-form"><?= csrfField() ?><input type="hidden" name="artist_id" value="<?= (int) $profileId ?>"><input type="hidden" name="do" value="<?= $fwOn ? 'unfollow' : 'follow' ?>">
          <button type="submit" class="btn <?= $fwOn ? 'btn-secondary' : 'btn-primary' ?> fw-btn" aria-pressed="<?= $fwOn ? 'true' : 'false' ?>"><?= $fwOn ? owBi('Following', 'تتابعه') : owBi('Follow', 'تابع') ?></button>
          <?php if ($fwOn): ?><span class="fw-note"><?= owBi('New works will show on your dashboard', 'ستظهر أعماله الجديدة في لوحتك') ?></span><?php endif; ?>
          <?php if (($_GET['fw'] ?? '') === 'expired'): ?><span class="fw-note" role="alert"><?= owBi('This page was open for a long time. Please press again', 'كانت الصفحة مفتوحة لوقت طويل. يرجى الضغط مرة أخرى') ?></span><?php endif; ?>
        </form>
      <?php endif; endif; ?>
      <?php if ($isOwner): ?>
        <a class="btn btn-primary" href="artist_studio.php"><?= owBi('My Studio', 'مرسمي') ?></a>
        <a class="btn btn-secondary" href="edit_profile.php" id="t-edit">Edit Profile</a>
      <?php endif; ?>
      <?php if ($ig || $tw || $web): ?>
      <div class="socials">
        <?php if ($ig): ?><a href="<?= e($ig) ?>" target="_blank" rel="noopener" aria-label="Instagram"><svg viewBox="0 0 24 24"><path d="M12 2.2c3.2 0 3.6 0 4.9.07 1.17.05 1.8.25 2.23.41.56.22.96.48 1.38.9.42.42.68.82.9 1.38.16.42.36 1.06.41 2.23.06 1.27.07 1.65.07 4.86s0 3.6-.07 4.86c-.05 1.17-.25 1.8-.41 2.23a3.7 3.7 0 0 1-.9 1.38c-.42.42-.82.68-1.38.9-.42.16-1.06.36-2.23.41-1.27.06-1.65.07-4.86.07s-3.6 0-4.86-.07c-1.17-.05-1.8-.25-2.23-.41a3.7 3.7 0 0 1-1.38-.9 3.7 3.7 0 0 1-.9-1.38c-.16-.42-.36-1.06-.41-2.23C2.2 15.6 2.2 15.2 2.2 12s0-3.6.07-4.86c.05-1.17.25-1.8.41-2.23.22-.56.48-.96.9-1.38.42-.42.82-.68 1.38-.9.42-.16 1.06-.36 2.23-.41C8.4 2.2 8.8 2.2 12 2.2zm0 3.13A6.67 6.67 0 1 0 18.67 12 6.67 6.67 0 0 0 12 5.33zm0 11A4.33 4.33 0 1 1 16.33 12 4.33 4.33 0 0 1 12 16.33zm6.93-11.2a1.56 1.56 0 1 1-1.56-1.55 1.56 1.56 0 0 1 1.56 1.55z"/></svg></a><?php endif; ?>
        <?php if ($tw): ?><a href="<?= e($tw) ?>" target="_blank" rel="noopener" aria-label="Twitter/X"><svg viewBox="0 0 24 24"><path d="M18.9 2H22l-7.5 8.6L23 22h-6.9l-5.4-7-6.2 7H1.4l8-9.2L1 2h7l4.9 6.5L18.9 2zm-2.4 18h1.9L7.6 4H5.6l10.9 16z"/></svg></a><?php endif; ?>
        <?php if ($web): ?><a href="<?= e($web) ?>" target="_blank" rel="noopener" aria-label="Website"><svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm6.9 6h-2.8a15.7 15.7 0 0 0-1.2-3.1A8 8 0 0 1 18.9 8zM12 4a14 14 0 0 1 1.7 4h-3.4A14 14 0 0 1 12 4zM4.3 14a7.8 7.8 0 0 1 0-4h3.2a16.6 16.6 0 0 0 0 4zm.8 2h2.8a15.7 15.7 0 0 0 1.2 3.1A8 8 0 0 1 5.1 16zm2.8-8H5.1a8 8 0 0 1 4-3.1A15.7 15.7 0 0 0 7.9 8zM12 20a14 14 0 0 1-1.7-4h3.4A14 14 0 0 1 12 20zm2.1-6H9.9a14.7 14.7 0 0 1 0-4h4.2a14.7 14.7 0 0 1 0 4zm.8 5.1a15.7 15.7 0 0 0 1.2-3.1h2.8a8 8 0 0 1-4 3.1zm1.6-5.1a16.6 16.6 0 0 0 0-4h3.2a7.8 7.8 0 0 1 0 4z"/></svg></a><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- SECTION 2: ARTWORKS -->
  <p class="section-title" id="t-works-title">Artworks</p>
  <?php if ($totalCount === 0): ?>
    <div class="card empty-state" id="t-empty">No artworks yet. Start by uploading your first piece.</div>
  <?php else: ?>
    <div class="art-grid">
      <?php foreach ($artworks as $aw):
        $st = $aw['status']; // available | sold | auction
      ?>
      <article class="aw-card">
        <div class="aw-img">
          <?= owArtImgHtml(owImgSrc($aw['image_url']), $aw['title_en'] . ($aw['title_ar'] !== '' ? ' · ' . $aw['title_ar'] : ''), ($awNo = ($awNo ?? 0) + 1) <= 4) ?>
          <?php if ($isOwner && (int) $aw['is_approved'] === 0 && !empty($aw['rejected_at'])): ?>
          <span class="aw-status aw-review badge" data-status="rejected">Not approved</span>
          <?php elseif ($isOwner && (int) $aw['is_approved'] === 0): ?>
          <span class="aw-status aw-review badge" data-status="review">In review</span>
          <?php else: ?>
          <span class="aw-status badge" data-status="<?= e($st) ?>"><?= e(ucfirst($st)) ?></span>
          <?php endif; ?>
        </div>
        <div class="aw-body">
          <div class="aw-title"><?= owBi((string) ($aw['title_en'] ?: $aw['title_ar']), (string) ($aw['title_ar'] ?: $aw['title_en'])) ?></div>
          <?php $stg = $artStages[(int) $aw['id']] ?? [];
          if (owHasJourney($stg)): ?>
          <span class="human-badge"><?= owBi('✦ A Real Touch', '✦ لمسة حقيقية') ?></span>
          <?= owStagesHtml($stg, 'strip') ?>
          <details class="journey-toggle">
            <summary><?= owBi('See the creation journey', 'شاهد رحلة الإبداع') ?></summary>
            <?= owJourneyHtml($stg, $artColors[(int) $aw['id']] ?? [], (string) $aw['type'], $ART_TYPES) ?>
          </details>
          <?php endif; ?>
          <?php require_once __DIR__ . '/vat_lib.php'; ?>
          <div class="aw-price"><?= number_format(owGross((float) $aw['price'])) ?> <span class="sar">SAR</span><?= owVatTag() ?></div>
          <?php if ($isOwner && (int) $aw['is_approved'] === 0 && !empty($aw['rejected_at'])): ?>
          <p class="aw-reason"><?= owBi('Why: ', 'السبب: ') ?><?= e((string) ($aw['rejected_reason'] ?? '')) ?></p>
          <?php endif; ?>
          <?php if ($isOwner): ?>
          <div class="art-actions">
            <a class="btn btn-ghost btn-sm" href="edit_artwork.php?id=<?= (int) $aw['id'] ?>" data-t="edit">Edit</a>
            <form method="post" action="artist_dashboard.php?id=<?= (int) $profileId ?>"
                  onsubmit="return confirm(document.documentElement.dir === 'rtl' ? 'حذف هذا العمل؟ لا يمكن التراجع.' : 'Delete this artwork? This cannot be undone.');">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="artwork_id" value="<?= (int) $aw['id'] ?>">
              <button type="submit" class="btn btn-danger btn-sm" data-t="delete">Delete</button>
            </form>
          </div>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($byArts): $BYT = ['event' => ['Art Event', 'ملتقى فني'], 'art_education' => ['Art Education', 'تثقيف فني'], 'artist_spotlight' => ['Artist Spotlight', 'أضواء على فنان']]; ?>
  <!-- SECTION 3: ARTICLES BY THIS ARTIST (owner, 16 Nov 2026) -->
  <p class="section-title"><?= owBi('Articles by this artist', 'مقالات بقلم هذا الفنان') ?></p>
  <div class="by-arts">
    <?php foreach ($byArts as $ba): $bt = $BYT[$ba['type']] ?? ['Article', 'مقال']; [$bde, $bda] = owDateBi((string) $ba['published_at']); ?>
    <a class="card card-hover by-art" href="article.php?slug=<?= e(rawurlencode((string) $ba['slug'])) ?>">
      <span class="by-type"><?= owBi($bt[0], $bt[1]) ?></span>
      <span class="by-title"><?= owBi((string) ($ba['title_en'] ?: $ba['title_ar']), (string) ($ba['title_ar'] ?: $ba['title_en'])) ?></span>
      <span class="by-date"><?= owBi($bde, $bda) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php /* "Workshops by this artist" (owner, 25 Nov 2026): only while the switch "Artist workshops" is on, approved workshops only */
  $byWs = [];
  if ($artist) { try { require_once __DIR__ . '/workshop_lib.php'; if (owWsOn()) $byWs = owWsPublicList((int) $profileId); } catch (Throwable $e) { $byWs = []; } }
  if ($byWs): require_once __DIR__ . '/article_lib.php'; ?>
  <p class="section-title"><?= owBi('Workshops by this artist', 'ورش يقدمها هذا الفنان') ?></p>
  <div class="by-arts">
    <?php foreach ($byWs as $bw): [$wde, $wda] = owDateRangeBi($bw['start_date'], $bw['end_date']); ?>
    <a class="card card-hover by-art" href="workshop.php?id=<?= (int) $bw['id'] ?>">
      <span class="by-type"><?= $bw['mode'] === 'online' ? owBi('Online workshop', 'ورشة عن بعد') : owBi('Workshop in ' . $bw['city'], 'ورشة في ' . $bw['city']) ?></span>
      <span class="by-title"><?= owBi((string) $bw['title_en'], (string) $bw['title_ar']) ?></span>
      <span class="by-date"><?= owBi($wde, $wda) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

<?php endif; ?>
</div>

<script>
const IS_OWNER = <?= $isOwner ? 'true' : 'false' ?>;

const T={
  en:{dir:'ltr',lb:'العربية',
    profileTitle:'Artist Profile',worksTitle:'Artworks',uploadTitle:'New Artwork',start:'Start New Artwork',startDesc:'Show the real journey of your work: photograph it at 25%, 50% and 100%. Your progress is saved after every step.',draftsTitle:'Drafts in progress',cardContinue:'Continue',review:'In review',
    statTotal:'Total Artworks',statSold:'Artworks Sold',statSince:'Member Since',
    finTitle:'Financial Report',finTotal:'Total Artworks',finSold:'Artworks Sold',finYear:'Your share this year, after ERTSSAM’s 15% (SAR)',finAll:'Your share all time, after ERTSSAM’s 15% (SAR)',
    finEmpty:'No sales yet. Your sold artworks will appear here.',finHArt:'Artwork',finHDate:'Sale Date',finHPrice:'Price',saved:'Profile updated successfully',
    edit:'Edit Profile',empty:'No artworks yet. Start by uploading your first piece.',
    abstract:'Abstract',landscape:'Landscape',portrait:'Portrait',other:'Other',
    cardEdit:'Edit',cardDelete:'Delete',rejected:'Not approved',
    available:'Available',sold:'Sold',auction:'Auction',sar:'SAR',
    nav:{community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
      sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',login:'Sign In',reg:'Join Free'}},
  ar:{dir:'rtl',lb:'English',
    profileTitle:'الملف الشخصي للفنان',worksTitle:'الأعمال الفنية',uploadTitle:'عمل فني جديد',start:'ابدأ عملا فنيا جديدا',startDesc:'اعرض الرحلة الحقيقية لعملك: صوّره عند 25% و50% و100%. يُحفظ تقدّمك بعد كل خطوة.',draftsTitle:'مسودات قيد العمل',cardContinue:'متابعة',review:'قيد المراجعة',
    statTotal:'إجمالي الأعمال',statSold:'الأعمال المباعة',statSince:'عضو منذ',
    finTitle:'التقرير المالي',finTotal:'إجمالي الأعمال',finSold:'الأعمال المباعة',finYear:'حصتك هذا العام بعد 15% لارتسام (ر.س)',finAll:'حصتك الإجمالية بعد 15% لارتسام (ر.س)',
    finEmpty:'لا توجد مبيعات بعد. ستظهر أعمالك المباعة هنا.',finHArt:'العمل الفني',finHDate:'تاريخ البيع',finHPrice:'السعر',saved:'تم تحديث الملف الشخصي بنجاح',
    edit:'تعديل الملف الشخصي',empty:'لا توجد أعمال بعد. ابدأ برفع عملك الأول.',
    abstract:'تجريدي',landscape:'طبيعي',portrait:'بورتريه',other:'أخرى',
    cardEdit:'تعديل',cardDelete:'حذف',rejected:'لم تتم الموافقة',
    available:'متاح',sold:'مباع',auction:'مزاد',sar:'ر.س',
    nav:{community:'المجتمع',marketplace:'المعرض',explore:'الأساليب الفنية',support:'الدعم',
      sp1:'تواصل معنا',sp2:'كيف يعمل الموقع',sp3:'شروط الاستخدام',login:'تسجيل الدخول',reg:'انضم مجانا'}}
};
let L='en';
function setTxt(id,v){const el=document.getElementById(id);if(el)el.textContent=v;}
function apply(l){
  const t=T[l];
  document.getElementById('html').lang=l;
  document.getElementById('html').setAttribute('dir',t.dir);
  document.documentElement.setAttribute('dir',t.dir);
  document.getElementById('topnav').setAttribute('dir',t.dir);
  document.getElementById('lb').textContent=t.lb;
  setTxt('t-profile-title',t.profileTitle);setTxt('t-works-title',t.worksTitle);setTxt('t-upload-title',t.uploadTitle);
  setTxt('t-stat-total',t.statTotal);setTxt('t-stat-sold',t.statSold);setTxt('t-stat-since',t.statSince);
  setTxt('t-fin-title',t.finTitle);setTxt('t-fin-total',t.finTotal);setTxt('t-fin-sold',t.finSold);
  setTxt('t-fin-year',t.finYear);setTxt('t-fin-all',t.finAll);setTxt('t-fin-empty',t.finEmpty);
  setTxt('t-fin-h-art',t.finHArt);setTxt('t-fin-h-date',t.finHDate);setTxt('t-fin-h-price',t.finHPrice);setTxt('t-saved',t.saved);
  setTxt('t-edit',t.edit);setTxt('t-empty',t.empty);
  setTxt('t-start',t.start);setTxt('t-start-desc',t.startDesc);setTxt('t-drafts-title',t.draftsTitle);
  document.querySelectorAll('[data-t="continue"]').forEach(el=>el.textContent=t.cardContinue);
  document.querySelectorAll('.badge').forEach(b=>{const s=b.dataset.status;if(t[s])b.textContent=t[s];});
  document.querySelectorAll('.sar').forEach(s=>s.textContent=t.sar);
  document.querySelectorAll('[data-t="edit"]').forEach(el=>el.textContent=t.cardEdit);
  document.querySelectorAll('[data-t="delete"]').forEach(el=>el.textContent=t.cardDelete);
  const n=t.nav;
  setTxt('nav-community-label',n.community);
  setTxt('nav-marketplace-label',n.marketplace);setTxt('nav-explore-label',n.explore);setTxt('nav-support-label',n.support);
  
  setTxt('dd-sp1',n.sp1);setTxt('dd-sp2',n.sp2);setTxt('dd-sp3',n.sp3);
  setTxt('n-login-t',n.login);setTxt('n-reg-t',n.reg);
}
function tgl(){L=L==='en'?'ar':'en';apply(L);try{localStorage.setItem('lang',L);}catch(e){}}
try{var _s=localStorage.getItem('lang');if(_s==='ar'||_s==='en')L=_s;}catch(e){}
apply(L);
const v=document.getElementById('vid');
if(v){{const on=()=>v.classList.add('on');if(v.readyState>=3)on();v.addEventListener('canplay',on,{once:true});v.addEventListener('playing',on,{once:true});}v.play().catch(()=>{});}
</script>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
