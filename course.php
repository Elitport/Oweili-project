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
$preview = owCoursesGate();
owBookingCleanup();

$c = owCourseGet((int) ($_GET['id'] ?? 0));
$me = isLoggedIn() ? currentUser() : null;
$isStaff = owIsAdmin();
$isOwner = $c && $me && (int) $c['inst_user'] === (int) $me['id'];
if (!$c || (int) $c['bookable'] !== 1 || (!owCoursePublic($c) && !$isStaff && !$isOwner)) { http_response_code(404); require __DIR__ . '/404.php'; exit; }

$myReg = null;
if ($me) { $st = getDB()->prepare('SELECT * FROM course_registrations WHERE course_id = :c AND user_id = :u'); $st->execute([':c' => (int) $c['id'], ':u' => (int) $me['id']]); $myReg = $st->fetch() ?: null; }
$err = null;
$payOn = owCoursePayOn();
$isFree = (float) $c['price'] <= 0;   // a free course: "Register for free" through ERTSSAM, like a booking, with no payment and no commission (owner, 27 Nov 2026)
$useBook = !$payOn || $isFree;
$booked = null;   // [ref, free] after a successful "Book your seat"
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $useBook) {
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 150);
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    if (trim((string) ($_POST['website'] ?? '')) !== '') { header('Location: course.php?id=' . (int) $c['id'] . '&booked=1#register'); exit; }   // the hidden robot trap
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $err = ['The page was open too long. Please try again.', 'انتهت صلاحية الصفحة. حاول مرة أخرى.'];
    elseif (owReqLimited('course_booking', 5)) $err = ['Too many bookings from this device. Please try again in an hour.', 'حجوزات كثيرة من هذا الجهاز. حاول بعد ساعة.'];
    elseif (owNameProblem($name, true) !== '') $err = ['Please write the student’s name in letters', 'يرجى كتابة اسم الطالب بالحروف'];
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) $err = ['Please write a valid email address', 'يرجى كتابة بريد إلكتروني صحيح'];
    elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,29}$/', $phone)) $err = ['Please enter a valid mobile number', 'يرجى إدخال رقم جوال صالح'];
    elseif (empty($_POST['agree'])) $err = ['Please tick that you read the booking rules', 'يرجى التأشير على أنك قرأت قواعد الحجز'];
    else {
        owReqCounted('course_booking');
        [$rid, $err] = owCourseBook((int) $c['id'], $me, $name, $email, $phone, owIsAr() ? 'ar' : 'en');
        if (!$err) { $st = getDB()->prepare('SELECT ref_no FROM course_registrations WHERE id = :id'); $st->execute([':id' => $rid]);
            $_SESSION['ow_course_booked'] = [(int) $c['id'], (string) $st->fetchColumn()];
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
        if (owNameProblem($name, true) !== '') $err = ['Please write the student’s name in letters', 'يرجى كتابة اسم الطالب بالحروف'];
        elseif (!preg_match('/^[+0-9][0-9 \-()]{6,29}$/', $phone)) $err = ['Please enter a valid mobile number', 'يرجى إدخال رقم جوال صالح'];
        else {
            [$rid, $err] = owCourseHold((int) $c['id'], $me, $name, (string) $me['email'], $phone);
            if (!$err) {
                if ((float) $c['price'] <= 0) { owCourseConfirmFree($rid); header('Location: my_bookings.php?done=1'); exit; }
                require_once __DIR__ . '/pay_lib.php';
                require_once __DIR__ . '/vat_lib.php';
                $pay = owPayNew('course', $rid, (int) $me['id'], owGross((float) $c['price']));   // VAT included, the same amount as the booking (owSplit)
                header('Location: pay.php?t=' . $pay['token']); exit;
            }
        }
    }
}

if (isset($_GET['booked'])) { $b = $_SESSION['ow_course_booked'] ?? null; if (is_array($b) && (int) $b[0] === (int) $c['id']) $booked = (string) $b[1]; else $booked = ''; }
$tEn = $c['title_en']; $tAr = $c['title_ar'];
[$dEn, $dAr] = owDateRangeBi($c['start_date'], $c['end_date']);
[$aEn, $aAr] = owCourseAgeBi($c);
$type = OW_COURSE_TYPES[$c['course_type']] ?? OW_COURSE_TYPES['in_person'];
$lvl = OW_COURSE_LEVELS[$c['level']] ?? OW_COURSE_LEVELS['beginner'];
$lng = OW_COURSE_LANGS[$c['course_lang']] ?? OW_COURSE_LANGS['ar'];
$registered = $myReg && $myReg['status'] === 'confirmed';
$price = (float) $c['price'];
$hours = $c['total_hours'] !== null ? rtrim(rtrim(number_format((float) $c['total_hours'], 1), '0'), '.') : '';

owBookTop($tEn, $tAr, 'course.php?id=' . (int) $c['id'], $preview, '
.c-head{display:flex;gap:var(--space-sm);align-items:center;}
.c-head img{width:56px;height:56px;object-fit:contain;border-radius:12px;background:#fff;border:1px solid var(--color-border);}
.c-price{font-size:28px;font-weight:800;color:var(--color-dark);}
.c-learn{white-space:pre-line;}
.c-tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;}
.c-tag{padding:2px 10px;border-radius:var(--radius-pill);font-size:var(--fs-min);font-weight:700;color:var(--color-accent-dark);background:rgba(var(--rgb-accent),0.08);border:1px solid rgba(var(--rgb-accent),0.2);}
', !owCoursesOn() || !owCoursePublic($c));
?>
<?php if (!owCoursePublic($c)): ?><div class="alert alert-error" role="status"><?= owBi('Only you and the ERTSSAM team see this page: the course is ' . strtolower(OW_COURSE_STATUS[$c['status']][0] ?? $c['status']) . '.', 'هذه الصفحة تظهر لك ولفريق ارتسام فقط: الدورة ' . (OW_COURSE_STATUS[$c['status']][1] ?? $c['status']) . '.') ?></div><?php endif; ?>
<div class="card">
  <div class="c-head">
    <?php if ($c['inst_logo'] !== '' && owSafeLogo((string) $c['inst_logo'])): ?><img src="<?= e($c['inst_logo']) ?>" alt="<?= e('Logo of ' . $c['inst_en'] . ' · شعار ' . $c['inst_ar']) ?>"><?php endif; ?>
    <div><p class="mini" style="margin:0"><?= owBi($c['inst_en'], $c['inst_ar']) ?> · <?= owBi($c['inst_city_en'], $c['inst_city_ar']) ?></p>
      <h1><?= owBi($tEn, $tAr) ?></h1>
      <?php if ($isFree): ?><?= owFreeBadge('Free', 'مجانية') ?><?php endif; ?>
      <?php /* For, Attendance and Length as small labels (owner, 26 Nov 2026) */ require_once __DIR__ . '/inst_lib.php';
      if (owCourseExtraReady()): $cAud = OW_COURSE_AUDIENCE[$c['audience'] ?? ''] ?? OW_COURSE_AUDIENCE['all']; $cAtt = OW_COURSE_ATTENDANCE[$c['attendance'] ?? ''] ?? OW_COURSE_ATTENDANCE['mixed']; $cLen = OW_COURSE_LENGTH[owCourseLengthOf($c)]; ?>
      <div class="c-tags" aria-label="<?= e(owIsAr() ? 'تفاصيل الدورة' : 'Course details') ?>">
        <span class="c-tag"><?= owBi('For: ' . $cAud[0], 'لمن: ' . $cAud[1]) ?></span>
        <span class="c-tag"><?= owBi('Attendance: ' . $cAtt[0], 'الحضور: ' . $cAtt[1]) ?></span>
        <span class="c-tag"><?= owBi($cLen[0], $cLen[1]) ?></span>
      </div>
      <?php endif; ?></div>
  </div>
  <p><?= owBi((string) $c['description_en'], (string) $c['description_ar']) ?></p>
  <dl class="kv">
    <dt><?= owBi('Type', 'النوع') ?></dt><dd><?= owBi($type[0], $type[1]) ?></dd>
    <dt><?= owBi('Level', 'المستوى') ?></dt><dd><?= owBi($lvl[0], $lvl[1]) ?></dd>
    <dt><?= owBi('Dates', 'التواريخ') ?></dt><dd><?= owBi($dEn, $dAr) ?></dd>
    <dt><?= owBi('Days and times', 'الأيام والأوقات') ?></dt><dd><?= owBi((string) $c['schedule_en'], (string) $c['schedule_ar']) ?></dd>
    <?php if ($hours !== ''): ?><dt><?= owBi('Total hours', 'إجمالي الساعات') ?></dt><dd><?= owBi($hours . ' hours', $hours . ' ساعة') ?></dd><?php endif; ?>
    <dt><?= owBi('Language', 'اللغة') ?></dt><dd><?= owBi($lng[0], $lng[1]) ?></dd>
    <dt><?= owBi('Suitable for', 'مناسبة لـ') ?></dt><dd><?= owBi($aEn, $aAr) ?></dd>
    <dt><?= owBi('Materials', 'المواد') ?></dt><dd><?= (int) $c['materials_included'] ? owBi('Included in the price', 'مشمولة في السعر') : owBi('Not included: bring your own', 'غير مشمولة: أحضر موادك') ?></dd>
    <?php if ($c['course_type'] === 'in_person'): ?><dt><?= owBi('Place', 'المكان') ?></dt><dd><?= owBi((string) $c['location_en'], (string) $c['location_ar']) ?></dd>
    <?php else: ?><dt><?= owBi('Meeting link', 'رابط الاجتماع') ?></dt><dd><?= $registered || $isStaff || $isOwner ? '<a href="' . e($c['meeting_link']) . '" target="_blank" rel="noopener" dir="ltr">' . e($c['meeting_link']) . '</a>' : owBi('Shown here and in your email once you are registered', 'يظهر هنا وفي بريدك بعد تسجيلك') ?></dd><?php endif; ?>
    <dt><?= owBi('Seats', 'المقاعد') ?></dt><dd><?= (int) $c['seats_remaining'] > 0 ? owBi((int) $c['seats_remaining'] . ' of ' . (int) $c['seats_total'] . ' left', 'متبق ' . (int) $c['seats_remaining'] . ' من ' . (int) $c['seats_total']) : owBi('Full', 'اكتمل العدد') ?></dd>
  </dl>
</div>
<div class="card"><h2><?= owBi('What you will learn', 'ماذا ستتعلم') ?></h2><p class="c-learn"><?= owBi((string) $c['learn_en'], (string) $c['learn_ar']) ?></p></div>

<div class="card" id="register">
  <?php require_once __DIR__ . '/vat_lib.php'; ?>
  <div class="c-price"><?= $price > 0 ? owSar(owGross($price)) . owVatTag() : owBi('Free', 'مجاني') ?></div>
  <?php if ($price > 0 && $payOn): ?><p class="mini"><?= owBi('Paid on ERTSSAM. You get a confirmation email with your booking number.', 'الدفع عبر ارتسام. تصلك رسالة تأكيد برقم حجزك.') ?></p>
  <?php elseif ($price > 0): ?><p class="mini"><?= owBi('Book your seat now. The ERTSSAM team contacts you to arrange the payment, and your place is confirmed once it is paid.', 'احجز مقعدك الآن. يتواصل معك فريق ارتسام لترتيب الدفع، ويتأكد مكانك بعد الدفع.') ?></p><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error" role="alert"><?= owBi($err[0], $err[1]) ?></div><?php endif; ?>
  <?php if ($booked !== null): ?>
    <div class="alert alert-ok" role="status"><?= $booked !== '' ? ($price > 0
        ? owBi('Your seat is booked. Booking number ' . $booked . '. We sent the details to your email, and the ERTSSAM team will contact you to arrange the payment.', 'تم حجز مقعدك. رقم الحجز ' . $booked . '. أرسلنا التفاصيل إلى بريدك، وسيتواصل معك فريق ارتسام لترتيب الدفع.')
        : owBi('You are registered. Booking number ' . $booked . '. We sent the details to your email.', 'تم تسجيلك. رقم الحجز ' . $booked . '. أرسلنا التفاصيل إلى بريدك.'))
        : owBi('Thank you. We received your booking.', 'شكرا. وصلنا حجزك.') ?></div>
    <a class="btn btn-secondary" href="institutes.php"><?= owBi('See more courses', 'تصفّح دورات أخرى') ?></a>
  <?php elseif ($registered): ?>
    <div class="alert alert-ok" role="status"><?= owBi('You are registered. Booking number ' . $myReg['ref_no'] . '.', 'أنت مسجل. رقم الحجز ' . $myReg['ref_no'] . '.') ?></div>
    <a class="btn btn-secondary" href="my_bookings.php"><?= owBi('My bookings', 'حجوزاتي') ?></a>
  <?php elseif (!owCourseOpen($c)): ?>
    <p><?= (int) $c['seats_remaining'] < 1 ? owBi('This course is full', 'اكتمل العدد في هذه الدورة') : owBi('Registration is closed', 'التسجيل مغلق') ?></p>
  <?php elseif ($useBook): ?>
    <form method="post" action="course.php?id=<?= (int) $c['id'] ?>#register" novalidate><?= csrfField() ?>
      <div class="g2">
        <div class="field"><label for="st-name"><?= owBi('Student’s full name', 'اسم الطالب كاملا') ?></label><input id="st-name" name="name" required maxlength="150" autocomplete="name" dir="auto" value="<?= e($_POST['name'] ?? ($me ? owRealName($me['full_name_en'] ?? '') : '')) ?>"></div>
        <div class="field"><label for="st-phone"><?= owBi('Mobile number', 'رقم الجوال') ?></label><input id="st-phone" name="phone" type="tel" required maxlength="30" autocomplete="tel" dir="ltr" placeholder="+966 5X XXX XXXX" value="<?= e($_POST['phone'] ?? ($me['phone'] ?? '')) ?>"></div>
      </div>
      <div class="field"><label for="st-email"><?= owBi('Email', 'البريد الإلكتروني') ?></label><input id="st-email" name="email" type="email" required maxlength="190" autocomplete="email" dir="ltr" value="<?= e($_POST['email'] ?? ($me['email'] ?? '')) ?>"></div>
      <div style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap" aria-hidden="true"><label for="st-web"><span class="bi-en">Website</span><span class="bi-ar">الموقع</span></label><input id="st-web" name="website" tabindex="-1" autocomplete="off"></div>
      <details style="margin:var(--space-xs) 0"><summary><?= owBi('Booking and refund rules', 'قواعد الحجز والاسترداد') ?></summary><?= owBookingTermsHtml() ?></details>
      <label class="chk" style="display:flex;gap:6px;align-items:flex-start;margin:var(--space-sm) 0"><input type="checkbox" name="agree" value="1" required> <span><?= owBi('I read the booking and refund rules', 'قرأت قواعد الحجز والاسترداد') ?></span></label>
      <p class="mini"><?= owBi('We use these details only for this booking. See our', 'نستخدم هذه البيانات لهذا الحجز فقط. اطّلع على') ?> <a href="privacy.php"><?= owBi('Privacy Policy', 'سياسة الخصوصية') ?></a>.</p>
      <button class="btn btn-primary" type="submit"><?= $isFree ? owBi('Register for free', 'سجّل مجانا') : owBi('Book your seat', 'احجز مقعدك') ?></button>
    </form>
  <?php elseif (!$me): ?>
    <a class="btn btn-primary" href="login.php?next=<?= e(rawurlencode('course.php?id=' . (int) $c['id'] . '#register')) ?>"><?= owBi('Sign in to register', 'سجّل الدخول للتسجيل') ?></a>
    <p class="mini"><?= owBi('New here?', 'جديد هنا؟') ?> <a href="register_collector.php"><?= owBi('Create a free account', 'أنشئ حسابا مجانيا') ?></a></p>
  <?php else: ?>
    <form method="post" action="course.php?id=<?= (int) $c['id'] ?>#register"><?= csrfField() ?>
      <div class="g2">
        <div class="field"><label for="st-name"><?= owBi('Student’s full name', 'اسم الطالب كاملا') ?></label><input id="st-name" name="name" required maxlength="150" dir="auto" value="<?= e($_POST['name'] ?? owRealName($me['full_name_en'] ?? '')) ?>"></div>
        <div class="field"><label for="st-phone"><?= owBi('Mobile number', 'رقم الجوال') ?></label><input id="st-phone" name="phone" type="tel" required maxlength="30" dir="ltr" placeholder="+966 5X XXX XXXX" value="<?= e($_POST['phone'] ?? ($me['phone'] ?? '')) ?>"></div>
      </div>
      <p class="mini"><?= owBi('The confirmation goes to ' . $me['email'] . '.', 'يصل التأكيد إلى ' . $me['email'] . '.') ?></p>
      <details style="margin:var(--space-xs) 0"><summary><?= owBi('Booking and refund rules', 'قواعد الحجز والاسترداد') ?></summary><?= owBookingTermsHtml() ?></details>
      <label class="chk" style="display:flex;gap:6px;align-items:flex-start;margin:var(--space-sm) 0"><input type="checkbox" name="agree" value="1" required> <span><?= owBi('I read the booking and refund rules', 'قرأت قواعد الحجز والاسترداد') ?></span></label>
      <button class="btn btn-primary" type="submit"><?= $price > 0 ? owBi('Pay now', 'ادفع الآن') : owBi('Register', 'سجّل') ?></button>
    </form>
  <?php endif; ?>
</div>
<?php owBookBottom();
