<?php
require_once 'config.php';
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/approval_lib.php';   // an approved artist's public profile changes wait for the admin

if (!isLoggedIn()) { header('Location: login.php'); exit; }
$uid = (int) $_SESSION['user_id'];

$err = '';
$ok  = false;

/* Load current profile */
$stmt = getDB()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $uid]);
$u = $stmt->fetch();
if (!$u) { header('Location: login.php'); exit; }
/* An approved artist's profile is public: changes to it wait for the admin's approval */
$holdForApproval = ($u['role'] ?? '') === 'artist' && (int) ($u['is_approved'] ?? 0) === 1 && erApprovalsReady();
$pendingProfile  = $holdForApproval ? erPendingChange('profile', $uid) : null;
if ($pendingProfile && array_keys($pendingProfile['data']) === ['signature']) $pendingProfile = null;   // only a certificate signature waits (signature.php), not a profile change

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid CSRF token'); }

    $isArtist = ($u['role'] ?? '') === 'artist';
    /* the public name (what visitors see) is its own field; the full names are private (owner, 13 Nov 2026) */
    $pubName = $isArtist ? sanitize($_POST['artist_name'] ?? '') : (string) ($u['artist_name'] ?? '');
    $nameEn = sanitize($_POST['full_name_en'] ?? '');
    $nameAr = sanitize($_POST['full_name_ar'] ?? '');
    $bioEn  = trim((string) ($_POST['bio_en'] ?? ''));
    $bioAr  = trim((string) ($_POST['bio_ar'] ?? ''));
    $city   = sanitize($_POST['city'] ?? '');
    $phone  = sanitize($_POST['phone'] ?? '');
    /* links: only real web addresses (a bare @name becomes the full address) */
    [$ig, $igOk]   = erSafeLink((string) ($_POST['instagram'] ?? ''), 'instagram');
    [$tw, $twOk]   = erSafeLink((string) ($_POST['twitter'] ?? ''), 'twitter');
    [$web, $webOk] = erSafeLink((string) ($_POST['website'] ?? ''), 'web');
    $country = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F<>"]/u', ' ', (string) ($_POST['country'] ?? ''))), 0, 80);
    $country = erCountryEn($country);   // an Arabic country name from the list is saved in English, like before
    $styleChoices = erStyleChoices();
    $styles = array_slice(array_values(array_filter((array) ($_POST['art_styles'] ?? []), fn($x) => is_string($x) && isset($styleChoices[$x]))), 0, 8);
    /* a style the artist chose before it was hidden (owner, 8 Nov 2026) is kept, not lost on save */
    if (!erMoreStylesOn()) $styles = array_slice(array_values(array_unique(array_merge($styles, array_intersect(explode(',', (string) ($u['art_styles'] ?? '')), ER_MORE_STYLES)))), 0, 8);

    $hasPhoto = !empty($_FILES['profile_picture']['name']);

    if ($isArtist && $pubName === '') {
        $err = 'pubname';
    } elseif ($nameEn === '') {
        $err = 'name';
    } elseif (($isArtist && erNameProblem($pubName, true) !== '') || erNameProblem($nameEn, true) !== '' || erNameProblem($nameAr, false) !== '') {
        $err = 'name_letters';
    } elseif (!$igOk || !$twOk || !$webOk) {
        $err = 'link';
    } elseif ($phone !== '' && !preg_match('/^[+0-9][0-9 \-()]{6,29}$/', $phone)) {
        $err = 'phone';
    } elseif ($hasPhoto && !validateUpload($_FILES['profile_picture'])['ok']) {
        $err = 'photo';
    } else {
        $picRel = $u['profile_picture'];
        if ($holdForApproval) {
            /* the new photo is saved but not shown until approved (the approved one stays) */
            $newPic = (string) ($pendingProfile['data']['profile_picture'] ?? '');
            if ($hasPhoto) {
                /* redrawn without hidden data such as the phone's GPS location (security review, 15 Dec 2026) */
                require_once __DIR__ . '/artwork_lib.php';
                if (!is_dir(__DIR__ . '/uploads/profiles/')) { @mkdir(__DIR__ . '/uploads/profiles/', 0755, true); }
                $stored = erStoreImage($_FILES['profile_picture'], 'uploads/profiles/', true);
                if ($stored['ok']) $newPic = (string) $stored['path'];
            }
            $want = ['full_name_en' => $nameEn, 'full_name_ar' => $nameAr, 'artist_name' => $pubName, 'bio_en' => $bioEn, 'bio_ar' => $bioAr,
                     'city' => $city, 'instagram' => $ig, 'twitter' => $tw, 'website' => $web];
            if (erHasColumn('users', 'country')) { $want['country'] = $country !== '' ? $country : null; $want['art_styles'] = $styles ? implode(',', $styles) : null; }
            if ($newPic !== '' && $newPic !== (string) $u['profile_picture']) $want['profile_picture'] = $newPic;
            $diff = [];
            foreach ($want as $k => $v) if ((string) $v !== (string) ($u[$k] ?? '')) $diff[$k] = $v;
            /* the phone number is private (never shown to visitors), so it is saved straight away */
            getDB()->prepare('UPDATE users SET phone = :p WHERE id = :id')->execute([':p' => $phone, ':id' => $uid]);
            $sent = false;
            if ($diff) {
                $sent = erSubmitChange($uid, 'profile', $uid, $diff);
            } elseif ($pendingProfile && array_key_exists('signature', $pendingProfile['data'])) {   // the waiting signature stays waiting
                getDB()->prepare('UPDATE pending_changes SET data = :d WHERE id = :id')->execute([':d' => json_encode(['signature' => $pendingProfile['data']['signature']]), ':id' => (int) $pendingProfile['id']]);
                if (!empty($pendingProfile['data']['profile_picture'])) erDeletePendingFile((string) $pendingProfile['data']['profile_picture']);
            } elseif ($pendingProfile) {
                getDB()->prepare("UPDATE pending_changes SET status = 'replaced', decided_at = NOW() WHERE id = :id")->execute([':id' => (int) $pendingProfile['id']]);
                if (!empty($pendingProfile['data']['profile_picture'])) erDeletePendingFile((string) $pendingProfile['data']['profile_picture']);
            }
            erLog('profile_update', 'user', $uid, $sent ? 'waiting' : '', ['type' => 'artist', 'id' => $uid]);
            header('Location: artist_studio.php?done=' . ($sent ? 'waiting' : 'saved'));
            exit;
        }
        if ($hasPhoto) {
            require_once __DIR__ . '/artwork_lib.php';   // redrawn without hidden data such as GPS (security review, 15 Dec 2026)
            if (!is_dir(__DIR__ . '/uploads/profiles/')) { @mkdir(__DIR__ . '/uploads/profiles/', 0755, true); }
            $stored = erStoreImage($_FILES['profile_picture'], 'uploads/profiles/', true);
            if ($stored['ok']) {
                // remove the old local picture
                if ($picRel && strpos($picRel, 'uploads/profiles/') === 0 && is_file(__DIR__ . '/' . $picRel)) {
                    @unlink(__DIR__ . '/' . $picRel);
                }
                $picRel = (string) $stored['path'];
            }
        }

        getDB()->prepare(
            'UPDATE users SET
                full_name_en = :nen, full_name_ar = :nar, artist_name = :aname,
                bio_en = :ben, bio_ar = :bar, city = :city, phone = :phone,
                instagram = :ig, twitter = :tw, website = :web,
                profile_picture = :pic
             WHERE id = :id'
        )->execute([
            ':nen' => $nameEn, ':nar' => $nameAr, ':aname' => $pubName,
            ':ben' => $bioEn, ':bar' => $bioAr, ':city' => $city, ':phone' => $phone,
            ':ig' => $ig, ':tw' => $tw, ':web' => $web, ':pic' => $picRel,
            ':id' => $uid,
        ]);

        if (erHasColumn('users', 'country')) {
            getDB()->prepare('UPDATE users SET country = :c, art_styles = :s WHERE id = :id')
                   ->execute([':c' => $country !== '' ? $country : null, ':s' => $styles ? implode(',', $styles) : null, ':id' => $uid]);
        }
        erLog('profile_update', 'user', $uid, '', ['type' => erActorType($u['role'] ?? ''), 'id' => $uid]);
        $dash = dashboardUrl($u['role'] ?? '');
        $sep  = strpos($dash, '?') !== false ? '&' : '?';
        header('Location: ' . $dash . $sep . 'saved=1');
        exit;
    }
}

/* show the waiting version in the form, so the artist keeps editing that one */
if ($pendingProfile && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $u = array_merge($u, $pendingProfile['data']);
$val = fn($k) => e((string) ($u[$k] ?? ''));
?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Profile · ERTSSAM</title>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
/* Edit profile — layout only; card, fields, buttons and messages come from ertssam.css */
.page{position:relative;z-index:10;width:100%;max-width:760px;margin:0 auto;padding:calc(var(--nav-h) + var(--space-xl)) var(--space-lg) var(--space-2xl);}
.head{margin-bottom:var(--space-md);}
.head h1{font-size:var(--fs-section);margin:0 0 4px;}
.head p{margin:0;}
.avatar-row{display:flex;align-items:center;gap:var(--space-sm);margin-bottom:var(--space-md);}
.avatar-row > div:last-child{flex:1;min-width:0;}
.avatar-row input[type=file]{width:100%;}
.avatar-prev{width:84px;height:84px;border-radius:50%;background-size:cover;background-position:center;background-color:var(--color-artist);display:flex;align-items:center;justify-content:center;color:var(--color-on-primary);font-size:30px;font-weight:700;flex-shrink:0;}
.style-pick{border:0;padding:0;margin:0 0 var(--space-sm);}
.style-pick legend{font-size:var(--fs-label);font-weight:700;color:var(--color-dark);margin-bottom:6px;}
.style-chips{display:flex;flex-wrap:wrap;gap:6px;max-height:220px;overflow-y:auto;padding:2px;}
.style-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1px solid var(--color-border-strong);border-radius:var(--radius-pill);font-size:var(--fs-caption);font-weight:600;cursor:pointer;background:var(--color-surface);}
.style-chip input{margin:0;}
.style-chip:has(input:checked){background:var(--color-dark);border-color:var(--color-dark);color:var(--color-on-dark);}
.wait-note{font-size:15px;line-height:1.6;color:var(--color-dark);background:var(--color-tint-blue);border:1px solid rgba(var(--rgb-accent),0.2);border-radius:var(--radius-input);padding:12px 16px;margin:0 0 var(--space-md);}
.actions{display:flex;flex-wrap:wrap;gap:var(--space-sm);margin-top:var(--space-xs);}
@media(max-width:768px){.page{padding:calc(var(--nav-h) + var(--space-md)) var(--space-sm) var(--space-xl);}}
</style>
</head>
<body>
<div class="bg-wrap"></div>
<div class="overlay"></div>

<?php include __DIR__ . "/nav.php"; ?>

<div class="page" id="pg">
  <div class="head">
    <h1 id="t-title">Edit Profile</h1>
    <p id="t-sub">Update your public artist profile</p>
  </div>

  <div class="card">
    <?php if ($err): ?>
      <div class="err-box" id="err"
           data-en="<?= $err==='pubname' ? 'Please enter your public name. It is the name visitors see.' : ($err==='name' ? 'Please enter your name' : ($err==='phone' ? 'Please enter a valid phone number' : ($err==='name_letters' ? 'Please write your name in letters, not only numbers or symbols' : ($err==='link' ? 'Please check your links. Use a full web address, like https://instagram.com/yourname.' : 'Profile picture must be a JPG or PNG under 5 MB')))) ?>"
           data-ar="<?= $err==='pubname' ? 'يرجى إدخال اسمك العام، وهو الاسم الذي يراه الزوار' : ($err==='name' ? 'يرجى إدخال اسمك' : ($err==='phone' ? 'يرجى إدخال رقم هاتف صالح' : ($err==='name_letters' ? 'يرجى كتابة الاسم بالحروف، لا بالأرقام أو الرموز فقط' : ($err==='link' ? 'يرجى مراجعة الروابط. استخدم عنوانا كاملا مثل https://instagram.com/yourname.' : 'يجب أن تكون الصورة الشخصية بصيغة JPG أو PNG وأقل من 5 ميجابايت')))) ?>">
      </div>
    <?php endif; ?>

    <?php if ($pendingProfile): ?>
      <div class="ok-box" role="status"><?= erBi('Your last profile changes are waiting for approval. Visitors still see your approved profile. Saving again replaces the waiting changes.', 'تعديلات ملفك الأخيرة بانتظار الموافقة. ما زال الزوار يرون ملفك المعتمد. الحفظ مرة أخرى يستبدل التعديلات المنتظرة.') ?></div>
    <?php elseif ($holdForApproval): ?>
      <p class="wait-note">⏳ <?= erBi('Your profile is public. Changes to your photo, names, bio, city, styles or links wait for the team’s approval before visitors see them. Your phone number is private and saves straight away.', 'ملفك ظاهر للزوار. التعديلات على الصورة أو الاسم أو النبذة أو المدينة أو الأساليب أو الروابط تنتظر موافقة الفريق قبل أن يراها الزوار. رقم هاتفك خاص ويُحفظ فورا.') ?></p>
    <?php endif; ?>

    <form method="post" action="edit_profile.php" enctype="multipart/form-data">
      <?= csrfField() ?>

      <div class="avatar-row">
        <?php if (!empty($u['profile_picture'])): ?>
          <div class="avatar-prev" id="avPrev" style="background-image:url('<?= $val('profile_picture') ?>');"></div>
        <?php else: ?>
          <div class="avatar-prev" id="avPrev"><?= e(mb_strtoupper(mb_substr($u['full_name_en'] ?: 'A',0,1))) ?></div>
        <?php endif; ?>
        <div style="flex:1;">
          <label id="t-l-photo" class="label" style="display:block;margin-bottom:var(--space-xs);">Profile picture (JPG/PNG, max 5MB)</label>
          <input type="file" name="profile_picture" accept="image/jpeg,image/png" onchange="previewPhoto(this)">
        </div>
      </div>

      <?php if (($u['role'] ?? '') === 'artist'): ?>
      <div class="field"><label id="t-l-pub" for="p-pub">Public name: shown to visitors</label><input type="text" id="p-pub" name="artist_name" dir="auto" required maxlength="100" autocomplete="nickname" value="<?= $val('artist_name') ?>"></div>
      <?php endif; ?>
      <div class="grid2">
        <div class="field"><label id="t-l-nen"><?= ($u['role'] ?? '') === 'artist' ? 'Full name in English: private' : 'Artist name (English)' ?></label><input type="text" name="full_name_en" required value="<?= $val('full_name_en') ?>"></div>
        <div class="field"><label id="t-l-nar"><?= ($u['role'] ?? '') === 'artist' ? 'Full name in Arabic: private' : 'Artist name (Arabic)' ?></label><input type="text" name="full_name_ar" dir="rtl" autocomplete="off" value="<?= e(erRealName($u['full_name_ar'] ?? '')) ?>"></div>
      </div>

      <div class="grid2">
        <div class="field"><label id="t-l-city">City</label><input type="text" name="city" value="<?= $val('city') ?>"></div>
        <div class="field"><label id="t-l-phone">Phone number</label><input type="tel" name="phone" dir="ltr" value="<?= $val('phone') ?>"></div>
      </div>

      <?php if (erHasColumn('users', 'country')): $myStyles = array_filter(explode(',', (string) ($u['art_styles'] ?? ''))); ?>
      <div class="field"><label for="p-country"><?= erBi('Country', 'الدولة') ?></label>
        <input id="p-country" type="text" name="country" maxlength="80" list="countries" autocomplete="country-name" value="<?= $val('country') ?>">
        <datalist id="countries"><?php require_once __DIR__ . '/lang_lib.php'; foreach (ER_COUNTRIES as $cEn => $cAr): ?><option value="<?= e(erIsAr() ? $cAr : $cEn) ?>"><?php endforeach; ?></datalist></div>
      <?php if (($u['role'] ?? '') === 'artist'): ?>
      <fieldset class="field style-pick"><legend><?= erBi('My art styles (up to 8)', 'أساليبي الفنية (حتى 8)') ?></legend>
        <div class="style-chips">
        <?php foreach (erStyleChoices() as $sid => $sl): ?>
          <label class="style-chip"><input type="checkbox" name="art_styles[]" value="<?= e($sid) ?>"<?= in_array($sid, $myStyles, true) ? ' checked' : '' ?>><span><?= erBi($sl['en'], $sl['ar']) ?></span></label>
        <?php endforeach; ?>
        </div></fieldset>
      <?php endif; ?>
      <?php endif; ?>

      <div class="field"><label id="t-l-ben">Bio (English)</label><textarea name="bio_en"><?= $val('bio_en') ?></textarea></div>
      <div class="field"><label id="t-l-bar">Bio (Arabic)</label><textarea name="bio_ar" dir="rtl"><?= $val('bio_ar') ?></textarea></div>

      <div class="grid2">
        <div class="field"><label id="t-l-ig">Instagram</label><input type="text" name="instagram" dir="ltr" value="<?= $val('instagram') ?>" placeholder="https://instagram.com/…"></div>
        <div class="field"><label id="t-l-tw">Twitter / X</label><input type="text" name="twitter" dir="ltr" value="<?= $val('twitter') ?>" placeholder="https://x.com/…"></div>
      </div>
      <div class="field"><label id="t-l-web">Website</label><input type="text" name="website" dir="ltr" value="<?= $val('website') ?>" placeholder="https://…"></div>

      <div class="actions">
        <button type="submit" class="btn btn-primary" id="t-save">Save Changes</button>
        <a class="btn btn-secondary" href="<?= e(dashboardUrl($u['role'] ?? '')) ?>" id="t-cancel">Cancel</a>
      </div>
    </form>
    <?php if (($u['role'] ?? '') === 'artist'): require_once __DIR__ . '/sig_lib.php'; ?>
    <div class="sig-link" style="margin-top:var(--space-md);padding-top:var(--space-md);border-top:1px solid var(--color-border);display:flex;flex-wrap:wrap;gap:var(--space-xs);align-items:center;justify-content:space-between">
      <span><b><span class="bi-en">My signature for certificates</span><span class="bi-ar">توقيعي على الشهادات</span></b><br><span class="bi-en"><?= erSigExists((string) $u['id']) ? 'Saved. It appears on all your certificates.' : 'Not drawn yet. Draw it once with your finger or mouse.' ?></span><span class="bi-ar"><?= erSigExists((string) $u['id']) ? 'محفوظ، ويظهر على كل شهاداتك' : 'لم يُرسم بعد. ارسمه مرة واحدة بإصبعك أو بالفأرة.' ?></span></span>
      <a class="btn btn-secondary btn-sm" href="signature.php"><span class="bi-en"><?= erSigExists((string) $u['id']) ? 'Change signature' : 'Draw my signature' ?></span><span class="bi-ar"><?= erSigExists((string) $u['id']) ? 'غيّر التوقيع' : 'ارسم توقيعي' ?></span></a>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
function previewPhoto(inp){
  if(inp.files && inp.files[0]){
    var r=new FileReader();
    r.onload=function(e){var p=document.getElementById('avPrev');p.textContent='';p.style.backgroundImage="url('"+e.target.result+"')";};
    r.readAsDataURL(inp.files[0]);
  }
}
const T={
  en:{dir:'ltr',lb:'العربية',title:'Edit Profile',sub:'Update your public artist profile',
    photo:'Profile picture (JPG/PNG, max 5MB)',<?php if (($u['role'] ?? '') === 'artist'): ?>pub:'Public name: shown to visitors',nen:'Full name in English: private',nar:'Full name in Arabic: private',<?php else: ?>nen:'Artist name (English)',nar:'Artist name (Arabic)',<?php endif; ?>
    city:'City',phone:'Phone number',ben:'Bio (English)',bar:'Bio (Arabic)',ig:'Instagram',tw:'Twitter / X',web:'Website',
    save:'Save Changes',cancel:'Cancel',
    nav:{community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
      sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',login:'Sign In',reg:'Join Free'}},
  ar:{dir:'rtl',lb:'English',title:'تعديل الملف الشخصي',sub:'حدّث ملفك الشخصي العام كفنان',
    photo:'الصورة الشخصية (JPG/PNG، بحد أقصى 5 ميجابايت)',<?php if (($u['role'] ?? '') === 'artist'): ?>pub:'الاسم العام: يظهر للزوار',nen:'الاسم الكامل بالإنجليزية: خاص',nar:'الاسم الكامل بالعربية: خاص',<?php else: ?>nen:'اسم الفنان (بالإنجليزية)',nar:'اسم الفنان (بالعربية)',<?php endif; ?>
    city:'المدينة',phone:'رقم الهاتف',ben:'نبذة (بالإنجليزية)',bar:'نبذة (بالعربية)',ig:'إنستغرام',tw:'تويتر / X',web:'الموقع الإلكتروني',
    save:'حفظ التغييرات',cancel:'إلغاء',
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
  setTxt('t-title',t.title);setTxt('t-sub',t.sub);
  setTxt('t-l-photo',t.photo);if(t.pub)setTxt('t-l-pub',t.pub);setTxt('t-l-nen',t.nen);setTxt('t-l-nar',t.nar);
  setTxt('t-l-city',t.city);setTxt('t-l-phone',t.phone);setTxt('t-l-ben',t.ben);setTxt('t-l-bar',t.bar);
  setTxt('t-l-ig',t.ig);setTxt('t-l-tw',t.tw);setTxt('t-l-web',t.web);
  setTxt('t-save',t.save);setTxt('t-cancel',t.cancel);
  const err=document.getElementById('err');if(err){const v=l==='ar'?err.dataset.ar:err.dataset.en;if(v)err.textContent=v;}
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
