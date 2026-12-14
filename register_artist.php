<?php
require_once 'config.php';
require_once __DIR__ . '/studio_lib.php'; require_once __DIR__ . '/page_cache.php'; owPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/mail_lib.php';
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/identity_lib.php';   // identity check at sign-up (owner, 27 Nov 2026)

const AR_VIDEO_MAX = 50 * 1024 * 1024; // 50 MB
const AR_PORTFOLIO_MAX = 5;
const AR_PORTFOLIO_MIN = 3;   // 3 to 5 photos of past artworks (owner, 27 Nov 2026)

function validateVideoUpload(array $file): array {
    if (!isset($file['error']) || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK) return ['ok'=>false,'ext'=>''];
    if ($file['size'] <= 0 || $file['size'] > AR_VIDEO_MAX) return ['ok'=>false,'ext'=>''];
    if (!is_uploaded_file($file['tmp_name'])) return ['ok'=>false,'ext'=>''];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    // MP4, or MOV (what iPhones record)
    $types = ['mp4' => ['video/mp4', 'application/mp4'], 'mov' => ['video/quicktime', 'video/mp4', 'application/octet-stream']];
    if (!isset($types[$ext]) || !in_array($mime, $types[$ext], true)) return ['ok'=>false,'ext'=>''];
    return ['ok'=>true,'ext'=>$ext];
}

/* A size from the server settings ("8M", "512K", "1G") in bytes; 0 = no limit */
function arIniBytes(string $key): int {
    $v = trim((string) ini_get($key));
    if ($v === '' || $v === '-1') return 0;
    $n = (int) $v;
    return $n * ([ 'g' => 1073741824, 'm' => 1048576, 'k' => 1024 ][strtolower(substr($v, -1))] ?? 1);
}
$arMb = fn(int $b): string => rtrim(rtrim(number_format($b / 1048576, 1, '.', ''), '0'), '.');
/* The real limits: our own, but never more than the server allows */
$arFileMax  = arIniBytes('upload_max_filesize');                        // each single file
$arTotalMax = arIniBytes('post_max_size');                              // everything sent together
$arPhotoMax = defined('UPLOAD_MAX_BYTES') ? (int) UPLOAD_MAX_BYTES : 5 * 1024 * 1024;
if ($arFileMax > 0) $arPhotoMax = min($arPhotoMax, $arFileMax);
$arVideoMax = $arFileMax > 0 ? min(AR_VIDEO_MAX, $arFileMax) : AR_VIDEO_MAX;
$LIM = ['photo' => $arMb($arPhotoMax), 'video' => $arMb($arVideoMax), 'total' => $arTotalMax > 0 ? $arMb($arTotalMax) : ''];

$errCode = '';
$okCode  = '';
$old = ['first'=>'','last'=>'','nameAr'=>'','artist'=>'','email'=>'','phone'=>'','city'=>'','bioEn'=>'','bioAr'=>''];
$idv = ['type' => '', 'number' => '', 'expiry' => '', 'link' => '', 'consent' => false];
$idBad = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $old['first']  = sanitize($_POST['first_name'] ?? '');
    $old['last']   = sanitize($_POST['last_name'] ?? '');
    $old['artist'] = sanitize($_POST['artist_name'] ?? '');
    $old['nameAr'] = mb_substr(sanitize($_POST['full_name_ar'] ?? ''), 0, 150);
    $old['email']  = strtolower(sanitize($_POST['email'] ?? ''));
    $old['phone']  = sanitize($_POST['phone'] ?? '');
    $old['city']   = sanitize($_POST['city'] ?? '');
    $old['bioEn']  = trim((string)($_POST['bio_en'] ?? ''));
    $old['bioAr']  = trim((string)($_POST['bio_ar'] ?? ''));
    $pass    = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    $strong = strlen($pass) >= 8 && preg_match('/[A-Z]/', $pass) && preg_match('/[0-9]/', $pass) && preg_match('/[!@#$%^&*]/', $pass);
    $fullName = trim($old['first'] . ' ' . $old['last']);

    $hasPhoto = !empty($_FILES['profile_picture']['name']);
    $hasVideo = !empty($_FILES['art_video']['name']);
    // Count non-empty portfolio uploads.
    $portCount = 0;
    if (!empty($_FILES['portfolio']['name']) && is_array($_FILES['portfolio']['name'])) {
        foreach ($_FILES['portfolio']['name'] as $nm) { if ($nm !== '') $portCount++; }
    }

    /* When the files together are bigger than the server allows, the server
       throws the whole form away and nothing arrives (not even the security
       token). Say so clearly instead of "security check failed". */
    [$idv, $idErr, $idBad] = owIdReady() ? owIdArtistFromPost($_POST, $_FILES) : [$idv, '', ''];
    $tooBig = empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    if ($tooBig) {
        $errCode = 'too_big';
    } elseif (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errCode = 'csrf';
    } elseif (owSignupLimited()) {
        $errCode = 'rate';
    } elseif ($old['first']==='' || $old['artist']==='' || $old['email']==='' || $old['phone']==='' || $old['city']==='') {
        $errCode = 'required';
    } elseif (owNameProblem($old['first'], true) !== '' || owNameProblem($old['last'], false) !== '' || owNameProblem($old['artist'], true) !== '' || owNameProblem($old['nameAr'], false) !== '') {
        $errCode = 'name_letters';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errCode = 'email';
    } elseif (!preg_match('/^[+0-9][0-9 \-()]{6,29}$/', $old['phone'])) {
        $errCode = 'phone';
    } elseif (!$strong) {
        $errCode = 'weak';
    } elseif ($pass !== $confirm) {
        $errCode = 'mismatch';
    } elseif ($idErr !== '') {
        $errCode = $idErr;                                        // the identity document (required)
    } elseif (!$hasPhoto || !validateUpload($_FILES['profile_picture'])['ok']) {
        $errCode = 'photo';
    } elseif ($portCount < AR_PORTFOLIO_MIN) {
        $errCode = 'portfolio_req';
    } elseif ($portCount > AR_PORTFOLIO_MAX) {
        $errCode = 'portfolio_max';
    } elseif ($hasVideo && !validateVideoUpload($_FILES['art_video'])['ok']) {
        $errCode = 'video';                                      // the video is optional, but must be valid if sent
    } else {
        // Validate every portfolio image before saving anything.
        $portOk = true;
        for ($i = 0; $i < count($_FILES['portfolio']['name']); $i++) {
            if ($_FILES['portfolio']['name'][$i] === '') continue;
            $one = [
                'name'=>$_FILES['portfolio']['name'][$i], 'type'=>$_FILES['portfolio']['type'][$i],
                'tmp_name'=>$_FILES['portfolio']['tmp_name'][$i], 'error'=>$_FILES['portfolio']['error'][$i],
                'size'=>$_FILES['portfolio']['size'][$i],
            ];
            if (!validateUpload($one)['ok']) { $portOk = false; break; }
        }
        if (!$portOk) {
            $errCode = 'portfolio';
        } else {
            $stmt = getDB()->prepare('SELECT 1 FROM users WHERE LOWER(TRIM(email)) = :e LIMIT 1');
            $stmt->execute([':e' => $old['email']]);
            if ($stmt->fetchColumn()) {
                $errCode = 'exists';
            } else {
                // Save profile picture
                $pChk = validateUpload($_FILES['profile_picture']);
                $pdir = __DIR__ . '/uploads/profiles/'; if (!is_dir($pdir)) @mkdir($pdir, 0755, true);
                $pName = safeUploadName($pChk['ext']); $photoRel = '';
                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $pdir . $pName)) $photoRel = 'uploads/profiles/' . $pName;
                // Save video (optional)
                $videoRel = '';
                if ($hasVideo) {
                    $vChk = validateVideoUpload($_FILES['art_video']);
                    $vdir = __DIR__ . '/uploads/videos/'; if (!is_dir($vdir)) @mkdir($vdir, 0755, true);
                    $vName = safeUploadName($vChk['ext']);
                    if (move_uploaded_file($_FILES['art_video']['tmp_name'], $vdir . $vName)) $videoRel = 'uploads/videos/' . $vName;
                }
                // Insert user
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', time() + 48*60*60);   // the confirm link works for 48 hours (owner, 9 Nov 2026)
                getDB()->prepare(
                    'INSERT INTO users (email,password,full_name_en,full_name_ar,artist_name,phone,city,bio_en,bio_ar,profile_picture,art_video,role,is_verified,is_approved,verification_token,verification_expires)
                     VALUES (:email,:pass,:name,:nar,:aname,:phone,:city,:ben,:bar,:pic,:vid,"artist",0,0,:tok,:exp)'
                )->execute([
                    ':email'=>$old['email'], ':pass'=>hashPassword($pass), ':name'=>$fullName, ':nar'=>$old['nameAr'], ':aname'=>$old['artist'],
                    ':phone'=>$old['phone'], ':city'=>$old['city'], ':ben'=>$old['bioEn'], ':bar'=>$old['bioAr'],
                    ':pic'=>$photoRel, ':vid'=>$videoRel, ':tok'=>$token, ':exp'=>$expires,
                ]);
                $newId = (int) getDB()->lastInsertId();
                if (owIdReady()) owIdSaveArtist($newId, $fullName, $old['email'], $idv, $_FILES['id_photo']);   // encrypted, private (identity_lib.php)
                owSignupCounted($newId, 'artist');
                require_once __DIR__ . '/alert_lib.php';   // tell the admin (grouped, see alert_lib.php)
                owAdminAlert('artist', 'New artist sign-up: ' . ($old['artist'] ?: $fullName) . ($old['city'] !== '' ? ' (' . $old['city'] . ')' : ''),
                             'فنان جديد: ' . ($old['artist'] ?: $fullName) . ($old['city'] !== '' ? ' (' . $old['city'] . ')' : ''), 'admin.php#pending');
                if (is_file(__DIR__ . '/bashro_send.php')) { require_once __DIR__ . '/bashro_send.php'; owBashroSignup($newId, 'artist'); }   // off until Bashro accepts sign-ups
                // Save portfolio images
                $podir = __DIR__ . '/uploads/portfolio/'; if (!is_dir($podir)) @mkdir($podir, 0755, true);
                $sort = 0;
                for ($i = 0; $i < count($_FILES['portfolio']['name']); $i++) {
                    if ($_FILES['portfolio']['name'][$i] === '') continue;
                    $one = [
                        'name'=>$_FILES['portfolio']['name'][$i], 'type'=>$_FILES['portfolio']['type'][$i],
                        'tmp_name'=>$_FILES['portfolio']['tmp_name'][$i], 'error'=>$_FILES['portfolio']['error'][$i],
                        'size'=>$_FILES['portfolio']['size'][$i],
                    ];
                    $c = validateUpload($one); if (!$c['ok']) continue;
                    $fn = safeUploadName($c['ext']);
                    if (move_uploaded_file($one['tmp_name'], $podir . $fn)) {
                        /* the live table is an older version that still has user_id (9 Nov 2026): fill it too */
                        $piOld = function_exists('owHasColumn') && owHasColumn('portfolio_images', 'user_id');
                        getDB()->prepare('INSERT INTO portfolio_images (artist_id,' . ($piOld ? 'user_id,' : '') . 'image_url,sort_order) VALUES (:a,' . ($piOld ? ':a2,' : '') . ':u,:s)')
                               ->execute([':a'=>$newId, ':u'=>'uploads/portfolio/'.$fn, ':s'=>$sort++] + ($piOld ? [':a2'=>$newId] : []));
                    }
                }
                $verifyUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? OW_SITE_HOST) . '/verify.php?token=' . $token;
                if (!owSendMail($old['email'], 'Confirm your email · تأكيد بريدك الإلكتروني', owVerifyEmailBody($verifyUrl, true), true)) {
                    error_log('register_artist: verification email failed to ' . $old['email']);
                }
                $okCode = 'check_email';
                $old = ['first'=>'','last'=>'','nameAr'=>'','artist'=>'','email'=>'','phone'=>'','city'=>'','bioEn'=>'','bioAr'=>''];
                $idv = ['type' => '', 'number' => '', 'expiry' => '', 'link' => '', 'consent' => false];
            }
        }
    }
}

$ERR = [
    'too_big'=>['en'=>'Your files are too large to send together. The limit is ' . ($LIM['total'] !== '' ? $LIM['total'] . 'MB in total' : 'set by the server') . ': photo up to ' . $LIM['photo'] . 'MB, each artwork photo up to ' . $LIM['photo'] . 'MB, video up to ' . $LIM['video'] . 'MB. Please choose smaller files or leave the video out.',
                'ar'=>'ملفاتك أكبر من المسموح إرسالها معا. الحد ' . ($LIM['total'] !== '' ? $LIM['total'] . ' ميغابايت للمجموع' : 'يحدده الخادم') . ': الصورة حتى ' . $LIM['photo'] . ' ميغابايت، وكل صورة عمل حتى ' . $LIM['photo'] . ' ميغابايت، والفيديو حتى ' . $LIM['video'] . ' ميغابايت. يرجى اختيار ملفات أصغر أو ترك الفيديو.'],
    'csrf'=>['en'=>'This page was open for a long time, so we could not send it. Please try again. Files must stay under ' . ($LIM['total'] !== '' ? $LIM['total'] . 'MB in total' : 'the size limits shown') . '.',
             'ar'=>'بقيت الصفحة مفتوحة وقتا طويلا فلم نتمكن من إرسالها. حاول مرة أخرى. يجب ألا تتجاوز الملفات ' . ($LIM['total'] !== '' ? $LIM['total'] . ' ميغابايت للمجموع' : 'الحدود الموضحة') . '.'],
    'name_letters'=>['en'=>'Please write your names in letters, not only numbers or symbols','ar'=>'يرجى كتابة الأسماء بالحروف، لا بالأرقام أو الرموز فقط'],
    'required'=>['en'=>'Please fill in all required fields','ar'=>'يرجى تعبئة جميع الحقول المطلوبة'],
    'email'=>['en'=>'Please enter a valid email address','ar'=>'يرجى إدخال بريد إلكتروني صالح'],
    'phone'=>['en'=>'Please enter a valid mobile number','ar'=>'يرجى إدخال رقم جوال صالح'],
    'weak'=>['en'=>'Password does not meet the requirements','ar'=>'كلمة المرور لا تستوفي الشروط'],
    'mismatch'=>['en'=>'Passwords do not match','ar'=>'كلمتا المرور غير متطابقتين'],
    'photo'=>['en'=>'A profile picture (JPG/PNG, max ' . $LIM['photo'] . 'MB) is required.','ar'=>'الصورة الشخصية مطلوبة (JPG/PNG، بحد أقصى ' . $LIM['photo'] . ' ميغابايت).'],
    'portfolio_req'=>['en'=>'Please upload 3 to 5 photos of your past artworks','ar'=>'يرجى رفع 3 إلى 5 صور لأعمالك السابقة'],
    'id_type'=>['en'=>'Please choose your identity document: Saudi national ID, Iqama or passport','ar'=>'يرجى اختيار وثيقة هويتك: الهوية الوطنية أو الإقامة أو جواز السفر'],
    'id_number'=>['en'=>'Please check the document number. A Saudi national ID has 10 digits starting with 1, an Iqama 10 digits starting with 2, a passport 6 to 12 letters and numbers','ar'=>'يرجى التحقق من رقم الوثيقة. الهوية الوطنية 10 أرقام تبدأ بـ 1، والإقامة 10 أرقام تبدأ بـ 2، والجواز من 6 إلى 12 حرفا ورقما'],
    'id_expiry'=>['en'=>'Please choose the expiry date of your document','ar'=>'يرجى اختيار تاريخ انتهاء الوثيقة'],
    'id_expired'=>['en'=>'Your identity document has expired. Please use a valid one','ar'=>'وثيقة هويتك منتهية. يرجى استخدام وثيقة سارية'],
    'id_photo'=>['en'=>'Please add a clear photo of your identity document (JPG, PNG or WebP, up to 10MB)','ar'=>'يرجى إضافة صورة واضحة لوثيقة هويتك (JPG أو PNG أو WebP حتى 10 ميغابايت)'],
    'review_link'=>['en'=>'Please write a full web address (https://…) or your Instagram name','ar'=>'يرجى كتابة عنوان كامل (https://…) أو اسمك في إنستغرام'],
    'id_paused'=>['en'=>'Sign-up is paused for a short time. Please try again later','ar'=>'التسجيل متوقف لوقت قصير. حاول مرة أخرى لاحقا'],
    'id_consent'=>['en'=>'Please tick that ERTSSAM may keep your identity document','ar'=>'يرجى الموافقة على احتفاظ ارتسام بوثيقة هويتك'],
    'portfolio_max'=>['en'=>'You can upload up to 5 photos of your artworks','ar'=>'يمكنك رفع حتى 5 صور لأعمالك'],
    'portfolio'=>['en'=>'Portfolio images must be JPG/PNG under ' . $LIM['photo'] . 'MB each.','ar'=>'يجب أن تكون صور الأعمال JPG/PNG وأقل من ' . $LIM['photo'] . ' ميغابايت لكل صورة.'],
    'video'=>['en'=>'The video must be MP4 or MOV and under ' . $LIM['video'] . 'MB. You can also leave it out.','ar'=>'يجب أن يكون الفيديو بصيغة MP4 أو MOV وأقل من ' . $LIM['video'] . ' ميغابايت. ويمكنك تركه.'],
    'exists'=>['en'=>'An account with this email already exists','ar'=>'يوجد حساب بهذا البريد الإلكتروني بالفعل'],
    'rate'=>['en'=>'Too many new accounts from here. Please try again in an hour.','ar'=>'حسابات جديدة كثيرة من هنا. حاول مرة أخرى بعد ساعة.'],
];
$OK = ['check_email'=>['en'=>'Thanks! Check your email to verify. Our team will review your portfolio before approval.' . ' ' . OW_JUNK_HINT[0],'ar'=>'شكرا! راجع بريدك للتفعيل. سيراجع فريقنا أعمالك قبل الموافقة.' . ' ' . OW_JUNK_HINT[1]]];
/* The exact boxes that are wrong (marked on the form) */
$bad = match ($errCode) {
    'required'      => array_keys(array_filter(['first_name' => $old['first'], 'artist_name' => $old['artist'], 'email' => $old['email'], 'phone' => $old['phone'], 'city' => $old['city']], fn($v) => $v === '')),
    'name_letters'  => array_keys(array_filter(['first_name' => owNameProblem($old['first'], true), 'last_name' => owNameProblem($old['last'], false), 'artist_name' => owNameProblem($old['artist'], true), 'full_name_ar' => owNameProblem($old['nameAr'], false)], fn($v) => $v !== '')),
    'email', 'exists' => ['email'],
    'phone'         => ['phone'],
    'weak'          => ['password'],
    'mismatch'      => ['confirm'],
    'photo'         => ['profile_picture'],
    'portfolio_req', 'portfolio_max', 'portfolio' => ['portfolio'],
    'video'         => ['art_video'],
    'id_type', 'id_number', 'id_expiry', 'id_expired', 'id_photo', 'review_link', 'id_consent' => [$idBad ?: $errCode],
    default         => [],
};
$errEn = $errCode ? $ERR[$errCode]['en'] : ''; $errAr = $errCode ? $ERR[$errCode]['ar'] : '';
$okEn = $okCode ? $OK[$okCode]['en'] : ''; $okAr = $okCode ? $OK[$okCode]['ar'] : '';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; owHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; owSeo(['en' => 'Join as an Artist', 'ar' => 'انضم كفنان', 'desc_en' => 'Show your work and the journey behind it. Joining is free.', 'desc_ar' => 'اعرض أعمالك ورحلتها. الانضمام مجاني.', 'path' => 'register_artist.php']); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= owAsset('assets/css/ertssam.css') ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;min-height:100vh;background:var(--color-bg);font-family:var(--font-sans);overflow-x:hidden;}
.ja-get{margin:0 0 var(--space-md);padding:var(--space-sm) var(--space-md);border:1px solid var(--color-border);border-radius:var(--radius-card);background:rgba(var(--rgb-primary),0.06);}
.ja-get h2{font-size:var(--fs-label);font-weight:700;color:var(--color-dark);margin:0 0 6px;text-transform:uppercase;letter-spacing:.06em;}
[dir="rtl"] .ja-get h2{letter-spacing:0;text-transform:none;font-size:15px;}
.ja-get ul{list-style:none;display:grid;grid-template-columns:1fr 1fr;gap:6px var(--space-sm);}
.ja-get li{position:relative;padding-inline-start:22px;font-size:14px;line-height:1.5;color:var(--color-dark);}
.ja-get li::before{content:"";position:absolute;inset-inline-start:2px;top:4px;width:12px;height:7px;border-left:2px solid var(--color-primary);border-bottom:2px solid var(--color-primary);transform:rotate(-45deg);}
@media(max-width:560px){.ja-get ul{grid-template-columns:1fr;}}
.id-box{border:1px solid var(--color-border);border-radius:var(--radius-card,16px);padding:var(--space-sm) var(--space-md) var(--space-xs);margin:0 0 var(--space-md);background:rgba(var(--rgb-primary),0.04);min-width:0;}
.id-box legend{font-weight:700;color:var(--color-dark);padding:0 6px;font-size:15px;}
.id-box select{width:100%;min-height:48px;border:1px solid var(--color-border-strong);border-radius:8px;padding:0 12px;background:var(--color-card);color:var(--color-dark);font:inherit;font-size:15px;}
.id-consent{display:flex;gap:10px;align-items:flex-start;font-size:14px;line-height:1.6;color:var(--color-dark);margin:4px 0 12px;cursor:pointer;}
.id-consent input{width:20px;height:20px;margin-top:3px;flex:0 0 auto;accent-color:var(--color-accent);}
.id-consent.has-error span{outline:2px solid var(--color-primary-dark);outline-offset:3px;border-radius:4px;}
.id-consent a{color:var(--color-dark);font-weight:700;}
.opt-badge{display:inline-block;font-size:var(--fs-min);font-weight:700;line-height:1.4;padding:2px 8px;border-radius:999px;background:rgba(var(--rgb-ink),0.07);color:var(--color-dark);margin-inline-start:6px;vertical-align:middle;}
</style>
</head>
<body class="ow-short-hero ow-join-form">
<?= owStudioBackdrop('pink-palette') /* the pink palette with brushes, like Sign in and Join (owner, 6 Nov 2026: wide photos only) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>
<?php include __DIR__ . "/nav.php"; ?>

<div class="auth-wrap">
  <div class="auth-card wide">
    <div class="auth-head"><h1 id="t-title">Join as an Artist</h1><p id="t-sub">We are glad you are here. Our team reviews every profile by hand.</p></div>
    <section class="ja-get" aria-labelledby="ja-get-h">
      <h2 id="ja-get-h"><?= owBi('What you get', 'ما تحصل عليه') ?></h2>
      <ul>
        <li><?= owBi('Free to join', 'الانضمام مجاني') ?></li>
        <li><?= owBi('ERTSSAM takes ' . owCommissionText() . ' only when a work sells.', 'تأخذ ارتسام ' . owCommissionText() . ' فقط عند بيع العمل.') ?></li>
        <li><?= owBi('You are paid after the collector confirms receipt with a photo of your artwork (or 7 days after delivery with no complaint) and ERTSSAM approves the payment', 'تحصل على المبلغ بعد أن يؤكد المقتني الاستلام مع صورة لعملك (أو بعد 7 أيام من التسليم دون شكوى) ويعتمد ارتسام الدفعة') ?></li>
        <li><?= owBi('Every artist is reviewed by our team', 'يراجع فريقنا كل فنان') ?></li>
      </ul>
    </section>
    <div class="err-box" id="err" data-en="<?= e($errEn) ?>" data-ar="<?= e($errAr) ?>" style="display:<?= $errCode?'block':'none' ?>;"><?= e($errEn) ?></div>
    <div class="ok-box" id="ok" data-en="<?= e($okEn) ?>" data-ar="<?= e($okAr) ?>" style="display:<?= $okCode?'block':'none' ?>;"><?= e($okEn) ?></div>
    <form method="post" action="register_artist.php" enctype="multipart/form-data" onsubmit="return checkSizes()" data-total="<?= (int) $arTotalMax ?>">
      <?= csrfField() ?>
      <div class="grid2">
        <div class="field<?= owBadField($bad, 'first_name') ?>"><label id="t-l-first" for="f-first">First name</label><input type="text" id="f-first" name="first_name"<?= owBadAttr($bad, 'first_name') ?> required value="<?= e($old['first']) ?>"></div>
        <div class="field<?= owBadField($bad, 'last_name') ?>"><label id="t-l-last" for="f-last">Last name</label><input type="text" id="f-last" name="last_name"<?= owBadAttr($bad, 'last_name') ?> value="<?= e($old['last']) ?>"></div>
      </div>
      <div class="field<?= owBadField($bad, 'full_name_ar') ?>"><label for="full_name_ar"><?= owBi('Your name in Arabic (optional)', 'اسمك بالعربية (اختياري)') ?></label><input type="text" id="full_name_ar" name="full_name_ar"<?= owBadAttr($bad, 'full_name_ar') ?> dir="rtl" maxlength="150" autocomplete="off" value="<?= e($old['nameAr']) ?>"></div>
      <div class="field<?= owBadField($bad, 'artist_name') ?>"><label id="t-l-artist" for="f-artist">Public name: shown to visitors</label><input type="text" id="f-artist" name="artist_name"<?= owBadAttr($bad, 'artist_name') ?> required value="<?= e($old['artist']) ?>"></div>
      <div class="grid2">
        <div class="field<?= owBadField($bad, 'email') ?>"><label id="t-l-email" for="f-email">Email</label><input type="email" id="f-email" name="email"<?= owBadAttr($bad, 'email') ?> required value="<?= e($old['email']) ?>"></div>
        <div class="field<?= owBadField($bad, 'phone') ?>"><label id="t-l-phone" for="f-phone">Mobile number</label><input type="tel" id="f-phone" name="phone"<?= owBadAttr($bad, 'phone') ?> dir="ltr" required value="<?= e($old['phone']) ?>" placeholder="+966 5X XXX XXXX"></div>
      </div>
      <div class="field<?= owBadField($bad, 'city') ?>"><label id="t-l-city" for="f-city">City</label><input type="text" id="f-city" name="city"<?= owBadAttr($bad, 'city') ?> required value="<?= e($old['city']) ?>"></div>
      <div class="grid2">
        <div class="field"><label id="t-l-bioen" for="f-bioen">About you in English (optional)</label><textarea id="f-bioen" name="bio_en"><?= e($old['bioEn']) ?></textarea></div>
        <div class="field"><label id="t-l-bioar" for="f-bioar">About you in Arabic (optional)</label><textarea id="f-bioar" name="bio_ar" dir="rtl"><?= e($old['bioAr']) ?></textarea></div>
      </div>
      <div class="field<?= owBadField($bad, 'profile_picture') ?>"><label id="t-l-photo" for="f-photo">Your photo (required)</label>
        <input type="file" id="f-photo" name="profile_picture"<?= owBadAttr($bad, 'profile_picture') ?> accept="image/jpeg,image/png" required data-max="<?= (int) $arPhotoMax ?>">
        <p class="hint" id="t-photo-hint">JPG or PNG, up to <?= e($LIM['photo']) ?>MB</p></div>
      <div class="field<?= owBadField($bad, 'portfolio') ?>"><label id="t-l-port" for="f-port">Your past artworks (required, 3 to 5 photos)</label>
        <input type="file" id="f-port" name="portfolio[]"<?= owBadAttr($bad, 'portfolio') ?> accept="image/jpeg,image/png" multiple required data-max="<?= (int) $arPhotoMax ?>">
        <p class="hint" id="t-port-hint">Pick the pieces you are most proud of. JPG or PNG, up to <?= e($LIM['photo']) ?>MB each</p>
        <p class="hint" id="t-port-note">These are samples for our review. After approval, you add each artwork with its 3 stage photos (25%, 50%, 100%).</p></div>
      <div class="field<?= owBadField($bad, 'art_video') ?>"><label for="f-video"><span id="t-l-video">A short video of you at work</span> <span class="opt-badge" id="t-opt"><?= owIsAr() ? 'اختياري' : 'Optional' ?></span></label>
        <input type="file" id="f-video" name="art_video"<?= owBadAttr($bad, 'art_video') ?> accept="video/mp4,video/quicktime,.mp4,.mov" data-max="<?= (int) $arVideoMax ?>">
        <p class="hint" id="t-video-hint">Film your hands drawing or painting. It shows us the art is truly yours. MP4 or MOV, up to <?= e($LIM['video']) ?>MB</p></div>
      <?php if (owIdReady()): $cT = owIdConsentText(); ?>
      <fieldset class="id-box">
        <legend><?= owBi('Your identity (private)', 'هويتك (خاصة)') ?></legend>
        <p class="hint"><?= owBi('We check every artist is a real person. Only the ERTSSAM owner can see your document. It is encrypted and never shown on the site', 'نتحقق أن كل فنان شخص حقيقي. لا يرى وثيقتك إلا مالك ارتسام، وهي مشفّرة ولا تظهر في الموقع أبدا') ?></p>
        <div class="grid2">
          <div class="field<?= owBadField($bad, 'id_type') ?>"><label for="f-idtype"><?= owBi('Identity document', 'وثيقة الهوية') ?></label>
            <select id="f-idtype" name="id_type"<?= owBadAttr($bad, 'id_type') ?> required><option value=""><?= owIsAr() ? 'اختر' : 'Choose' ?></option>
              <?php foreach (OW_ID_TYPES as $k => $t): ?><option value="<?= $k ?>"<?= $idv['type'] === $k ? ' selected' : '' ?>><?= e(owIsAr() ? $t[1] : $t[0]) ?></option><?php endforeach; ?></select></div>
          <div class="field<?= owBadField($bad, 'id_number') ?>"><label for="f-idno"><?= owBi('Document number', 'رقم الوثيقة') ?></label>
            <input type="text" id="f-idno" name="id_number"<?= owBadAttr($bad, 'id_number') ?> dir="ltr" inputmode="text" autocomplete="off" maxlength="20" required value="<?= e($idv['number']) ?>"></div>
        </div>
        <div class="field<?= owBadField($bad, 'id_expiry') ?>"><label for="f-idexp"><?= owBi('Expiry date', 'تاريخ الانتهاء') ?></label>
          <input type="date" id="f-idexp" name="id_expiry"<?= owBadAttr($bad, 'id_expiry') ?> min="<?= date('Y-m-d', strtotime('+1 day')) ?>" max="<?= (date('Y') + 15) ?>-12-31" required value="<?= e($idv['expiry']) ?>"></div>
        <div class="field<?= owBadField($bad, 'id_photo') ?>"><label for="f-idphoto"><?= owBi('A clear photo of the document', 'صورة واضحة للوثيقة') ?></label>
          <input type="file" id="f-idphoto" name="id_photo"<?= owBadAttr($bad, 'id_photo') ?> accept="image/jpeg,image/png,image/webp" required data-max="<?= OW_ID_FILE_MAX ?>">
          <p class="hint"><?= owBi('The whole document, in good light, every number readable. JPG, PNG or WebP, up to 10MB', 'الوثيقة كاملة، بإضاءة جيدة، وكل الأرقام مقروءة. JPG أو PNG أو WebP حتى 10 ميغابايت') ?></p></div>
        <div class="field<?= owBadField($bad, 'review_link') ?>"><label for="f-link"><?= owBi('Instagram or website (optional)', 'إنستغرام أو موقعك (اختياري)') ?></label>
          <input type="text" id="f-link" name="review_link"<?= owBadAttr($bad, 'review_link') ?> dir="ltr" maxlength="255" placeholder="@yourname · https://" value="<?= e($idv['link']) ?>">
          <p class="hint"><?= owBi('Only for our review, never shown on the site', 'لمراجعتنا فقط، ولا يظهر في الموقع') ?></p></div>
        <label class="id-consent<?= $errCode === 'id_consent' ? ' has-error' : '' ?>" for="f-idok"><input type="checkbox" id="f-idok" name="id_consent" value="1" required<?= $idv['consent'] ? ' checked' : '' ?><?= owBadAttr($bad, 'id_consent') ?>>
          <span><?= owBi($cT[0], $cT[1]) ?>. <a href="privacy.php#keep" target="_blank" rel="noopener"><?= owBi('Privacy Policy', 'سياسة الخصوصية') ?></a></span></label>
      </fieldset>
      <?php endif; ?>
      <?php if ($LIM['total'] !== ''): ?><p class="hint" id="t-total-hint">All files together: up to <?= e($LIM['total']) ?>MB</p><?php endif; ?>
      <div class="field<?= owBadField($bad, 'password') ?>"><label id="t-l-pass" for="password">Password</label><input type="password" id="password" name="password"<?= owBadAttr($bad, 'password') ?> required oninput="checkRules()">
        <ul class="pw-rules">
          <li id="r-len"><span class="mark">✓</span><span id="t-r-len">Minimum 8 characters</span></li>
          <li id="r-upper"><span class="mark">✓</span><span id="t-r-upper">At least one uppercase letter</span></li>
          <li id="r-num"><span class="mark">✓</span><span id="t-r-num">At least one number</span></li>
          <li id="r-spec"><span class="mark">✓</span><span id="t-r-spec">At least one special character (!@#$%^&*)</span></li>
        </ul>
      </div>
      <div class="field<?= owBadField($bad, 'confirm') ?>"><label id="t-l-confirm" for="f-confirm">Confirm password</label><input type="password" id="f-confirm" name="confirm"<?= owBadAttr($bad, 'confirm') ?> required></div>
      <p class="agree-note"><?= owBi('By joining you agree to our', 'بانضمامك فإنك توافق على') ?> <a href="terms.php" target="_blank" rel="noopener"><?= owBi('Terms of Use', 'شروط الاستخدام') ?></a> <?= owBi('and', 'و') ?> <a href="privacy.php" target="_blank" rel="noopener"><?= owBi('Privacy Policy', 'سياسة الخصوصية') ?></a>.</p>
      <button type="submit" class="btn btn-primary btn-block btn-submit" id="t-submit">Send for Review</button>
    </form>
    <div class="auth-foot"><span id="t-have">Already one of us?</span> <a class="link" href="login.php" id="t-login">Sign In</a></div>
  </div>
</div>

<script>
const LIM=<?= json_encode($LIM, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const T={
  en:{dir:'ltr',lb:'العربية',title:'Join as an Artist',sub:'We are glad you are here. Our team reviews every profile by hand.',
    first:'First name',last:'Last name',artist:'Public name: shown to visitors',email:'Email',phone:'Mobile number',city:'City',
    bioen:'About you in English (optional)',bioar:'About you in Arabic (optional)',
    photo:'Your photo (required)',photoHint:'JPG or PNG, up to '+LIM.photo+'MB',port:'Your past artworks (required, 3 to 5 photos)',portHint:'Pick the pieces you are most proud of. JPG or PNG, up to '+LIM.photo+'MB each.',portNote:'These are samples for our review. After approval, you add each artwork with its 3 stage photos (25%, 50%, 100%).',
    video:'A short video of you at work',videoHint:'Film your hands drawing or painting. It shows us the art is truly yours. MP4 or MOV, up to '+LIM.video+'MB.',
    totalHint:'All files together: up to '+LIM.total+'MB.',
    tooBigFile:function(n,mb){return '“'+n+'” is larger than '+mb+'MB. Please choose a smaller file.';},
    tooBigAll:'Your files are larger than '+LIM.total+'MB together. Please choose smaller files or leave the video out.',
    pass:'Password',confirm:'Confirm password',
    rlen:'Minimum 8 characters',rupper:'At least one uppercase letter',rnum:'At least one number',rspec:'At least one special character (!@#$%^&*)',
    submit:'Send for Review',have:'Already one of us?',login:'Sign In',
    nav:{community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
      sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',login:'Sign In',reg:'Join Free'}},
  ar:{dir:'rtl',lb:'English',title:'انضم إلينا كفنان',sub:'سعداء بوجودك معنا. يراجع فريقنا كل ملف بعناية.',
    first:'الاسم الأول',last:'اسم العائلة',artist:'الاسم العام: يظهر للزوار',email:'البريد الإلكتروني',phone:'رقم الجوال',city:'المدينة',
    bioen:'نبذة عنك بالإنجليزية (اختياري)',bioar:'نبذة عنك بالعربية (اختياري)',
    photo:'صورتك (مطلوبة)',photoHint:'JPG أو PNG حتى '+LIM.photo+' ميغابايت',port:'أعمالك السابقة (مطلوبة، من 3 إلى 5 صور)',portHint:'اختر الأعمال التي تفخر بها أكثر. JPG أو PNG حتى '+LIM.photo+' ميغابايت لكل صورة.',portNote:'هذه نماذج لمراجعتنا. بعد الموافقة، تضيف كل عمل مع صور مراحله الثلاث (25%، 50%، 100%).',
    video:'مقطع قصير وأنت تعمل',videoHint:'صوّر يديك وهي ترسم أو تلوّن. هكذا نعرف أن الفن من صنعك. MP4 أو MOV حتى '+LIM.video+' ميغابايت.',
    totalHint:'كل الملفات معا: حتى '+LIM.total+' ميغابايت.',
    tooBigFile:function(n,mb){return '«'+n+'» أكبر من '+mb+' ميغابايت. يرجى اختيار ملف أصغر.';},
    tooBigAll:'ملفاتك معا أكبر من '+LIM.total+' ميغابايت. يرجى اختيار ملفات أصغر أو ترك الفيديو.',
    pass:'كلمة المرور',confirm:'تأكيد كلمة المرور',
    rlen:'الحد الأدنى 8 أحرف',rupper:'حرف كبير واحد على الأقل',rnum:'رقم واحد على الأقل',rspec:'رمز خاص واحد على الأقل (!@#$%^&*)',
    submit:'أرسل للمراجعة',have:'أنت معنا بالفعل؟',login:'تسجيل الدخول',
    nav:{community:'المجتمع',marketplace:'المعرض',explore:'الأساليب الفنية',support:'الدعم',
      sp1:'تواصل معنا',sp2:'كيف يعمل الموقع',sp3:'شروط الاستخدام',login:'تسجيل الدخول',reg:'انضم مجانا'}}
};
let L='en';
/* Check sizes on the phone before sending, so nothing is uploaded for nothing */
function checkSizes(){
  const t=T[L], err=document.getElementById('err'), form=document.querySelector('form[data-total]');
  let total=0, msg='';
  form.querySelectorAll('input[type=file][data-max]').forEach(function(inp){
    const max=+inp.dataset.max;
    Array.from(inp.files||[]).forEach(function(f){ total+=f.size; if(!msg && max && f.size>max) msg=t.tooBigFile(f.name,(max/1048576).toFixed(0)); });
  });
  const lim=+form.dataset.total;
  if(!msg && lim && total>lim*0.97) msg=t.tooBigAll;
  if(msg){ err.textContent=msg; err.style.display='block'; err.scrollIntoView({behavior:'smooth',block:'center'}); return false; }
  return true;
}
function checkRules(){const p=document.getElementById('password').value;const set=(id,ok)=>document.getElementById(id).classList.toggle('ok',ok);set('r-len',p.length>=8);set('r-upper',/[A-Z]/.test(p));set('r-num',/[0-9]/.test(p));set('r-spec',/[!@#$%^&*]/.test(p));}
function setTxt(id,v){const el=document.getElementById(id);if(el)el.textContent=v;}
function apply(l){
  const t=T[l];
  document.getElementById('html').lang=l;document.getElementById('html').setAttribute('dir',t.dir);
  document.documentElement.setAttribute('dir',t.dir);document.getElementById('topnav').setAttribute('dir',t.dir);
  document.getElementById('lb').textContent=t.lb;
  setTxt('t-title',t.title);setTxt('t-sub',t.sub);
  setTxt('t-l-first',t.first);setTxt('t-l-last',t.last);setTxt('t-l-artist',t.artist);setTxt('t-l-email',t.email);setTxt('t-l-phone',t.phone);setTxt('t-l-city',t.city);
  setTxt('t-l-bioen',t.bioen);setTxt('t-l-bioar',t.bioar);
  setTxt('t-l-photo',t.photo);setTxt('t-l-port',t.port);setTxt('t-port-hint',t.portHint);setTxt('t-port-note',t.portNote);
  setTxt('t-l-video',t.video);setTxt('t-video-hint',t.videoHint);setTxt('t-photo-hint',t.photoHint);setTxt('t-total-hint',t.totalHint);
  setTxt('t-l-pass',t.pass);setTxt('t-l-confirm',t.confirm);
  setTxt('t-r-len',t.rlen);setTxt('t-r-upper',t.rupper);setTxt('t-r-num',t.rnum);setTxt('t-r-spec',t.rspec);
  setTxt('t-submit',t.submit);setTxt('t-have',t.have);setTxt('t-login',t.login);
  const err=document.getElementById('err');if(err){const v=l==='ar'?err.dataset.ar:err.dataset.en;if(v)err.textContent=v;}
  const ok=document.getElementById('ok');if(ok){const v=l==='ar'?ok.dataset.ar:ok.dataset.en;if(v)ok.textContent=v;}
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
<?= owBadScript() ?>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
