<?php
require_once 'config.php';
require_once __DIR__ . '/mail_lib.php';
require_once __DIR__ . '/platform_lib.php';

/* forgot.php — request a reset link, or set a new password via ?token= */

$token   = isset($_GET['token']) ? sanitize($_GET['token']) : (isset($_POST['token']) ? sanitize($_POST['token']) : '');
$mode    = ($token !== '') ? 'reset' : 'request';
$errCode = '';
$okCode  = '';

/* Validate a token against the DB (non-expired). Returns user id or 0. */
function resetUserForToken(string $token): int {
    if ($token === '' || !ctype_xdigit($token) || strlen($token) > 128) return 0;
    $stmt = getDB()->prepare(
        'SELECT id FROM users
         WHERE reset_token = :t AND (reset_expires IS NULL OR reset_expires > NOW())
         LIMIT 1'
    );
    $stmt->execute([':t' => hash('sha256', strtolower($token))]);   // only a one-way code of the link is kept (security review, 15 Dec 2026)
    return (int) ($stmt->fetchColumn() ?: 0);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errCode = 'csrf';
    }
    /* ---- Step 1: request a reset link ---- */
    elseif ($mode === 'request') {
        $email = strtolower(sanitize($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errCode = 'email';
        } else {
            $stmt = getDB()->prepare('SELECT id FROM users WHERE LOWER(TRIM(email)) = :e ORDER BY id LIMIT 1');
            $stmt->execute([':e' => $email]);
            $uid = (int) ($stmt->fetchColumn() ?: 0);

            /* Limits (security review, 15 Dec 2026): at most 5 requests an hour from one visitor and 3 an hour for one
               account; over the limit nothing is sent, but the answer looks the same, so nobody learns who has an account */
            $limited = erRecentCount('password_reset_request', 3600) >= 5;
            if ($uid > 0 && !$limited) {
                $q = getDB()->prepare("SELECT COUNT(*) FROM activity_log WHERE action = 'password_reset_request' AND target_type = 'user' AND target_id = :u AND created_at > NOW() - INTERVAL 1 HOUR");
                $q->execute([':u' => $uid]); $limited = (int) $q->fetchColumn() >= 3;
            }
            erLog('password_reset_request', 'user', $uid > 0 ? $uid : null, $limited ? 'limited' : '', ['type' => 'guest', 'id' => null]);
            if ($uid > 0 && !$limited) {
                $rtok = bin2hex(random_bytes(32));
                // 24 hours (owner, 9 Nov 2026), counted by the database clock (the same clock that checks it later)
                getDB()->prepare('UPDATE users SET reset_token = :t, reset_expires = NOW() + INTERVAL 24 HOUR WHERE id = :id')
                       ->execute([':t' => hash('sha256', $rtok), ':id' => $uid]);

                $resetUrl = ER_SITE_URL . '/forgot.php?token=' . $rtok;
                $subject  = 'Reset your ERTSSAM password · إعادة تعيين كلمة المرور';
                $body     = "Hello,\r\n\r\nSomeone asked to reset the password for your ERTSSAM account.\r\n"
                          . "Open this link to choose a new one. It works for 24 hours:\r\n"
                          . $resetUrl . "\r\n\r\nIf this was not you, you can ignore this email.\r\n\r\n"
                          . "مرحبا،\r\n\r\nطلب أحدهم إعادة تعيين كلمة المرور لحسابك في ارتسام.\r\n"
                          . "افتح هذا الرابط لاختيار كلمة جديدة. يعمل لمدة 24 ساعة:\r\n"
                          . $resetUrl . "\r\n\r\nإن لم تطلب ذلك، تجاهل هذه الرسالة.\r\n\r\nERTSSAM · ارتسام\r\n";

                // Mailbox SMTP first, with fallbacks (mail_lib.php)
                if (!erSendMail($email, $subject, $body)) {
                    error_log('forgot.php: password-reset email failed to send to ' . $email);
                }
            }
            // Always show the same message (don't reveal whether the email exists).
            $okCode = 'sent';
        }
    }
    /* ---- Step 2: set the new password ---- */
    else {
        $uid  = resetUserForToken($token);
        $pass = (string) ($_POST['password'] ?? '');
        $conf = (string) ($_POST['confirm'] ?? '');
        $strong = strlen($pass) >= 8 && preg_match('/[A-Z]/', $pass)
                && preg_match('/[0-9]/', $pass) && preg_match('/[!@#$%^&*]/', $pass);

        if ($uid === 0)          { $errCode = 'token'; $mode = 'request'; }
        elseif (!$strong)        { $errCode = 'weak'; }
        elseif ($pass !== $conf) { $errCode = 'mismatch'; }
        else {
            getDB()->prepare('UPDATE users SET password = :p, reset_token = NULL, reset_expires = NULL WHERE id = :id')
                   ->execute([':p' => hashPassword($pass), ':id' => $uid]);
            /* a reset signs out every phone and computer (someone else may have known the old password) */
            getDB()->prepare('DELETE FROM sessions WHERE user_id = :id')->execute([':id' => $uid]);
            erLog('password_reset', 'user', $uid, 'through the email link', ['type' => 'guest', 'id' => null]);
            $okCode = 'done';
            $mode   = 'done';
        }
    }
}

/* If arriving via GET with an invalid/expired token, fall back to request mode. */
if ($mode === 'reset' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && resetUserForToken($token) === 0) {
    $mode = 'request';
    $errCode = 'token';
}

$ERR = [
    'csrf'     => ['en' => 'Security check failed. Please try again.', 'ar' => 'فشل التحقق الأمني. حاول مرة أخرى.'],
    'email'    => ['en' => 'Please enter a valid email address', 'ar' => 'يرجى إدخال بريد إلكتروني صالح'],
    'token'    => ['en' => 'This reset link is invalid or has expired', 'ar' => 'رابط إعادة التعيين غير صالح أو منتهي'],
    'weak'     => ['en' => 'Password does not meet the requirements', 'ar' => 'كلمة المرور لا تستوفي الشروط'],
    'mismatch' => ['en' => 'Passwords do not match', 'ar' => 'كلمتا المرور غير متطابقتين'],
];
$OK = [
    'sent' => ['en' => 'If that email is registered, a reset link has been sent. Please check your inbox.' . ' ' . ER_JUNK_HINT[0], 'ar' => 'إذا كان هذا البريد مسجلا، فقد أُرسل رابط إعادة التعيين. يرجى مراجعة بريدك.' . ' ' . ER_JUNK_HINT[1]],
    'done' => ['en' => 'Your password has been reset. You can now sign in.', 'ar' => 'تمت إعادة تعيين كلمة المرور. يمكنك الآن تسجيل الدخول.'],
];
$errEn = $errCode ? $ERR[$errCode]['en'] : '';  $errAr = $errCode ? $ERR[$errCode]['ar'] : '';
$okEn  = $okCode ? $OK[$okCode]['en'] : '';      $okAr  = $okCode ? $OK[$okCode]['ar'] : '';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => 'Reset Password', 'ar' => 'إعادة تعيين كلمة المرور', 'desc_en' => 'Forgot your password? We will send you a link.', 'desc_ar' => 'نسيت كلمة المرور؟ سنرسل لك رابطا.', 'path' => 'forgot.php', 'noindex' => true]); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;min-height:100vh;background:var(--color-bg);font-family:var(--font-sans);overflow-x:hidden;}
@keyframes riseUp {from{opacity:1}to{opacity:1}}
.newlink-note{margin:0 0 12px;font-size:14px;color:var(--color-body);}
</style>
</head>
<body class="er-short-hero">
<?php require_once __DIR__ . '/studio_lib.php'; echo erStudioBackdrop('pink-palette');   /* the same photo as Sign in, one of our approved photos (owner, 13 Nov 2026) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>

<?php include __DIR__ . "/nav.php"; ?>

<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-head">
      <h1 id="t-title"><?= $mode === 'reset' ? 'Set a new password' : 'Reset password' ?></h1>
      <p id="t-sub"><?= $mode === 'reset' ? 'Choose a new password for your account' : 'Enter your email and we\'ll send a reset link.' ?></p>
    </div>

    <?php if ($errCode): ?>
      <div class="err-box" id="err" data-en="<?= e($errEn) ?>" data-ar="<?= e($errAr) ?>"><?= e($errEn) ?></div>
    <?php endif; ?>
    <?php if ($okCode): ?>
      <div class="ok-box" id="ok" data-en="<?= e($okEn) ?>" data-ar="<?= e($okAr) ?>"><?= e($okEn) ?></div>
    <?php endif; ?>

    <?php if ($mode === 'done'): ?>
      <div style="text-align:center;"><a class="btn btn-primary" href="login.php" id="t-go">Go to Sign In</a></div>

    <?php elseif ($mode === 'reset'): ?>
      <form method="post" action="forgot.php">
        <?= csrfField() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="field<?= $errCode === 'weak' ? ' has-error' : '' ?>"><label id="t-l-pass" for="f-pass">New password</label>
          <input type="password" id="f-pass" name="password" required<?= $errCode === 'weak' ? ' aria-invalid="true"' : '' ?>></div>
        <div class="field<?= $errCode === 'mismatch' ? ' has-error' : '' ?>"><label id="t-l-conf" for="f-conf">Confirm password</label>
          <input type="password" id="f-conf" name="confirm" required<?= $errCode === 'mismatch' ? ' aria-invalid="true"' : '' ?>></div>
        <ul class="rules" id="t-rules">
          <li id="t-r1">Minimum 8 characters</li>
          <li id="t-r2">At least one uppercase letter</li>
          <li id="t-r3">At least one number</li>
          <li id="t-r4">At least one special character (!@#$%^&*)</li>
        </ul>
        <button type="submit" class="btn btn-primary btn-block btn-submit" id="t-submit">Reset Password</button>
      </form>

    <?php else: ?>
      <form method="post" action="forgot.php">
        <?= csrfField() ?>
        <div class="field<?= $errCode === 'email' ? ' has-error' : '' ?>"><label id="t-l-email" for="f-email">Email</label>
          <input type="email" id="f-email" name="email" required<?= $errCode === 'email' ? ' aria-invalid="true"' : '' ?> value="<?= e($_POST['email'] ?? '') ?>"></div>
        <?php if ($errCode === 'token'): /* "Send me a new link" on the invalid / expired page (owner, 9 Nov 2026) */ ?>
        <p class="newlink-note"><span class="bi-en">Type your email and we will send you a new link. It works for 24 hours.</span><span class="bi-ar">اكتب بريدك وسنرسل لك رابطا جديدا. يعمل لمدة 24 ساعة.</span></p>
        <button type="submit" class="btn btn-primary btn-block btn-submit"><span class="bi-en">Send me a new link</span><span class="bi-ar">أرسل لي رابطا جديدا</span></button>
        <?php else: ?>
        <button type="submit" class="btn btn-primary btn-block btn-submit" id="t-submit">Send Reset Link</button>
        <?php endif; ?>
      </form>
    <?php endif; ?>

    <div class="auth-foot">
      <a class="link" href="login.php" id="t-back">Back to Sign In</a>
    </div>
  </div>
</div>

<script>
let L='en';
const MODE = <?= json_encode($mode) ?>;
const NAV={
  en:{lb:'العربية',community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
    sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',login:'Sign In',reg:'Join Free',
    titleReq:'Reset password',subReq:"Enter your email and we'll send a reset link",
    titleRes:'Set a new password',subRes:'Choose a new password for your account',
    email:'Email',pass:'New password',conf:'Confirm password',
    r1:'Minimum 8 characters',r2:'At least one uppercase letter',r3:'At least one number',r4:'At least one special character (!@#$%^&*)',
    sendBtn:'Send Reset Link',resetBtn:'Reset Password',go:'Go to Sign In',back:'Back to Sign In'},
  ar:{lb:'English',community:'المجتمع',marketplace:'المعرض',explore:'الأساليب الفنية',support:'الدعم',
    sp1:'تواصل معنا',sp2:'كيف يعمل الموقع',sp3:'شروط الاستخدام',login:'تسجيل الدخول',reg:'انضم مجانا',
    titleReq:'إعادة تعيين كلمة المرور',subReq:'أدخل بريدك الإلكتروني وسنرسل لك رابط إعادة التعيين',
    titleRes:'تعيين كلمة مرور جديدة',subRes:'اختر كلمة مرور جديدة لحسابك',
    email:'البريد الإلكتروني',pass:'كلمة المرور الجديدة',conf:'تأكيد كلمة المرور',
    r1:'الحد الأدنى 8 أحرف',r2:'حرف كبير واحد على الأقل',r3:'رقم واحد على الأقل',r4:'رمز خاص واحد على الأقل (!@#$%^&*)',
    sendBtn:'إرسال رابط إعادة التعيين',resetBtn:'إعادة تعيين كلمة المرور',go:'الذهاب لتسجيل الدخول',back:'العودة لتسجيل الدخول'}
};
function setTxt(id,v){const el=document.getElementById(id);if(el)el.textContent=v;}
function apply(l){
  L=l; const n=NAV[l];
  document.getElementById('html').lang=l;
  document.getElementById('html').setAttribute('dir', l==='ar'?'rtl':'ltr');
  document.documentElement.setAttribute('dir', l==='ar'?'rtl':'ltr');
  document.getElementById('topnav').setAttribute('dir', l==='ar'?'rtl':'ltr');
  document.getElementById('lb').textContent=n.lb;
  setTxt('nav-community-label',n.community);
  setTxt('nav-marketplace-label',n.marketplace);setTxt('nav-explore-label',n.explore);setTxt('nav-support-label',n.support);
  
  setTxt('dd-sp1',n.sp1);setTxt('dd-sp2',n.sp2);setTxt('dd-sp3',n.sp3);
  setTxt('n-login-t',n.login);setTxt('n-reg-t',n.reg);
  if(MODE==='reset'){ setTxt('t-title',n.titleRes); setTxt('t-sub',n.subRes);
    setTxt('t-l-pass',n.pass);setTxt('t-l-conf',n.conf);
    setTxt('t-r1',n.r1);setTxt('t-r2',n.r2);setTxt('t-r3',n.r3);setTxt('t-r4',n.r4);
    setTxt('t-submit',n.resetBtn);
  } else if(MODE==='done'){ setTxt('t-go',n.go);
  } else { setTxt('t-title',n.titleReq); setTxt('t-sub',n.subReq);
    setTxt('t-l-email',n.email); setTxt('t-submit',n.sendBtn); }
  setTxt('t-back',n.back);
  const err=document.getElementById('err'); if(err){const v=l==='ar'?err.dataset.ar:err.dataset.en; if(v)err.textContent=v;}
  const ok=document.getElementById('ok'); if(ok){const v=l==='ar'?ok.dataset.ar:ok.dataset.en; if(v)ok.textContent=v;}
}
function tgl(){L=L==='en'?'ar':'en';apply(L);try{localStorage.setItem('lang',L);}catch(e){}}
try{var _s=localStorage.getItem('lang');if(_s==='ar'||_s==='en')L=_s;}catch(e){}
apply(L);
const v=document.getElementById('vid');
if(v){{const on=()=>v.classList.add('on');if(v.readyState>=3)on();v.addEventListener('canplay',on,{once:true});v.addEventListener('playing',on,{once:true});}v.play().catch(()=>{});}
</script>
<?= erBadScript() ?>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
