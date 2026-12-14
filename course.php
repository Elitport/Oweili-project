<?php
/* =====================================================================
 *  course.php?id=N — one bookable course: everything about it, and the booking.
 *  Until a real payment provider is set up: "Book your seat" (name, email,
 *  phone, no account needed; the seat is held until ERTSSAM collects the
 *  payment). With one: "Pay now" (owner, 15 Nov 2026). HIDDEN until the
 *  courses switch is on (booking_lib.php).
 *  The meeting link of an online course shows only to registered students.
 *  Tables: courses, institutes, course_registrations, booking_payments
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/booking_lib.php';
$preview = erCoursesGate();
erBookingCleanup();

$c = erCourseGet((int) ($_GET['id'] ?? 0));
$me = isLoggedIn() ? currentUser() : null;
$isStaff = erIsAdmin();
$isOwner = $c && $me && (int) $c['inst_user'] === (int) $me['id'];
if (!$c || (int) $c['bookable'] !== 1 || (!erCoursePublic($c) && !$isStaff && !$isOwner)) { http_response_code(404); require __DIR__ . '/404.php'; exit; }

$myReg = null;
if ($me) { $st = getDB()->prepare('SELECT * FROM course_registrations WHERE course_id = :c AND user_id = :u'); $st->execute([':c' => (int) $c['id'], ':u' => (int) $me['id']]); $myReg = $st->fetch() ?: null; }
$err = null;
$payOn = erCoursePayOn();
$isFree = (float) $c['price'] <= 0;   // a free course: "Register for free" through ERTSSAM, like a booking, with no payment and no commission (owner, 27 Nov 2026)
$useBook = !$payOn || $isFree;
$booked = null;   // [ref, free] after a successful "Book your seat"
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $useBook) {
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    if (trim((string) ($_POST['website'] ?? '')) !== '') { header('Location: course.php?id=' . (int) $c['id'] . '&booked=1#register'); exit; }   // the hidden robot trap
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $err = ['The page was open too long. Please try again.', 'انتهت صلاحية الصفحة. حاول مرة أخرى.'];
    elseif (erReqLimited('course_booking', 5)) $err = ['Too many bookings from this device. Please try again in an hour.', 'حجوزات كثيرة من هذا الجهاز. حاول بعد ساعة.'];
    elseif (erNameProblem($name, true) !== '') $err = ['Please write the student’s name in letters', 'يرجى كتابة اسم الطالب بالحروف'];
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) $err = ['Please write a valid email address', 'يرجى كتابة بريد إلكتروني صحيح'];
    elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,29}$/', $phone)) $err = ['Please enter a valid mobile number', 'يرجى إدخال رقم جوال صالح'];
    elseif (empty($_POST['agree'])) $err = ['Please tick that you read the booking rules', 'يرجى التأشير على أنك قرأت قواعد الحجز'];
    else {
        erReqCounted('course_booking');
        erLog('course_booking', 'course', (int) $c['id'], '', ['type' => 'guest', 'id' => null]);   // so the per-address and whole-site limits count it too (security review, 15 Dec 2026)
        [$rid, $err] = erCourseBook((int) $c['id'], $me, $name, $email, $phone, erIsAr() ? 'ar' : 'en');
        if (!$err) { $st = getDB()->prepare('SELECT ref_no FROM course_registrations WHERE id = :id'); $st->execute([':id' => $rid]);
            $_SESSION['er_course_booked'] = [(int) $c['id'], (string) $st->fetchColumn()];
            header('Location: course.php?id=' . (int) $c['id'] . '&booked=1#register'); exit; }
    }
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$me) { header('Location: login.php?next=' . rawurlencode('course.php?id=' . (int) $c['id'])); exit; }
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $err = ['The page was open too long. Please try again.', 'انتهت صلاحية الصفحة. حاول مرة أخرى.'];
    elseif (($me['role'] ?? '') !== 'collector') $err = ['Please sign in with a collector account to register', 'يرجى الدخول بحساب مقتن للتسجيل'];
    elseif (empty($_POST['agree'])) $err = ['Please tick that you read the booking rules', 'يرجى التأشير على أنك قرأت قواعد الحجز'];
    else {
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
        $phone = trim((string) ($_POST['phone'] ?? ''));
        if (erNameProblem($name, true) !== '') $err = ['Please write the student’s name in letters', 'يرجى كتابة اسم الطالب بالحروف'];
        elseif (!preg_match('/^[+0-9][0-9 \-()]{6,29}$/', $phone)) $err = ['Please enter a valid mobile number', 'يرجى إدخال رقم جوال صالح'];
        else {
            [$rid, $err] = erCourseHold((int) $c['id'], $me, $name, (string) $me['email'], $phone);
            if (!$err) {
                if ((float) $c['price'] <= 0) { erCourseConfirmFree($rid); header('Location: my_bookings.php?done=1'); exit; }
                require_once __DIR__ . '/pay_lib.php';
                require_once __DIR__ . '/vat_lib.php';
                $pay = erPayNew('course', $rid, (int) $me['id'], erGross((float) $c['price']));   // VAT included, the same amount as the booking (erSplit)
                header('Location: pay.php?t=' . $pay['token']); exit;
            }
        }
    }
}

if (isset($_GET['booked'])) { $b = $_SESSION['er_course_booked'] ?? null; if (is_array($b) && (int) $b[0] === (int) $c['id']) $booked = (string) $b[1]; else $booked = ''; }
$tEn = $c['title_en']; $tAr = $c['title_ar'];
[$dEn, $dAr] = erDateRangeBi($c['start_date'], $c['end_date']);
[$aEn, $aAr] = erCourseAgeBi($c);
$type = ER_COURSE_TYPES[$c['course_type']] ?? ER_COURSE_TYPES['in_person'];
$lvl = ER_COURSE_LEVELS[$c['level']] ?? ER_COURSE_LEVELS['beginner'];
$lng = ER_COURSE_LANGS[$c['course_lang']] ?? ER_COURSE_LANGS['ar'];
$registered = $myReg && $myReg['status'] === 'confirmed';
$price = (float) $c['price'];
$hours = $c['total_hours'] !== null ? rtrim(rtrim(number_format((float) $c['total_hours'], 1), '0'), '.') : '';

erBookTop($tEn, $tAr, 'course.php?id=' . (int) $c['id'], $preview, '
.c-head{display:flex;gap:var(--space-sm);align-items:center;}
.c-head img{width:56px;height:56px;object-fit:contain;border-radius:12px;background:#fff;border:1px solid var(--color-border);}
.c-price{font-size:28px;font-weight:800;color:var(--color-dark);}
.c-learn{white-space:pre-line;}
.c-tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;}
.c-tag{padding:2px 10px;border-radius:var(--radius-pill);font-size:var(--fs-min);font-weight:700;color:var(--color-accent-dark);background:rgba(var(--rgb-accent),0.08);border:1px solid rgba(var(--rgb-accent),0.2);}
', !erCoursesOn() || !erCoursePublic($c), 'role-collector', '', [mb_substr(trim((string) ($c['description_en'] ?: $c['learn_en'])), 0, 160) ?: $c['inst_en'] . ' · ' . $tEn, mb_substr(trim((string) ($c['description_ar'] ?: $c['learn_ar'])), 0, 160) ?: $c['inst_ar'] . ' · ' . $tAr]);
?>
<?php if (!erCoursePublic($c)): ?><div class="alert alert-error" role="status"><?= erBi('Only you and the ERTSSAM team see this page: the course is ' . strtolower(ER_COURSE_STATUS[$c['status']][0] ?? $c['status']) . '.', 'هذه الصفحة تظهر لك ولفريق ارتسام فقط: الدورة ' . (ER_COURSE_STATUS[$c['status']][1] ?? $c['status']) . '.') ?></div><?php endif; ?>
<div class="card">
  <div class="c-head">
    <?php if ($c['inst_logo'] !== '' && erSafeLogo((string) $c['inst_logo'])): ?><img src="<?= e($c['inst_logo']) ?>" alt="<?= e('Logo of ' . $c['inst_en'] . ' · شعار ' . $c['inst_ar']) ?>"><?php endif; ?>
    <div><p class="mini" style="margin:0"><?= erBi($c['inst_en'], $c['inst_ar']) ?> · <?= erBi($c['inst_city_en'], $c['inst_city_ar']) ?></p>
      <h1><?= erBi($tEn, $tAr) ?></h1>
      <?php if ($isFree): ?><?= erFreeBadge('Free', 'مجانية') ?><?php endif; ?>
      <?php /* For, Attendance and Length as small labels (owner, 26 Nov 2026) */ require_once __DIR__ . '/inst_lib.php';
      if (erCourseExtraReady()): $cAud = ER_COURSE_AUDIENCE[$c['audience'] ?? ''] ?? ER_COURSE_AUDIENCE['all']; $cAtt = ER_COURSE_ATTENDANCE[$c['attendance'] ?? ''] ?? ER_COURSE_ATTENDANCE['mixed']; $cLen = ER_COURSE_LENGTH[erCourseLengthOf($c)]; ?>
      <div class="c-tags" aria-label="<?= e(erIsAr() ? 'تفاصيل الدورة' : 'Course details') ?>">
        <span class="c-tag"><?= erBi('For: ' . $cAud[0], 'لمن: ' . $cAud[1]) ?></span>
        <span class="c-tag"><?= erBi('Attendance: ' . $cAtt[0], 'الحضور: ' . $cAtt[1]) ?></span>
        <span class="c-tag"><?= erBi($cLen[0], $cLen[1]) ?></span>
      </div>
      <?php endif; ?></div>
  </div>
  <p><?= erBi((string) $c['description_en'], (string) $c['description_ar']) ?></p>
  <dl class="kv">
    <dt><?= erBi('Type', 'النوع') ?></dt><dd><?= erBi($type[0], $type[1]) ?></dd>
    <dt><?= erBi('Level', 'المستوى') ?></dt><dd><?= erBi($lvl[0], $lvl[1]) ?></dd>
    <dt><?= erBi('Dates', 'التواريخ') ?></dt><dd><?= erBi($dEn, $dAr) ?></dd>
    <dt><?= erBi('Days and times', 'الأيام والأوقات') ?></dt><dd><?= erBi((string) $c['schedule_en'], (string) $c['schedule_ar']) ?></dd>
    <?php if ($hours !== ''): ?><dt><?= erBi('Total hours', 'إجمالي الساعات') ?></dt><dd><?= erBi($hours . ' hours', $hours . ' ساعة') ?></dd><?php endif; ?>
    <dt><?= erBi('Language', 'اللغة') ?></dt><dd><?= erBi($lng[0], $lng[1]) ?></dd>
    <dt><?= erBi('Suitable for', 'مناسبة لـ') ?></dt><dd><?= erBi($aEn, $aAr) ?></dd>
    <dt><?= erBi('Materials', 'المواد') ?></dt><dd><?= (int) $c['materials_included'] ? erBi('Included in the price', 'مشمولة في السعر') : erBi('Not included: bring your own', 'غير مشمولة: أحضر موادك') ?></dd>
    <?php if ($c['course_type'] === 'in_person'): ?><dt><?= erBi('Place', 'المكان') ?></dt><dd><?= erBi((string) $c['location_en'], (string) $c['location_ar']) ?></dd>
    <?php else: ?><dt><?= erBi('Meeting link', 'رابط الاجتماع') ?></dt><dd><?= $registered || $isStaff || $isOwner ? '<a href="' . e($c['meeting_link']) . '" target="_blank" rel="noopener" dir="ltr">' . e($c['meeting_link']) . '</a>' : erBi('Shown here and in your email once you are registered', 'يظهر هنا وفي بريدك بعد تسجيلك') ?></dd><?php endif; ?>
    <dt><?= erBi('Seats', 'المقاعد') ?></dt><dd><?= (int) $c['seats_remaining'] > 0 ? erBi((int) $c['seats_remaining'] . ' of ' . (int) $c['seats_total'] . ' left', 'متبق ' . (int) $c['seats_remaining'] . ' من ' . (int) $c['seats_total']) : erBi('Full', 'اكتمل العدد') ?></dd>
  </dl>
</div>
<div class="card"><h2><?= erBi('What you will learn', 'ماذا ستتعلم') ?></h2><p class="c-learn"><?= erBi((string) $c['learn_en'], (string) $c['learn_ar']) ?></p></div>

<div class="card" id="register">
  <?php require_once __DIR__ . '/vat_lib.php'; ?>
  <div class="c-price"><?= $price > 0 ? erSar(erGross($price)) . erVatTag() : erBi('Free', 'مجاني') ?></div>
  <?php if ($price > 0 && $payOn): ?><p class="mini"><?= erBi('Paid on ERTSSAM. You get a confirmation email with your booking number.', 'الدفع عبر ارتسام. تصلك رسالة تأكيد برقم حجزك.') ?></p>
  <?php elseif ($price > 0): ?><p class="mini"><?= erBi('Book your seat now. The ERTSSAM team contacts you to arrange the payment, and your place is confirmed once it is paid.', 'احجز مقعدك الآن. يتواصل معك فريق ارتسام لترتيب الدفع، ويتأكد مكانك بعد الدفع.') ?></p><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error" role="alert"><?= erBi($err[0], $err[1]) ?></div><?php endif; ?>
  <?php if ($booked !== null): ?>
    <div class="alert alert-ok" role="status"><?= $booked !== '' ? ($price > 0
        ? erBi('Your seat is booked. Booking number ' . $booked . '. We sent the details to your email, and the ERTSSAM team will contact you to arrange the payment.', 'تم حجز مقعدك. رقم الحجز ' . $booked . '. أرسلنا التفاصيل إلى بريدك، وسيتواصل معك فريق ارتسام لترتيب الدفع.')
        : erBi('You are registered. Booking number ' . $booked . '. We sent the details to your email.', 'تم تسجيلك. رقم الحجز ' . $booked . '. أرسلنا التفاصيل إلى بريدك.'))
        : erBi('Thank you. We received your booking.', 'شكرا. وصلنا حجزك.') ?></div>
    <a class="btn btn-secondary" href="institutes.php"><?= erBi('See more courses', 'تصفّح دورات أخرى') ?></a>
  <?php elseif ($registered): ?>
    <div class="alert alert-ok" role="status"><?= erBi('You are registered. Booking number ' . $myReg['ref_no'] . '.', 'أنت مسجل. رقم الحجز ' . $myReg['ref_no'] . '.') ?></div>
    <a class="btn btn-secondary" href="my_bookings.php"><?= erBi('My bookings', 'حجوزاتي') ?></a>
  <?php elseif (!erCourseOpen($c)): ?>
    <p><?= (int) $c['seats_remaining'] < 1 ? erBi('This course is full', 'اكتمل العدد في هذه الدورة') : erBi('Registration is closed', 'التسجيل مغلق') ?></p>
  <?php elseif ($useBook): ?>
    <form method="post" action="course.php?id=<?= (int) $c['id'] ?>#register" novalidate><?= csrfField() ?>
      <div class="g2">
        <div class="field"><label for="st-name"><?= erBi('Student’s full name', 'اسم الطالب كاملا') ?></label><input id="st-name" name="name" required maxlength="150" autocomplete="name" dir="auto" value="<?= e($_POST['name'] ?? ($me ? erRealName($me['full_name_en'] ?? '') : '')) ?>"></div>
        <div class="field"><label for="st-phone"><?= erBi('Mobile number', 'رقم الجوال') ?></label><input id="st-phone" name="phone" type="tel" required maxlength="30" autocomplete="tel" dir="ltr" placeholder="+966 5X XXX XXXX" value="<?= e($_POST['phone'] ?? ($me['phone'] ?? '')) ?>"></div>
      </div>
      <div class="field"><label for="st-email"><?= erBi('Email', 'البريد الإلكتروني') ?></label><input id="st-email" name="email" type="email" required maxlength="190" autocomplete="email" dir="ltr" value="<?= e($_POST['email'] ?? ($me['email'] ?? '')) ?>"></div>
      <div style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap" aria-hidden="true"><label for="st-web"><span class="bi-en">Website</span><span class="bi-ar">الموقع</span></label><input id="st-web" name="website" tabindex="-1" autocomplete="off"></div>
      <details style="margin:var(--space-xs) 0"><summary><?= erBi('Booking and refund rules', 'قواعد الحجز والاسترداد') ?></summary><?= erBookingTermsHtml() ?></details>
      <label class="chk" style="display:flex;gap:6px;align-items:flex-start;margin:var(--space-sm) 0"><input type="checkbox" name="agree" value="1" required> <span><?= erBi('I read the booking and refund rules', 'قرأت قواعد الحجز والاسترداد') ?></span></label>
      <p class="mini"><?= erBi('We use these details only for this booking. See our', 'نستخدم هذه البيانات لهذا الحجز فقط. اطّلع على') ?> <a href="privacy.php"><?= erBi('Privacy Policy', 'سياسة الخصوصية') ?></a>.</p>
      <button class="btn btn-primary" type="submit"><?= $isFree ? erBi('Register for free', 'سجّل مجانا') : erBi('Book your seat', 'احجز مقعدك') ?></button>
    </form>
  <?php elseif (!$me): ?>
    <a class="btn btn-primary" href="login.php?next=<?= e(rawurlencode('course.php?id=' . (int) $c['id'] . '#register')) ?>"><?= erBi('Sign in to register', 'سجّل الدخول للتسجيل') ?></a>
    <p class="mini"><?= erBi('New here?', 'جديد هنا؟') ?> <a href="register_collector.php"><?= erBi('Create a free account', 'أنشئ حسابا مجانيا') ?></a></p>
  <?php else: ?>
    <form method="post" action="course.php?id=<?= (int) $c['id'] ?>#register"><?= csrfField() ?>
      <div class="g2">
        <div class="field"><label for="st-name"><?= erBi('Student’s full name', 'اسم الطالب كاملا') ?></label><input id="st-name" name="name" required maxlength="150" dir="auto" value="<?= e($_POST['name'] ?? erRealName($me['full_name_en'] ?? '')) ?>"></div>
        <div class="field"><label for="st-phone"><?= erBi('Mobile number', 'رقم الجوال') ?></label><input id="st-phone" name="phone" type="tel" required maxlength="30" dir="ltr" placeholder="+966 5X XXX XXXX" value="<?= e($_POST['phone'] ?? ($me['phone'] ?? '')) ?>"></div>
      </div>
      <p class="mini"><?= erBi('The confirmation goes to ' . $me['email'] . '.', 'يصل التأكيد إلى ' . $me['email'] . '.') ?></p>
      <details style="margin:var(--space-xs) 0"><summary><?= erBi('Booking and refund rules', 'قواعد الحجز والاسترداد') ?></summary><?= erBookingTermsHtml() ?></details>
      <label class="chk" style="display:flex;gap:6px;align-items:flex-start;margin:var(--space-sm) 0"><input type="checkbox" name="agree" value="1" required> <span><?= erBi('I read the booking and refund rules', 'قرأت قواعد الحجز والاسترداد') ?></span></label>
      <button class="btn btn-primary" type="submit"><?= $price > 0 ? erBi('Pay now', 'ادفع الآن') : erBi('Register', 'سجّل') ?></button>
    </form>
  <?php endif; ?>
</div>
<?php erBookBottom();
