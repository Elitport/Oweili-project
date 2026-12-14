<?php
require_once 'config.php';
require_once __DIR__ . '/page_cache.php'; owPublicPage();   // public page: Back opens at once, early load on touch (page_cache.php)
require_once __DIR__ . '/mail_lib.php';
require_once __DIR__ . '/platform_lib.php';

$errCode = '';
$okCode  = '';
$old = ['first' => '', 'last' => '', 'nameAr' => '', 'email' => '', 'phone' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $old['first'] = sanitize($_POST['first_name'] ?? '');
    $old['last']  = sanitize($_POST['last_name'] ?? '');
    $old['nameAr'] = mb_substr(sanitize($_POST['full_name_ar'] ?? ''), 0, 150);
    $old['email'] = strtolower(sanitize($_POST['email'] ?? ''));
    $old['phone'] = sanitize($_POST['phone'] ?? '');
    $pass    = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    $strong = owPasswordStrong($pass);
    $lang   = (string) ($_POST['lang'] ?? '') === 'ar' ? 'ar' : 'en';        // the language the page was in
    $fullName = trim($old['first'] . ' ' . $old['last']);

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errCode = 'csrf';
    } elseif (owSignupLimited()) {
        $errCode = 'rate';
    } elseif ($old['first'] === '' || $old['email'] === '' || $old['phone'] === '') {
        $errCode = 'required';
    } elseif (owNameProblem($old['first'], true) !== '' || owNameProblem($old['last'], false) !== '' || owNameProblem($old['nameAr'], false) !== '') {
        $errCode = 'name_letters';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errCode = 'email';
    } elseif (!preg_match('/^[+0-9][0-9 \-()]{6,29}$/', $old['phone'])) {
        $errCode = 'phone';
    } elseif (!$strong) {
        $errCode = 'weak';
    } elseif ($pass !== $confirm) {
        $errCode = 'mismatch';
    } else {
        $stmt = getDB()->prepare('SELECT 1 FROM users WHERE LOWER(TRIM(email)) = :e LIMIT 1');
        $stmt->execute([':e' => $old['email']]);
        if ($stmt->fetchColumn()) {
            $errCode = 'exists';
        } else {
            $token   = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 48 * 60 * 60);   // the confirm link works for 48 hours (owner, 9 Nov 2026)
            $withLang = owHasColumn('users', 'preferred_lang');
            getDB()->prepare(
                'INSERT INTO users (email, password, full_name_en, full_name_ar, phone, role, is_verified, is_approved, verification_token, verification_expires' . ($withLang ? ', preferred_lang' : '') . ')
                 VALUES (:email,:pass,:name,:nar,:phone,"collector",0,0,:tok,:exp' . ($withLang ? ',:lang' : '') . ')'
            )->execute([
                ':email' => $old['email'], ':pass' => hashPassword($pass), ':name' => $fullName, ':nar' => $old['nameAr'],
                ':phone' => $old['phone'], ':tok' => $token, ':exp' => $expires,
            ] + ($withLang ? [':lang' => $lang] : []));
            $newBuyer = (int) getDB()->lastInsertId();
            owSignupCounted($newBuyer, 'collector');
            require_once __DIR__ . '/alert_lib.php';   // tell the admin (grouped, see alert_lib.php)
            owAdminAlert('buyer', 'New collector sign-up: ' . $fullName, 'مقتن جديد: ' . $fullName, 'admin.php?person=' . $newBuyer);
            if (is_file(__DIR__ . '/bashro_send.php')) { require_once __DIR__ . '/bashro_send.php'; owBashroSignup($newBuyer, 'buyer'); }   // off until Bashro accepts sign-ups

            $verifyUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? OW_SITE_HOST) . '/verify.php?token=' . $token;
            if (!owSendMail($old['email'], 'Confirm your email · تأكيد بريدك الإلكتروني', owVerifyEmailBody($verifyUrl), true)) {
                error_log('register_collector: verification email failed to ' . $old['email']);
            }
            $okCode = 'check_email';
            $old = ['first' => '', 'last' => '', 'nameAr' => '', 'email' => '', 'phone' => ''];
        }
    }
}

$ERR = [
    'csrf'=>['en'=>'Security check failed. Please try again.','ar'=>'فشل التحقق الأمني. حاول مرة أخرى.'],
    'rate'=>['en'=>'Too many new accounts from here. Please try again in an hour.','ar'=>'حسابات جديدة كثيرة من هنا. حاول مرة أخرى بعد ساعة.'],
    'name_letters'=>['en'=>'Please write your name in letters, not only numbers or symbols','ar'=>'يرجى كتابة اسمك بالحروف، لا بالأرقام أو الرموز فقط'],
    'required'=>['en'=>'Please fill in the required fields','ar'=>'يرجى تعبئة الحقول المطلوبة'],
    'email'=>['en'=>'Please enter a valid email address','ar'=>'يرجى إدخال بريد إلكتروني صالح'],
    'phone'=>['en'=>'Please enter a valid mobile number','ar'=>'يرجى إدخال رقم جوال صالح'],
    'weak'=>['en'=>'Password does not meet the requirements','ar'=>'كلمة المرور لا تستوفي الشروط'],
    'mismatch'=>['en'=>'Passwords do not match','ar'=>'كلمتا المرور غير متطابقتين'],
    'exists'=>['en'=>'An account with this email already exists','ar'=>'يوجد حساب بهذا البريد الإلكتروني بالفعل'],
];
$OK = ['check_email'=>['en'=>'Please check your email to verify your account.' . ' ' . OW_JUNK_HINT[0],'ar'=>'يرجى مراجعة بريدك لتفعيل حسابك.' . ' ' . OW_JUNK_HINT[1]]];
/* The exact boxes that are wrong (marked on the form) */
$bad = match ($errCode) {
    'required'        => array_keys(array_filter(['first_name' => $old['first'], 'email' => $old['email'], 'phone' => $old['phone']], fn($v) => $v === '')),
    'name_letters'    => array_keys(array_filter(['first_name' => owNameProblem($old['first'], true), 'last_name' => owNameProblem($old['last'], false), 'full_name_ar' => owNameProblem($old['nameAr'], false)], fn($v) => $v !== '')),
    'email', 'exists' => ['email'],
    'phone'           => ['phone'],
    'weak'            => ['password'],
    'mismatch'        => ['confirm'],
    default           => [],
};
$errEn = $errCode ? $ERR[$errCode]['en'] : ''; $errAr = $errCode ? $ERR[$errCode]['ar'] : '';
$okEn = $okCode ? $OK[$okCode]['en'] : ''; $okAr = $okCode ? $OK[$okCode]['ar'] : '';
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; owHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; owSeo(['en' => 'Join as a Collector', 'ar' => 'انضم كمقتن', 'desc_en' => 'Welcome. Real art made by real hands is waiting for you.', 'desc_ar' => 'أهلا بك. فن حقيقي بأيد حقيقية بانتظارك.', 'path' => 'register_collector.php']); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= owAsset('assets/css/ertssam.css') ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;min-height:100vh;background:var(--color-bg);font-family:var(--font-sans);overflow-x:hidden;}
</style>
</head>
<body class="ow-short-hero ow-join-form">
<?php require_once __DIR__ . '/studio_lib.php'; echo owStudioBackdrop('pink-palette');   /* the pink palette, whole (owner, 6 Nov 2026) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>
<?php include __DIR__ . "/nav.php"; ?>

<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-head"><h1 id="t-title">Join as a Collector</h1><p id="t-sub">Welcome. Real art made by real hands is waiting for you.</p></div>
    <div class="err-box" id="err" data-en="<?= e($errEn) ?>" data-ar="<?= e($errAr) ?>" style="display:<?= $errCode?'block':'none' ?>;"><?= e($errEn) ?></div>
    <div class="ok-box" id="ok" data-en="<?= e($okEn) ?>" data-ar="<?= e($okAr) ?>" style="display:<?= $okCode?'block':'none' ?>;"><?= e($okEn) ?></div>
    <form method="post" action="register_collector.php">
      <?= csrfField() ?>
      <input type="hidden" name="lang" id="f-lang" value="en">
      <div class="grid2">
        <div class="field<?= owBadField($bad, 'first_name') ?>"><label id="t-l-first" for="first_name">First name</label><input type="text" id="first_name" name="first_name"<?= owBadAttr($bad, 'first_name') ?> required value="<?= e($old['first']) ?>"></div>
        <div class="field<?= owBadField($bad, 'last_name') ?>"><label id="t-l-last" for="last_name">Last name</label><input type="text" id="last_name" name="last_name"<?= owBadAttr($bad, 'last_name') ?> value="<?= e($old['last']) ?>"></div>
      </div>
      <div class="field<?= owBadField($bad, 'full_name_ar') ?>"><label for="full_name_ar"><?= owBi('Your name in Arabic (optional)', 'اسمك بالعربية (اختياري)') ?></label><input type="text" id="full_name_ar" name="full_name_ar"<?= owBadAttr($bad, 'full_name_ar') ?> dir="rtl" maxlength="150" autocomplete="off" value="<?= e($old['nameAr']) ?>"></div>
      <div class="field<?= owBadField($bad, 'email') ?>"><label id="t-l-email" for="email">Email</label><input type="email" id="email" name="email"<?= owBadAttr($bad, 'email') ?> required value="<?= e($old['email']) ?>"></div>
      <div class="field<?= owBadField($bad, 'phone') ?>"><label id="t-l-phone" for="phone">Mobile number</label><input type="tel" id="phone" name="phone"<?= owBadAttr($bad, 'phone') ?> dir="ltr" required value="<?= e($old['phone']) ?>" placeholder="+966 5X XXX XXXX"></div>
      <div class="field<?= owBadField($bad, 'password') ?>"><label id="t-l-pass" for="password">Password</label><input type="password" id="password" name="password"<?= owBadAttr($bad, 'password') ?> required oninput="checkRules()">
        <ul class="pw-rules">
          <li id="r-len"><span class="mark">✓</span><span id="t-r-len">Minimum 8 characters</span></li>
          <li id="r-upper"><span class="mark">✓</span><span id="t-r-upper">At least one uppercase letter</span></li>
          <li id="r-num"><span class="mark">✓</span><span id="t-r-num">At least one number</span></li>
          <li id="r-spec"><span class="mark">✓</span><span id="t-r-spec">At least one special character (!@#$%^&*)</span></li>
        </ul>
      </div>
      <div class="field<?= owBadField($bad, 'confirm') ?>"><label id="t-l-confirm" for="confirm">Confirm password</label><input type="password" id="confirm" name="confirm"<?= owBadAttr($bad, 'confirm') ?> required></div>
      <p class="agree-note"><?= owBi('By joining you agree to our', 'بانضمامك فإنك توافق على') ?> <a href="terms.php" target="_blank" rel="noopener"><?= owBi('Terms of Use', 'شروط الاستخدام') ?></a> <?= owBi('and', 'و') ?> <a href="privacy.php" target="_blank" rel="noopener"><?= owBi('Privacy Policy', 'سياسة الخصوصية') ?></a>.</p>
      <button type="submit" class="btn btn-accent btn-block btn-submit" id="t-submit">Create My Account</button>
    </form>
    <div class="auth-foot"><span id="t-have">Already one of us?</span> <a class="link" href="login.php" id="t-login">Sign In</a></div>
  </div>
</div>

<script>
const T={
  en:{dir:'ltr',lb:'العربية',title:'Join as a Collector',sub:'Welcome. Real art made by real hands is waiting for you.',
    first:'First name',last:'Last name',email:'Email',phone:'Mobile number',pass:'Password',confirm:'Confirm password',
    rlen:'Minimum 8 characters',rupper:'At least one uppercase letter',rnum:'At least one number',rspec:'At least one special character (!@#$%^&*)',
    submit:'Create My Account',have:'Already one of us?',login:'Sign In',
    nav:{community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
      sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',login:'Sign In',reg:'Join Free'}},
  ar:{dir:'rtl',lb:'English',title:'انضم إلينا كمقتن',sub:'أهلا بك. فن حقيقي بأيد حقيقية بانتظارك.',
    first:'الاسم الأول',last:'اسم العائلة',email:'البريد الإلكتروني',phone:'رقم الجوال',pass:'كلمة المرور',confirm:'تأكيد كلمة المرور',
    rlen:'الحد الأدنى 8 أحرف',rupper:'حرف كبير واحد على الأقل',rnum:'رقم واحد على الأقل',rspec:'رمز خاص واحد على الأقل (!@#$%^&*)',
    submit:'أنشئ حسابي',have:'أنت معنا بالفعل؟',login:'تسجيل الدخول',
    nav:{community:'المجتمع',marketplace:'المعرض',explore:'الأساليب الفنية',support:'الدعم',
      sp1:'تواصل معنا',sp2:'كيف يعمل الموقع',sp3:'شروط الاستخدام',login:'تسجيل الدخول',reg:'انضم مجانا'}}
};
let L='en';
function checkRules(){const p=document.getElementById('password').value;const set=(id,ok)=>document.getElementById(id).classList.toggle('ok',ok);set('r-len',p.length>=8);set('r-upper',/[A-Z]/.test(p));set('r-num',/[0-9]/.test(p));set('r-spec',/[!@#$%^&*]/.test(p));}
function setTxt(id,v){const el=document.getElementById(id);if(el)el.textContent=v;}
function apply(l){
  {const fl=document.getElementById('f-lang');if(fl)fl.value=l;}
  const t=T[l];
  document.getElementById('html').lang=l;document.getElementById('html').setAttribute('dir',t.dir);
  document.documentElement.setAttribute('dir',t.dir);document.getElementById('topnav').setAttribute('dir',t.dir);
  document.getElementById('lb').textContent=t.lb;
  setTxt('t-title',t.title);setTxt('t-sub',t.sub);
  setTxt('t-l-first',t.first);setTxt('t-l-last',t.last);setTxt('t-l-email',t.email);setTxt('t-l-phone',t.phone);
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
