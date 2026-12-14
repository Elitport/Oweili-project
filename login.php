<?php
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; erPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/platform_lib.php';

/* Checks a password and quietly upgrades old saves.
   Accounts made on the old site or typed into phpMyAdmin can hold the
   password as plain text or an old MD5 / SHA code instead of a modern hash,
   so password_verify() always said "wrong password" for them. When one of
   those matches, it is replaced by a proper hash straight away, so it is
   never kept the old way again. */
function erPasswordMatches(string $pass, string $stored, int $uid): bool {
    $stored = trim($stored);
    if ($stored === '' || $pass === '') return false;
    $modern = (bool) password_get_info($stored)['algo'];
    $ok = verifyPassword($pass, $stored);                         // modern hashes (and old crypt ones)
    if (!$ok && !$modern) {                                       // an old save
        $low = strtolower($stored);
        $isDigest = (bool) preg_match('/^([0-9a-f]{32}|[0-9a-f]{40}|[0-9a-f]{64})$/', $low);
        $ok = (!$isDigest && hash_equals($stored, $pass))         // plain text (never the code itself)
           || hash_equals($low, md5($pass))
           || hash_equals($low, sha1($pass))
           || hash_equals($low, hash('sha256', $pass));
    }
    if (!$ok) return false;
    if (!$modern) {
        try {
            getDB()->prepare('UPDATE users SET password = :p WHERE id = :id')
                   ->execute([':p' => hashPassword($pass), ':id' => $uid]);
        } catch (Throwable $e) { error_log('login.php: could not upgrade password for user ' . $uid); }
    }
    return $ok;
}

/* ---- Handle submit (before any output) ---- */
$errCode = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errCode = 'csrf';
    } elseif (erLoginBlocked()) {
        $errCode = 'rate';
    } else {
        $email = strtolower(sanitize($_POST['email'] ?? ''));
        $pass  = (string) ($_POST['password'] ?? '');
        /* Emails are matched without caring about capitals or stray spaces:
           phones often save "Sara@..." at sign-up and send "sara@..." later. */
        $stmt  = getDB()->prepare('SELECT * FROM users WHERE LOWER(TRIM(email)) = :e ORDER BY id LIMIT 1');
        $stmt->execute([':e' => $email]);
        $u = $stmt->fetch();

        if ($u && !empty($u['is_banned']) && erPasswordMatches($pass, (string) $u['password'], (int) $u['id'])) {
            erLoginRecord($email, false);   // a suspended account cannot sign in (security review, 15 Dec 2026)
            $errCode = 'suspended';
        } elseif ($u && erPasswordMatches($pass, (string) $u['password'], (int) $u['id'])) {
            erLoginRecord($email, true);
            erLoginStart((int) $u['id']);            // regenerates session + stores token + last_login_at
            $role = $u['role'];
            erLog('login', 'user', (int) $u['id'], '', ['type' => erActorType($role), 'id' => (int) $u['id']]);
            /* back to the page that sent them here (e.g. the heart on an artwork), never another site */
            $next = erSafeNext($_POST['next'] ?? '');
            /* every account goes to its own dashboard by itself; institutes and museums always do (their pages are not collector pages) */
            header('Location: ' . ($next !== '' && in_array($role, ['artist', 'collector'], true) ? $next : erDashFor($role)));
            exit;
        } else {
            erLoginRecord($email, false);
            $errCode = 'invalid';
        }
    }
}

/* Bilingual error strings */
$ERR = [
    'csrf'    => ['en' => 'Security check failed. Please try again.', 'ar' => 'فشل التحقق الأمني. حاول مرة أخرى.'],
    'rate'    => ['en' => 'Too many attempts. Please wait 10 minutes.', 'ar' => 'محاولات كثيرة جدا. يرجى الانتظار 10 دقائق.'],
    'invalid' => ['en' => 'Invalid email or password', 'ar' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة'],
    'suspended' => ['en' => 'This account is suspended. Please write to us at ' . erContactEmail(), 'ar' => 'هذا الحساب موقوف. يرجى مراسلتنا على ' . erContactEmail()],
];
$errEn = $errCode ? $ERR[$errCode]['en'] : '';
$errAr = $errCode ? $ERR[$errCode]['ar'] : '';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => 'Sign In', 'ar' => 'تسجيل الدخول', 'desc_en' => 'Welcome back to ERTSSAM', 'desc_ar' => 'أهلا بعودتك إلى ارتسام', 'path' => 'login.php']); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;min-height:100vh;background:var(--color-bg);font-family:var(--font-sans);overflow-x:hidden;}
/* ── AUTH CARD ── */
.pw-wrap{position:relative;}
.pw-toggle{position:absolute;top:50%;transform:translateY(-50%);right:10px;background:none;border:none;cursor:pointer;font-size:12px;font-weight:600;color:var(--color-accent);text-transform:uppercase;letter-spacing:0.04em;padding:4px;}
[dir="rtl"] .pw-toggle{right:auto;left:10px;}
.row-between{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;font-size:12px;}
.remember{display:flex;align-items:center;gap:7px;color:var(--color-body);cursor:pointer;padding:12px 8px;margin:-12px -8px;}   /* a bigger tap area, same look (owner, 11 Nov 2026) */
.remember input{width:15px;height:15px;accent-color:var(--color-primary);cursor:pointer;}
@keyframes riseUp {from{opacity:1}to{opacity:1}}
.er-newlink{display:flex;flex-direction:column;align-items:center;gap:8px;font-size:14px;margin-top:var(--space-sm);}
</style>
</head>
<body class="er-short-hero">
<?php require_once __DIR__ . '/studio_lib.php'; echo erStudioBackdrop('pink-palette');   /* the pink palette, whole (owner, 6 Nov 2026) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>

<!-- NAV (shared brand navbar) -->
<?php include __DIR__ . "/nav.php"; ?>

<!-- LOGIN CARD -->
<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-head">
      <h1 id="t-title">Sign In</h1>
      <p id="t-sub">Welcome back to ERTSSAM</p>
    </div>

    <div class="err-box" id="err"
         data-en="<?= e($errEn) ?>" data-ar="<?= e($errAr) ?>"
         style="display:<?= $errCode ? 'block' : 'none' ?>;"><?= e($errEn) ?></div>

    <form method="post" action="login.php" autocomplete="on">
      <?= csrfField() ?>
      <?php if (($nextPage = erSafeNext($_POST['next'] ?? $_GET['next'] ?? '')) !== ''): ?><input type="hidden" name="next" value="<?= e($nextPage) ?>"><?php endif; ?>
      <div class="field<?= $errCode === 'invalid' ? ' has-error' : '' ?>">
        <label id="t-l-email" for="email">Email</label>
        <input type="email" id="email" name="email" required<?= $errCode === 'invalid' ? ' aria-invalid="true"' : '' ?>
               value="<?= e($_POST['email'] ?? '') ?>">
      </div>
      <div class="field<?= $errCode === 'invalid' ? ' has-error' : '' ?>">
        <label id="t-l-pass" for="password">Password</label>
        <div class="pw-wrap">
          <input type="password" id="password" name="password" required<?= $errCode === 'invalid' ? ' aria-invalid="true"' : '' ?>>
          <button type="button" class="pw-toggle" id="pw-toggle" onclick="togglePw('password',this)">SHOW</button>
        </div>
      </div>
      <div class="row-between">
        <label class="remember"><input type="checkbox" name="remember" value="1"><span id="t-remember">Remember me</span></label>
        <a class="link" href="forgot.php" id="t-forgot">Forgot password?</a>
      </div>
      <button type="submit" class="btn btn-primary btn-block btn-submit" id="t-submit">Sign In</button>
    </form>

    <div class="auth-foot">
      <span id="t-noacc">Don't have an account?</span>
      <a class="link" href="register.php" id="t-joinlink">Join Free</a>
    </div>
    <div class="auth-foot er-newlink">
      <span><span class="bi-en">Did not get the confirmation email?</span><span class="bi-ar">لم يصلك بريد التأكيد؟</span></span>
      <a class="btn btn-secondary btn-sm" href="verify.php?resend=1" data-no-prefetch><span class="bi-en">Send me a new link</span><span class="bi-ar">أرسل لي رابطا جديدا</span></a>
    </div>
  </div>
</div>

<script>
const T={
  en:{dir:'ltr',lb:'العربية',title:'Sign In',sub:'Welcome back to ERTSSAM',
    email:'Email',pass:'Password',remember:'Remember me',forgot:'Forgot password?',
    submit:'Sign In',noacc:"Don't have an account?",joinlink:'Join Free',show:'SHOW',hide:'HIDE',
    nav:{community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
      sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',login:'Sign In',reg:'Join Free'}},
  ar:{dir:'rtl',lb:'English',title:'تسجيل الدخول',sub:'مرحبا بعودتك إلى ارتسام',
    email:'البريد الإلكتروني',pass:'كلمة المرور',remember:'تذكرني',forgot:'نسيت كلمة المرور؟',
    submit:'تسجيل الدخول',noacc:'ليس لديك حساب؟',joinlink:'انضم مجانا',show:'إظهار',hide:'إخفاء',
    nav:{community:'المجتمع',marketplace:'المعرض',explore:'الأساليب الفنية',support:'الدعم',
      sp1:'تواصل معنا',sp2:'كيف يعمل الموقع',sp3:'شروط الاستخدام',login:'تسجيل الدخول',reg:'انضم مجانا'}}
};
let L='en';
function togglePw(id,btn){
  const f=document.getElementById(id);
  const show=f.type==='password';
  f.type=show?'text':'password';
  btn.textContent=show?T[L].hide:T[L].show;
  btn.dataset.state=show?'shown':'hidden';
}
function setTxt(id,v){const el=document.getElementById(id);if(el)el.textContent=v;}
function apply(l){
  const t=T[l];
  document.getElementById('html').lang=l;
  document.getElementById('html').setAttribute('dir',t.dir);
  document.documentElement.setAttribute('dir',t.dir);
  document.getElementById('topnav').setAttribute('dir',t.dir);
  document.getElementById('lb').textContent=t.lb;
  setTxt('t-title',t.title);setTxt('t-sub',t.sub);
  setTxt('t-l-email',t.email);setTxt('t-l-pass',t.pass);
  setTxt('t-remember',t.remember);setTxt('t-forgot',t.forgot);
  setTxt('t-submit',t.submit);setTxt('t-noacc',t.noacc);setTxt('t-joinlink',t.joinlink);
  // password toggle label respects current shown/hidden state
  const pt=document.getElementById('pw-toggle');
  if(pt) pt.textContent=(pt.dataset.state==='shown')?t.hide:t.show;
  // error message in current language
  const err=document.getElementById('err');
  if(err){const v=l==='ar'?err.dataset.ar:err.dataset.en;if(v)err.textContent=v;}
  // navbar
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
<?= erBadScript() ?>
<?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
