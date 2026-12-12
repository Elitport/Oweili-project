<?php
/* =====================================================================
 *  register_museum.php — a museum registers ITSELF on ERTSSAM (owner,
 *  11 Dec 2026), like the art institute sign-up. The account waits until
 *  the owner approves it (Admin → Waiting for approval, with the documents).
 *  Asks for: the museum's name (English and Arabic), legal name, city (Saudi
 *  cities), contact person, email, phone, password; the registration
 *  (Commercial Register OR an official letter or licence: number and upload);
 *  the Saudi National Address certificate and 2 to 5 photos of the museum
 *  (encrypted, identity_lib.php); the official website or social link (only
 *  for the owner's review, never shown); its place on the Art Map (or "not
 *  listed yet"); the ticks "I confirm these documents are valid and mine" and
 *  the documents-keeping tick (the same rule as institutes).
 *  Museum tickets are a separate switch and stay as they are.
 *  Tables: users (role museum), museum_signups, identity_checks, identity_photos, activity_log
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/booking_lib.php';   // owBookTop / owBookBottom (the page frame)
require_once __DIR__ . '/museum_lib.php';
require_once __DIR__ . '/identity_lib.php';
if (!owMuseumSignupReady() || !owIdReady()) { require_once __DIR__ . '/page_cache.php'; http_response_code(404); require __DIR__ . '/404.php'; exit; }
$err = null; $ok = false; $bad = [];
$v = ['name_en' => '', 'name_ar' => '', 'legal_name' => '', 'city' => '', 'person' => '', 'email' => '', 'phone' => '', 'link' => '', 'reg_type' => '', 'reg_number' => '', 'place' => ''];
$places = owMuseumPlaceChoices();
$placeIds = array_map(fn($p) => (string) $p['id'], $places);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($v as $k => $_) $v[$k] = mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) ($_POST[$k] ?? ''))), 0, $k === 'link' ? 300 : 200);
    $v['email'] = strtolower($v['email']);
    $v['reg_number'] = strtoupper(preg_replace('/\s+/', '', strtr($v['reg_number'], ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])));
    $pass = (string) ($_POST['password'] ?? ''); $confirm = (string) ($_POST['confirm'] ?? '');
    $fail = function (array $msg, string ...$fields) use (&$err, &$bad) { if (!$err) { $err = $msg; $bad = $fields; } };
    $postTooBig = empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    if ($postTooBig) $fail(['The files are too large together. Each document can be up to 10 MB.', 'الملفات كبيرة جدا معا. حجم كل مستند حتى 10 ميغابايت.']);
    elseif (!verifyCsrf($_POST['csrf_token'] ?? null)) $fail(['Security check failed. Please try again.', 'فشل التحقق الأمني. حاول مرة أخرى.']);
    elseif (($_POST['website_hp'] ?? '') !== '') $fail(['Please try again', 'حاول مرة أخرى']);
    elseif (owSignupLimited()) $fail(['Too many new accounts from here. Please try again in an hour.', 'حسابات جديدة كثيرة من هنا. حاول مرة أخرى بعد ساعة.']);
    if (!$err) {
        if ($v['name_en'] === '' || $v['name_ar'] === '') $fail(['Please write the museum’s name in English and Arabic', 'يرجى كتابة اسم المتحف بالإنجليزية والعربية'], 'name_en', 'name_ar');
        elseif ($v['legal_name'] === '') $fail(['Please write the legal name, as in your registration', 'يرجى كتابة الاسم النظامي كما في التسجيل'], 'legal_name');
        elseif (!isset(OW_SA_CITIES[$v['city']])) $fail(['Please choose your city', 'يرجى اختيار مدينتك'], 'city');
        elseif ($v['person'] === '' || owNameProblem($v['person'], true) !== '') $fail(['Please write the contact person’s name in letters', 'يرجى كتابة اسم المسؤول بالحروف'], 'person');
        elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $fail(['Please enter a valid email address', 'يرجى إدخال بريد إلكتروني صالح'], 'email');
        elseif (!preg_match('/^[+0-9][0-9 \-()]{6,29}$/', $v['phone'])) $fail(['Please enter a valid phone number', 'يرجى إدخال رقم هاتف صالح'], 'phone');
        elseif (!isset(OW_MUSEUM_REG_TYPES[$v['reg_type']])) $fail(['Please choose the type of registration', 'يرجى اختيار نوع التسجيل'], 'reg_type');
        elseif ($v['reg_type'] === 'cr' && !preg_match('/^[0-9]{10}$/', $v['reg_number'])) $fail(['The Commercial Register number has 10 digits', 'رقم السجل التجاري من 10 أرقام'], 'reg_number');
        elseif ($v['reg_type'] === 'letter' && !preg_match('/^[A-Z0-9\-\/]{3,30}$/', $v['reg_number'])) $fail(['Please write the number of the letter or licence', 'يرجى كتابة رقم الخطاب أو الترخيص'], 'reg_number');
        elseif (!owSafeLink($v['link'], 'web')[1]) $fail(['Please add your official website or a social link (a full web address)', 'يرجى إضافة الموقع الرسمي أو رابط حساب تواصل (عنوان كامل)'], 'link');
        elseif ($v['place'] !== 'none' && !in_array($v['place'], $placeIds, true)) $fail(['Please choose your museum on the Art Map, or “Not listed yet”', 'يرجى اختيار متحفك على وجهات، أو «غير مدرج بعد»'], 'place');
        elseif (empty($_FILES['reg_file']['name'])) $fail(['Please upload the registration document (PDF or photo)', 'يرجى رفع مستند التسجيل (PDF أو صورة)'], 'reg_file');
        elseif (empty($_FILES['address_file']['name'])) $fail(['Please upload your Saudi National Address certificate (PDF or photo)', 'يرجى رفع شهادة العنوان الوطني (PDF أو صورة)'], 'address_file');
        elseif (count(owIdFileList($_FILES, 'place_photos')) < 2 || count(owIdFileList($_FILES, 'place_photos')) > 5) $fail(['Please add 2 to 5 photos of the museum', 'يرجى إضافة 2 إلى 5 صور للمتحف'], 'place_photos');
        elseif (!isset($_POST['docs_ok'])) $fail(['Please confirm the documents are valid and yours', 'يرجى تأكيد أن المستندات سارية وتخصك'], 'docs_ok');
        elseif (!isset($_POST['id_consent'])) $fail(['Please tick that ERTSSAM may keep your documents', 'يرجى الموافقة على احتفاظ ارتسام بمستنداتك'], 'id_consent');
        elseif (!owPasswordStrong($pass)) $fail(['The password needs at least 8 characters, with a capital letter, a number and a symbol', 'كلمة المرور تحتاج 8 أحرف على الأقل، فيها حرف كبير ورقم ورمز'], 'password');
        elseif ($pass !== $confirm) $fail(['Passwords do not match', 'كلمتا المرور غير متطابقتين'], 'confirm');
    }
    if (!$err) {
        $st = getDB()->prepare('SELECT 1 FROM users WHERE LOWER(TRIM(email)) = :e LIMIT 1'); $st->execute([':e' => $v['email']]);
        if ($st->fetchColumn()) $fail(['An account with this email already exists', 'يوجد حساب بهذا البريد الإلكتروني بالفعل'], 'email');
    }
    /* the files, only once everything else is right */
    $regFile = ''; $idFiles = ['address' => '', 'photos' => []];
    if (!$err) {
        $r = owInstDocStore($_FILES['reg_file']);
        if (!$r['ok']) $fail($r['err'] ?? ['Please upload the registration document (PDF or photo)', 'يرجى رفع مستند التسجيل (PDF أو صورة)'], 'reg_file'); else $regFile = $r['name'];
    }
    if (!$err) {
        $r = owIdStoreFile($_FILES['address_file'], true);
        if (!$r['ok']) $fail($r['err'] ?? ['Please upload your Saudi National Address certificate (PDF or photo)', 'يرجى رفع شهادة العنوان الوطني (PDF أو صورة)'], 'address_file'); else $idFiles['address'] = $r['name'];
    }
    foreach ($err ? [] : owIdFileList($_FILES, 'place_photos') as $pf) {
        $r = owIdStoreFile($pf, false);
        if (!$r['ok']) { $fail($r['err'] ?? ['Please add 2 to 5 photos (JPG, PNG or WebP)', 'يرجى إضافة 2 إلى 5 صور (JPG أو PNG أو WebP)'], 'place_photos'); break; }
        $idFiles['photos'][] = $r['name'];
    }
    $drop = function () use (&$idFiles, &$regFile) { if ($regFile !== '') owInstDocDelete($regFile); owIdDeleteFile($idFiles['address']); foreach ($idFiles['photos'] as $f) owIdDeleteFile($f); };
    if ($err) $drop();
    else {
        $db = getDB();
        $token = bin2hex(random_bytes(32));
        $lang = owIsAr() ? 'ar' : 'en';
        $withLang = owHasColumn('users', 'preferred_lang');
        $link = owSafeLink($v['link'], 'web')[0];
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO users (email, password, full_name_en, full_name_ar, phone, role, is_verified, is_approved, verification_token, verification_expires' . ($withLang ? ', preferred_lang' : '') . ')
                          VALUES (:e, :p, :n, :na, :ph, "museum", 0, 0, :t, :x' . ($withLang ? ', :l' : '') . ')')
               ->execute([':e' => $v['email'], ':p' => hashPassword($pass), ':n' => $v['person'], ':na' => '', ':ph' => $v['phone'], ':t' => $token,
                          ':x' => date('Y-m-d H:i:s', time() + 48 * 3600)] + ($withLang ? [':l' => $lang] : []));
            $uid = (int) $db->lastInsertId();
            $db->prepare('INSERT INTO museum_signups (user_id, name_en, name_ar, legal_name, city_en, city_ar, contact_person, phone, reg_type, reg_number, reg_file, review_link, place_id, docs_confirmed_at)
                          VALUES (:u, :ne, :na, :ln, :ce, :ca, :cp, :ph, :rt, :rn, :rf, :lk, :pl, NOW())')
               ->execute([':u' => $uid, ':ne' => $v['name_en'], ':na' => $v['name_ar'], ':ln' => $v['legal_name'], ':ce' => $v['city'], ':ca' => OW_SA_CITIES[$v['city']],
                          ':cp' => $v['person'], ':ph' => $v['phone'], ':rt' => $v['reg_type'], ':rn' => $v['reg_number'], ':rf' => $regFile, ':lk' => $link,
                          ':pl' => $v['place'] === 'none' ? null : (int) $v['place']]);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack(); error_log('register_museum: ' . $e->getMessage());
            $drop();
            $err = ['Something went wrong. Please try again.', 'حدث خطأ. حاول مرة أخرى.'];
        }
        if (!$err) {
            owIdSaveInstitute($uid, $v['person'], $v['email'], $idFiles['address'], $idFiles['photos'], $link, 'museum');
            owSignupCounted($uid, 'museum');
            owLog('museum_signup', 'user', $uid, $v['name_en'], ['type' => 'museum', 'id' => $uid]);
            require_once __DIR__ . '/alert_lib.php';
            owAdminAlert('museum', 'New museum sign-up: ' . $v['name_en'], 'متحف جديد: ' . $v['name_ar'], 'admin.php#museums-waiting');
            owSendMail($v['email'], 'Confirm your email · تأكيد بريدك الإلكتروني', owVerifyEmailBody(owSiteBase() . '/verify.php?token=' . $token), true);
            $ok = true;
        }
    }
}
$ba = fn(string $f) => in_array($f, $bad, true) ? ' aria-invalid="true"' : '';
$bf = fn(string $f) => in_array($f, $bad, true) ? ' has-error' : '';
owBookTop('Join as a museum', 'انضم كمتحف', 'register_museum.php', false, '
.ri-sec{margin:var(--space-md) 0 var(--space-xs);font-size:18px;color:var(--color-dark);}
.ri-note{font-size:var(--fs-caption);color:var(--color-body);margin:0 0 var(--space-sm);line-height:1.7;}
.ri-radios{display:flex;flex-wrap:wrap;gap:8px 18px;margin:0 0 var(--space-sm);border:0;padding:0;}
.ri-radios legend{font-size:var(--fs-label);font-weight:700;color:var(--color-dark);margin-bottom:6px;padding:0;}
.ri-radios label{display:flex;gap:8px;align-items:center;font-size:15px;min-height:44px;}
.ri-check{display:flex;gap:8px;align-items:flex-start;margin:var(--space-sm) 0;font-size:15px;min-height:44px;}
.ri-check input{margin-top:4px;}
.ri-private{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border-radius:12px;background:var(--color-surface-2);font-size:14px;line-height:1.7;color:var(--color-dark);margin:0 0 var(--space-sm);}
.has-error input,.has-error select,.has-error textarea{border-color:var(--color-primary-dark);border-width:2px;}
', false, 'role-institute', 'pink-palette');
?>
<div class="d-wrap"><header class="d-head">
  <h1><?= owBi('Join as a museum', 'انضم كمتحف') ?></h1>
  <p><?= owBi('Show your museum on the Art Map and keep its details up to date from your own dashboard', 'اعرض متحفك على وجهات وحدّث بياناته من لوحتك الخاصة') ?></p>
</header></div>
<?php if ($ok): ?>
  <div class="card"><div class="alert alert-ok" role="status"><?= owBi('Thank you! Please confirm your email. We will review your museum and its documents and let you know.' . ' ' . OW_JUNK_HINT[0], 'شكرا لك! يرجى تأكيد بريدك. سنراجع متحفك ومستنداته ونبلغك.' . ' ' . OW_JUNK_HINT[1]) ?></div></div>
<?php else: ?>
<?php if ($err): ?><div class="alert alert-error" role="alert"><?= owBi($err[0], $err[1]) ?></div><?php endif; ?>
<form method="post" action="register_museum.php" class="card" enctype="multipart/form-data" novalidate><?= csrfField() ?>
  <p class="ri-note"><?= owBi('Every museum is reviewed by the ERTSSAM team before its account opens', 'يراجع فريق ارتسام كل متحف قبل فتح حسابه') ?></p><?php /* moved from the title, so the four Join forms start at the same height (owner, 12 Dec 2026) */ ?>
  <div style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap" aria-hidden="true"><input name="website_hp" tabindex="-1" autocomplete="off"></div>

  <h2 class="ri-sec"><?= owBi('Your museum', 'متحفك') ?></h2>
  <div class="g2">
    <div class="field<?= $bf('name_en') ?>"><label for="rm-ne"><?= owBi('Museum name (English)', 'اسم المتحف (بالإنجليزية)') ?></label><input id="rm-ne" name="name_en" required maxlength="200" dir="ltr" value="<?= e($v['name_en']) ?>"<?= $ba('name_en') ?>></div>
    <div class="field<?= $bf('name_ar') ?>"><label for="rm-na"><?= owBi('Museum name (Arabic)', 'اسم المتحف (بالعربية)') ?></label><input id="rm-na" name="name_ar" required maxlength="200" dir="rtl" value="<?= e($v['name_ar']) ?>"<?= $ba('name_ar') ?>></div>
    <div class="field<?= $bf('legal_name') ?>"><label for="rm-ln"><?= owBi('Legal name, as in your registration', 'الاسم النظامي كما في التسجيل') ?></label><input id="rm-ln" name="legal_name" required maxlength="200" dir="auto" value="<?= e($v['legal_name']) ?>"<?= $ba('legal_name') ?>></div>
    <div class="field<?= $bf('city') ?>"><label for="rm-city"><?= owBi('City (Saudi Arabia)', 'المدينة (المملكة العربية السعودية)') ?></label>
      <select id="rm-city" name="city" required<?= $ba('city') ?>><option value=""><?= owIsAr() ? 'اختر المدينة' : 'Choose the city' ?></option>
        <?php foreach (OW_SA_CITIES as $ce => $ca): ?><option value="<?= e($ce) ?>"<?= $v['city'] === $ce ? ' selected' : '' ?>><?= e(owIsAr() ? $ca : $ce) ?></option><?php endforeach; ?></select></div>
    <div class="field<?= $bf('place') ?>"><label for="rm-place"><?= owBi('Your museum on the Art Map', 'متحفك على وجهات') ?></label>
      <select id="rm-place" name="place" required<?= $ba('place') ?>><option value=""><?= owIsAr() ? 'اختر متحفك' : 'Choose your museum' ?></option>
        <option value="none"<?= $v['place'] === 'none' ? ' selected' : '' ?>><?= owIsAr() ? 'غير مدرج بعد' : 'Not listed yet' ?></option>
        <?php foreach ($places as $pl): ?><option value="<?= (int) $pl['id'] ?>"<?= $v['place'] === (string) $pl['id'] ? ' selected' : '' ?>><?= e(owIsAr() ? ($pl['name_ar'] ?: $pl['name_en']) . ' · ' . ($pl['city_ar'] ?: $pl['city_en']) : $pl['name_en'] . ' · ' . $pl['city_en']) ?></option><?php endforeach; ?></select></div>
    <div class="field<?= $bf('link') ?>"><label for="rm-link"><?= owBi('Official website or social link (only for our review)', 'الموقع الرسمي أو رابط حساب التواصل (لمراجعتنا فقط)') ?></label><input id="rm-link" name="link" type="url" required maxlength="300" dir="ltr" placeholder="https://" value="<?= e($v['link']) ?>"<?= $ba('link') ?>></div>
  </div>
  <p class="ri-note"><?= owBi('The link helps us review your museum. It is never shown to visitors. If your museum is not on the Art Map yet, we add it once you are approved', 'يساعدنا الرابط في مراجعة متحفك، ولا يظهر للزوار أبدا. إن لم يكن متحفك على وجهات بعد، نضيفه بعد اعتمادك') ?></p>

  <h2 class="ri-sec"><?= owBi('Contact and sign-in', 'التواصل وتسجيل الدخول') ?></h2>
  <div class="g2">
    <div class="field<?= $bf('person') ?>"><label for="rm-p"><?= owBi('Contact person', 'اسم المسؤول') ?></label><input id="rm-p" name="person" required maxlength="150" dir="auto" value="<?= e($v['person']) ?>"<?= $ba('person') ?>></div>
    <div class="field<?= $bf('phone') ?>"><label for="rm-ph"><?= owBi('Phone', 'الهاتف') ?></label><input id="rm-ph" name="phone" type="tel" required maxlength="30" dir="ltr" placeholder="+966 5X XXX XXXX" value="<?= e($v['phone']) ?>"<?= $ba('phone') ?>></div>
    <div class="field<?= $bf('email') ?>"><label for="rm-e"><?= owBi('Email (for signing in)', 'البريد الإلكتروني (لتسجيل الدخول)') ?></label><input id="rm-e" name="email" type="email" required maxlength="190" dir="ltr" value="<?= e($v['email']) ?>"<?= $ba('email') ?>></div>
    <div></div>
    <div class="field<?= $bf('password') ?>"><label for="rm-pw"><?= owBi('Password', 'كلمة المرور') ?></label><input id="rm-pw" name="password" type="password" required minlength="8" autocomplete="new-password"<?= $ba('password') ?>></div>
    <div class="field<?= $bf('confirm') ?>"><label for="rm-c"><?= owBi('Confirm password', 'تأكيد كلمة المرور') ?></label><input id="rm-c" name="confirm" type="password" required minlength="8" autocomplete="new-password"<?= $ba('confirm') ?>></div>
  </div>

  <h2 class="ri-sec"><?= owBi('Your documents', 'مستنداتك') ?></h2>
  <p class="ri-private"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" style="flex:none;margin-top:3px"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><span><?= owBi('Your documents are private. Only the ERTSSAM team reviews them. They are never shown to visitors or to other museums', 'مستنداتك خاصة. لا يراجعها إلا فريق ارتسام، ولا تظهر للزوار أو للمتاحف الأخرى أبدا') ?></span></p>
  <fieldset class="ri-radios<?= $bf('reg_type') ?>"><legend><?= owBi('Type of registration', 'نوع التسجيل') ?></legend>
    <?php foreach (OW_MUSEUM_REG_TYPES as $k => $l): ?><label><input type="radio" name="reg_type" value="<?= $k ?>"<?= $v['reg_type'] === $k ? ' checked' : '' ?> required> <?= owBi($l[0], $l[1]) ?></label><?php endforeach; ?></fieldset>
  <div class="g2">
    <div class="field<?= $bf('reg_number') ?>"><label for="rm-rn"><?= owBi('Registration number', 'رقم التسجيل') ?></label><input id="rm-rn" name="reg_number" required maxlength="30" dir="ltr" inputmode="text" value="<?= e($v['reg_number']) ?>"<?= $ba('reg_number') ?>></div>
    <div class="field<?= $bf('reg_file') ?>"><label for="rm-rf"><?= owBi('Upload the registration (PDF or photo, up to 10 MB)', 'ارفع التسجيل (PDF أو صورة، حتى 10 ميغابايت)') ?></label><input id="rm-rf" name="reg_file" type="file" required accept="application/pdf,image/jpeg,image/png,image/webp"<?= $ba('reg_file') ?>></div>
    <div class="field<?= $bf('address_file') ?>"><label for="rm-ad"><?= owBi('Saudi National Address certificate (PDF or photo, up to 10 MB)', 'شهادة العنوان الوطني (PDF أو صورة، حتى 10 ميغابايت)') ?></label><input id="rm-ad" name="address_file" type="file" required accept="application/pdf,image/jpeg,image/png,image/webp"<?= $ba('address_file') ?>></div>
    <div class="field<?= $bf('place_photos') ?>"><label for="rm-pp"><?= owBi('2 to 5 photos of the museum', '2 إلى 5 صور للمتحف') ?></label><input id="rm-pp" name="place_photos[]" type="file" multiple required accept="image/jpeg,image/png,image/webp"<?= $ba('place_photos') ?>></div>
  </div>
  <p class="ri-note"><?= owBi('No faces, please. JPG, PNG or WebP, up to 10 MB each. These are private and encrypted, for our review only', 'بدون وجوه من فضلك. JPG أو PNG أو WebP حتى 10 ميغابايت لكل صورة. وهي خاصة ومشفّرة، لمراجعتنا فقط') ?></p>
  <?php $cT = owIdConsentText(); ?>
  <label class="ri-check<?= $bf('id_consent') ?>"><input type="checkbox" name="id_consent" value="1"<?= isset($_POST['id_consent']) ? ' checked' : '' ?> required<?= $ba('id_consent') ?>> <span><?= owBi(str_replace('your identity document', 'your documents', $cT[0]), str_replace('بوثيقة هويتك', 'بمستنداتك', $cT[1])) ?></span></label>
  <label class="ri-check<?= $bf('docs_ok') ?>"><input type="checkbox" name="docs_ok" value="1"<?= isset($_POST['docs_ok']) ? ' checked' : '' ?> required<?= $ba('docs_ok') ?>> <span><?= owBi('I confirm these documents are valid and mine', 'أؤكد أن هذه المستندات سارية وتخصني') ?></span></label>
  <p class="mini"><?= owBi('By joining you agree to the', 'بالانضمام توافق على') ?> <a href="terms.php"><?= owBi('Terms of Use', 'شروط الاستخدام') ?></a> <?= owBi('and the', 'و') ?> <a href="privacy.php"><?= owBi('Privacy Policy', 'سياسة الخصوصية') ?></a></p>
  <button class="btn btn-primary" type="submit"><?= owBi('Send for review', 'أرسل للمراجعة') ?></button>
</form>
<?php endif; ?>
<?php owBookBottom();
