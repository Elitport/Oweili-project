<?php
require_once __DIR__ . '/test_lib.php';   // the owner's TEST accounts, hidden from visitors (13 Dec 2026)
/* =====================================================================
 *  booking_lib.php — course booking (institutes) and ticket sales
 *  (partner museums). Owner, 14 Nov 2026.
 *
 *  HIDDEN behind ONE switch: Admin → Settings → "Hidden for now" →
 *  "Course booking and museum tickets" (site_settings 'bookings_on').
 *  While it is off every public page here answers the normal 404
 *  (a signed-in admin sees a preview), the Art Map shows nothing new,
 *  and the Terms do not show the booking rules.
 *
 *  Payments: TEST MODE ONLY (pay_lib.php). No real money moves.
 *
 *  Three payout rules, kept apart on purpose:
 *    Artworks  order_lib.php (escrow, released after delivery; untouched here)
 *    Courses   the institute is paid once the course has started
 *              (due on the start date), minus the course commission
 *              (site_settings 'course_commission', 10 by default)
 *    Museums   per museum, by agreement (art_places.payout_rule / payout_days /
 *              payout_note), minus that museum's own commission
 *              (art_places.ticket_commission)
 *  Money for institutes and museums goes in partner_payouts, never in the
 *  artists' payouts table.
 *  Tables: courses, course_registrations, institutes, art_places,
 *          museum_ticket_types, museum_ticket_dates, museum_tickets,
 *          booking_payments, partner_payouts, users, site_settings, activity_log
 * ===================================================================== */
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/gallery_lib.php';   // erSetting, erPartOn, erHiddenPageGate, erBi
require_once __DIR__ . '/article_lib.php';   // erFormDate, erDateRangeBi
require_once __DIR__ . '/request_lib.php';   // erSiteBase, erReqTellBuyer
require_once __DIR__ . '/mail_lib.php';
require_once __DIR__ . '/admin_shell.php';   // erIsAdmin
require_once __DIR__ . '/lang_lib.php';     // erIsAr

const ER_BOOK_HOLD_MIN = 30;   // a seat or a ticket is held this long while the payment is made
const ER_COURSE_TYPES  = ['in_person' => ['In person', 'حضوري'], 'online' => ['Online', 'عن بُعد']];
const ER_COURSE_LEVELS = ['beginner' => ['Beginner', 'مبتدئ'], 'intermediate' => ['Intermediate', 'متوسط'], 'advanced' => ['Advanced', 'متقدم']];
/* Art type of a course (owner, 21 Nov 2026, Stage 2): painting, sculpture or handmade jewellery; the keys match the Art Styles groups */
const ER_COURSE_ARTS = ['painting' => ['Painting', 'الرسم'], 'sculpture' => ['Sculpture', 'النحت'], 'jewellery' => ['Handmade jewellery', 'المجوهرات اليدوية'],
                        'pottery' => ['Pottery & ceramics', 'الفخار والخزف'], 'textiles' => ['Textiles', 'النسيج والخياطة']];   // + Pottery & ceramics and Textiles (owner, 21 Nov 2026)
function erCourseArtReady(): bool { return erHasColumn('courses', 'art_type') && erHasColumn('courses', 'art_style'); }
/* The Art Styles a course may name, per art type: [art => [style id => [en, ar]]]. Painting = the painting and drawing styles shown on Art Styles */
function erCourseArtStyles(): array {
    static $out = null;
    if ($out !== null) return $out;
    $out = array_fill_keys(array_keys(ER_COURSE_ARTS), []);
    $types = require __DIR__ . '/art_types.php';
    foreach ($types as $id => $t) {
        $cat = (string) ($t['cat'] ?? '');
        if (isset($out[$cat]) && $cat !== 'painting') $out[$cat][$id] = [$t['en'], $t['ar']];
        elseif ((empty($t['legacy']) || in_array((string) $id, ER_STYLES_ONLY, true) || in_array((string) $id, ER_MORE_SHOWN, true)) && empty($t['topic_only']) && $cat !== '') $out['painting'][$id] = [$t['en'], $t['ar']];   // + the 3 hidden styles shown on Art Styles (22 Nov 2026)
    }
    return $out;
}
const ER_COURSE_LANGS  = ['ar' => ['Arabic', 'العربية'], 'en' => ['English', 'الإنجليزية'], 'both' => ['Arabic and English', 'العربية والإنجليزية']];
const ER_COURSE_STATUS = ['pending' => ['Waiting for approval', 'بانتظار الموافقة'], 'approved' => ['Approved', 'معتمدة'], 'rejected' => ['Not approved', 'غير معتمدة']];
const ER_REG_STATUS    = ['pending' => ['Waiting for payment', 'بانتظار الدفع'], 'confirmed' => ['Confirmed', 'مؤكد'], 'cancelled' => ['Cancelled', 'ملغى']];
const ER_TICKET_STATUS = ['pending' => ['Waiting for payment', 'بانتظار الدفع'], 'paid' => ['Valid', 'صالحة'], 'used' => ['Used', 'مستخدمة'],
                          'cancelled' => ['Cancelled', 'ملغاة'], 'expired' => ['Not paid in time', 'لم تُدفع في الوقت']];
const ER_PAYOUT_RULES  = ['after_visit' => ['A set number of days after the visit date', 'بعد تاريخ الزيارة بعدد أيام محدد'],
                          'month_end'   => ['Once a month, after the month of the visit', 'مرة في الشهر، بعد انتهاء شهر الزيارة'],
                          'agreement'   => ['By hand, as written in the agreement', 'يدويا، كما في الاتفاقية']];
const ER_PAYOUT_STATUS = ['pending' => ['Waiting', 'بالانتظار'], 'paid' => ['Paid', 'مدفوع'], 'cancelled' => ['Cancelled', 'ملغى']];

/* ---------------- the two switches ----------------
   'bookings' = museum tickets; 'courses' = Art Institutes and course booking (split 15 Nov 2026, owner) */
function erBookingsOn(): bool { return erPartOn('bookings'); }
function erCoursesOn(): bool { return erPartOn('courses'); }
function erBookingsReady(): bool {
    return erHasTable('booking_payments') && erHasTable('partner_payouts') && erHasTable('museum_tickets')
        && erHasColumn('courses', 'bookable') && erHasColumn('art_places', 'partner');
}
function erBookingNotReady404(): void { require_once __DIR__ . '/page_cache.php'; http_response_code(404); require __DIR__ . '/404.php'; exit; }
/* For the museum ticket pages: 404 to visitors while hidden; a signed-in admin gets a preview (true) */
function erBookingGate(): bool {
    if (!erBookingsReady()) erBookingNotReady404();
    return erHiddenPageGate('bookings');
}
/* For the course pages, the institute sign-up and dashboard, My bookings: the courses switch */
function erCoursesGate(): bool {
    if (!erBookingsReady()) erBookingNotReady404();
    return erHiddenPageGate('courses');
}
/* For the payment pages, used by courses and tickets: open while either switch is on */
function erPayGate(): bool {
    if (!erBookingsReady()) erBookingNotReady404();
    if (erCoursesOn() || erBookingsOn()) return false;
    require_once __DIR__ . '/order_lib.php'; if (erArtworkBuyOn()) return false;   // buying artworks (owner, 15 Dec 2026)
    return erHiddenPageGate('courses');
}
function erBookingAccountGate(): bool { return erBookingGate(); }
/* Real payments: a payment provider is set up (ERTSSAM's own admin-only test payment does not count).
   Until then a course page offers "Book your seat"; with one it offers "Pay now" (owner, 15 Nov 2026) */
function erCoursePayOn(): bool {
    require_once __DIR__ . '/pay_lib.php';
    return (bool) array_diff(erPayGateways(), ['test']);
}
/* A seat booked before payments were on: waiting for payment, no time limit (hold_until empty) */
function erRegIsBooking(array $r): bool { return ($r['status'] ?? '') === 'pending' && empty($r['hold_until']) && empty($r['paid_at']); }
function erRegPill(array $r): string {
    if (erRegIsBooking($r)) return '<span class="pillx warn">' . erBi('Booked, waiting for payment', 'محجوز، بانتظار الدفع') . '</span>';
    return erPill(ER_REG_STATUS, (string) $r['status']);
}

/* ---------------- money ---------------- */
function erCourseCommission(): float {
    $v = (float) erSetting('course_commission', '10');
    return ($v >= 0 && $v <= 50) ? $v : 10.0;
}
/* $amount = the institute's or museum's price BEFORE VAT. Commission on that price; VAT (vat_lib.php)
   on top when it is active today, so 'gross' is what the customer pays (owner, 28 Nov 2026) */
function erSplit(float $amount, float $rate): array {
    require_once __DIR__ . '/vat_lib.php';
    $fee = round($amount * $rate / 100, 2);
    $vat = erVatOf($amount);
    return ['rate' => $rate, 'commission' => $fee, 'partner' => round($amount - $fee, 2), 'vat' => $vat, 'gross' => round($amount + $vat, 2)];
}
function erSar(float $v): string {
    $n = number_format($v, $v == floor($v) ? 0 : 2);
    return erBi($n . ' SAR', $n . ' ر.س');
}
function erBookRef(string $prefix, string $table): string {
    $abc = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    for ($i = 0; $i < 20; $i++) {
        $n = $prefix . '-' . date('y') . '-'; for ($j = 0; $j < 6; $j++) $n .= $abc[random_int(0, 31)];
        $st = getDB()->prepare("SELECT 1 FROM $table WHERE ref_no = :n"); $st->execute([':n' => $n]);
        if (!$st->fetchColumn()) return $n;
    }
    throw new RuntimeException('no free booking number');
}
function erPill(array $map, string $s): string {
    $w = $map[$s] ?? [$s, $s];
    $cls = in_array($s, ['pending', 'expired'], true) ? ' warn' : (in_array($s, ['approved', 'confirmed', 'paid'], true) ? ' on' : '');
    return '<span class="pillx' . $cls . '">' . erBi($w[0], $w[1]) . '</span>';
}

/* ---------------- holds that ran out ---------------- */
function erBookingCleanup(): void {
    if (!erBookingsReady()) return;
    static $done = false; if ($done) return; $done = true;
    $db = getDB();
    try {
        foreach ($db->query("SELECT id, course_id FROM course_registrations WHERE status = 'pending' AND hold_until IS NOT NULL AND hold_until < NOW() LIMIT 200")->fetchAll() as $r) {
            $db->beginTransaction();
            $n = $db->prepare("UPDATE course_registrations SET status = 'cancelled', cancelled_at = NOW(), hold_until = NULL WHERE id = :id AND status = 'pending'");
            $n->execute([':id' => $r['id']]);
            if ($n->rowCount()) $db->prepare('UPDATE courses SET seats_remaining = LEAST(seats_total, seats_remaining + 1) WHERE id = :c')->execute([':c' => $r['course_id']]);
            $db->commit();
        }
        foreach ($db->query("SELECT id, date_id, people FROM museum_tickets WHERE status = 'pending' AND hold_until IS NOT NULL AND hold_until < NOW() LIMIT 200")->fetchAll() as $t) {
            $db->beginTransaction();
            $n = $db->prepare("UPDATE museum_tickets SET status = 'expired', hold_until = NULL WHERE id = :id AND status = 'pending'");
            $n->execute([':id' => $t['id']]);
            if ($n->rowCount()) $db->prepare('UPDATE museum_ticket_dates SET sold = GREATEST(0, CAST(sold AS SIGNED) - :p) WHERE id = :d')->execute([':p' => (int) $t['people'], ':d' => $t['date_id']]);
            $db->commit();
        }
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('erBookingCleanup: ' . $e->getMessage()); }
}

/* ---------------- institutes and courses ---------------- */
function erMyInstitute(int $userId): ?array {
    $st = getDB()->prepare('SELECT * FROM institutes WHERE user_id = :u ORDER BY id LIMIT 1'); $st->execute([':u' => $userId]);
    return $st->fetch() ?: null;
}
function erCourseGet(int $id): ?array {
    $st = getDB()->prepare('SELECT c.*, i.name_en AS inst_en, i.name_ar AS inst_ar, i.city_en AS inst_city_en, i.city_ar AS inst_city_ar,
                                   i.logo_path AS inst_logo, i.contact_email AS inst_email, i.user_id AS inst_user, i.is_active AS inst_active
                            FROM courses c JOIN institutes i ON i.id = c.institute_id WHERE c.id = :id');
    $st->execute([':id' => $id]);
    return $st->fetch() ?: null;
}
/* Can a visitor see this course page and book it? */
function erCoursePublic(array $c): bool {
    return (int) $c['bookable'] === 1 && $c['status'] === 'approved' && (int) $c['is_active'] === 1 && (int) $c['inst_active'] === 1 && !erIsTestInstitute((int) $c['institute_id']);   // TEST institute: never public (13 Dec 2026)
}
function erCourseOpen(array $c): bool {   // registration open: public, not started, seats left
    return erCoursePublic($c) && ($c['start_date'] === null || $c['start_date'] > date('Y-m-d')) && (int) $c['seats_remaining'] > 0;
}
/* The course form, shared by the institute dashboard: checks every field, returns [values, errors] */
function erCourseFromPost(array $p): array {
    $t = fn(string $k, int $max) => mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) ($p[$k] ?? ''))), 0, $max);
    $v = [
        'title_en' => $t('title_en', 200), 'title_ar' => $t('title_ar', 200),
        'description_en' => $t('description_en', 600), 'description_ar' => $t('description_ar', 600),
        'course_type' => isset(ER_COURSE_TYPES[$p['course_type'] ?? '']) ? $p['course_type'] : 'in_person',
        'level' => isset(ER_COURSE_LEVELS[$p['level'] ?? '']) ? $p['level'] : 'beginner',
        'learn_en' => $t('learn_en', 2000), 'learn_ar' => $t('learn_ar', 2000),
        'materials_included' => !empty($p['materials_included']) ? 1 : 0,
        'start_date' => erFormDate((string) ($p['start_date'] ?? '')), 'end_date' => erFormDate((string) ($p['end_date'] ?? '')),
        'schedule_en' => $t('schedule_en', 300), 'schedule_ar' => $t('schedule_ar', 300),
        'total_hours' => ($h = (float) str_replace(',', '.', (string) ($p['total_hours'] ?? ''))) > 0 ? min(9999, round($h, 1)) : null,
        'price' => max(0, round((float) str_replace(',', '', (string) ($p['price'] ?? '0')), 2)),
        'seats_total' => max(0, min(5000, (int) ($p['seats_total'] ?? 0))),
        'location_en' => $t('location_en', 300), 'location_ar' => $t('location_ar', 300),
        'meeting_link' => $t('meeting_link', 500),
        'course_lang' => isset(ER_COURSE_LANGS[$p['course_lang'] ?? '']) ? $p['course_lang'] : 'ar',
        'age_min' => ($a = (int) ($p['age_min'] ?? 0)) > 0 ? min(99, $a) : null,
        'age_max' => ($b = (int) ($p['age_max'] ?? 0)) > 0 ? min(99, $b) : null,
    ];
    $err = [];
    if (erCourseArtReady()) {   // art type (required) and the exact style (optional), owner 21 Nov 2026
        $art = (string) ($p['art_type'] ?? ''); $sty = (string) ($p['art_style'] ?? '');
        if (!isset(ER_COURSE_ARTS[$art])) { $err[] = ['Please choose the art type', 'يرجى اختيار نوع الفن']; $art = 'painting'; }
        if ($sty !== '' && !isset(erCourseArtStyles()[$art][$sty])) { $err[] = ['Please choose a style of this art type, or leave the style empty', 'يرجى اختيار أسلوب من نوع الفن نفسه، أو ترك الأسلوب فارغا']; $sty = ''; }
        $v['art_type'] = $art; $v['art_style'] = $sty;
    }
    require_once __DIR__ . '/inst_lib.php';
    if (erCourseExtraReady()) {   // for the Art Institutes filters (owner, 25 Nov 2026): who it is for, attendance, length
        foreach (['audience' => [ER_COURSE_AUDIENCE, ['Please choose who the course is for', 'يرجى اختيار لمن الدورة']],
                  'attendance' => [ER_COURSE_ATTENDANCE, ['Please choose the attendance (men, women or mixed)', 'يرجى اختيار الحضور (رجال أو نساء أو مختلط)']],
                  'length_kind' => [ER_COURSE_LENGTH, ['Please choose the length of the course', 'يرجى اختيار مدة الدورة']]] as $k => [$list, $msg]) {
            $x = (string) ($p[$k] ?? '');
            if (!isset($list[$x])) { $err[] = $msg; $x = array_key_first($list); }
            $v[$k] = $x;
        }
    }
    if ($v['title_en'] === '' || $v['title_ar'] === '') $err[] = ['The title is needed in Arabic and English', 'العنوان مطلوب بالعربية والإنجليزية'];
    if ($v['description_en'] === '' || $v['description_ar'] === '') $err[] = ['The short description is needed in Arabic and English', 'الوصف القصير مطلوب بالعربية والإنجليزية'];
    if ($v['learn_en'] === '' || $v['learn_ar'] === '') $err[] = ['Please write what students will learn, in Arabic and English', 'يرجى كتابة ما سيتعلمه الطلاب، بالعربية والإنجليزية'];
    if (!$v['start_date'] || !$v['end_date']) $err[] = ['Please choose the start and end dates', 'يرجى اختيار تاريخ البداية والنهاية'];
    elseif ($v['end_date'] < $v['start_date']) $err[] = ['The end date is before the start date', 'تاريخ النهاية قبل تاريخ البداية'];
    elseif ($v['start_date'] <= date('Y-m-d')) $err[] = ['The start date must be in the future', 'يجب أن يكون تاريخ البداية في المستقبل'];
    if ($v['schedule_en'] === '' || $v['schedule_ar'] === '') $err[] = ['Please write the days and times, in Arabic and English', 'يرجى كتابة الأيام والأوقات، بالعربية والإنجليزية'];
    if ($v['total_hours'] === null) $err[] = ['Please write the total hours', 'يرجى كتابة إجمالي الساعات'];
    if ($v['seats_total'] < 1) $err[] = ['Please write the number of seats', 'يرجى كتابة عدد المقاعد'];
    if ($v['course_type'] === 'in_person' && ($v['location_en'] === '' || $v['location_ar'] === '')) $err[] = ['Please write the location, in Arabic and English', 'يرجى كتابة المكان، بالعربية والإنجليزية'];
    if ($v['course_type'] === 'online') {
        if ($v['meeting_link'] === '') $err[] = ['Please add the meeting link (only registered students see it)', 'يرجى إضافة رابط الاجتماع (يراه الطلاب المسجلون فقط)'];
        else { [$l, $ok] = erSafeLink($v['meeting_link'], 'web'); if ($ok && str_starts_with($l, 'https://')) $v['meeting_link'] = $l; else $err[] = ['The meeting link must be a full https:// address', 'يجب أن يكون رابط الاجتماع عنوانا كاملا يبدأ بـ https://']; }
    }
    if ($v['age_min'] !== null && $v['age_max'] !== null && $v['age_max'] < $v['age_min']) $err[] = ['The age range is the wrong way round', 'نطاق العمر معكوس'];
    return [$v, $err];
}
function erCourseAgeBi(array $c): array {
    $a = $c['age_min'] !== null ? (int) $c['age_min'] : 0; $b = $c['age_max'] !== null ? (int) $c['age_max'] : 0;
    if ($a && $b) return ["Ages $a to $b", "من $a إلى $b سنة"];
    if ($a) return ["Ages $a and up", "من $a سنة فأكثر"];
    if ($b) return ["Up to age $b", "حتى $b سنة"];
    return ['All ages', 'جميع الأعمار'];
}

/* Start a registration: holds one seat for ER_BOOK_HOLD_MIN minutes. Returns [regId, errorBi|null] */
function erCourseHold(int $courseId, array $user, string $name, string $email, string $phone): array {
    $db = getDB();
    try {
        $db->beginTransaction();
        $st = $db->prepare('SELECT * FROM courses WHERE id = :id FOR UPDATE'); $st->execute([':id' => $courseId]);
        $c = $st->fetch();
        $full = $c ? erCourseGet($courseId) : null;
        if (!$c || !$full || !erCoursePublic($full) || ($c['start_date'] !== null && $c['start_date'] <= date('Y-m-d'))) { $db->rollBack(); return [0, ['Registration for this course is closed', 'التسجيل في هذه الدورة مغلق']]; }
        $ex = $db->prepare('SELECT * FROM course_registrations WHERE course_id = :c AND user_id = :u FOR UPDATE');
        $ex->execute([':c' => $courseId, ':u' => (int) $user['id']]);
        $r = $ex->fetch();
        if ($r && $r['status'] === 'confirmed') { $db->rollBack(); return [(int) $r['id'], ['You are already registered for this course', 'أنت مسجل في هذه الدورة بالفعل']]; }
        $holding = $r && $r['status'] === 'pending';
        if (!$holding) {
            if ((int) $c['seats_remaining'] < 1) { $db->rollBack(); return [0, ['Sorry, this course is full', 'عذرا، اكتمل العدد في هذه الدورة']]; }
            $db->prepare('UPDATE courses SET seats_remaining = seats_remaining - 1 WHERE id = :id')->execute([':id' => $courseId]);
        }
        $split = erSplit((float) $c['price'], erCourseCommission());
        $args = [':n' => mb_substr($name, 0, 150), ':e' => mb_substr($email, 0, 190), ':p' => mb_substr($phone, 0, 30), ':am' => $split['gross'],
                 ':cr' => $split['rate'], ':ca' => $split['commission'], ':pa' => $split['partner']];
        if ($r) {
            $db->prepare("UPDATE course_registrations SET status = 'pending', student_name = :n, student_email = :e, student_phone = :p, amount = :am, commission_rate = :cr,
                          commission_amount = :ca, partner_amount = :pa, cancelled_at = NULL, refund_amount = 0, paid_at = NULL, payment_id = NULL,
                          hold_until = NOW() + INTERVAL " . ER_BOOK_HOLD_MIN . " MINUTE, ref_no = COALESCE(ref_no, :ref) WHERE id = :id")
               ->execute($args + [':ref' => erBookRef('C', 'course_registrations'), ':id' => (int) $r['id']]);
            $id = (int) $r['id'];
        } else {
            $db->prepare("INSERT INTO course_registrations (course_id, user_id, status, ref_no, student_name, student_email, student_phone, amount, commission_rate, commission_amount, partner_amount, hold_until)
                          VALUES (:c, :u, 'pending', :ref, :n, :e, :p, :am, :cr, :ca, :pa, NOW() + INTERVAL " . ER_BOOK_HOLD_MIN . " MINUTE)")
               ->execute($args + [':c' => $courseId, ':u' => (int) $user['id'], ':ref' => erBookRef('C', 'course_registrations')]);
            $id = (int) $db->lastInsertId();
        }
        $db->commit();
        erLog('course_book_start', 'course_registration', $id, 'course ' . $courseId, ['type' => erActorType($user['role'] ?? 'collector'), 'id' => (int) $user['id']]);
        return [$id, null];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('erCourseHold: ' . $e->getMessage());
        return [0, ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.']];
    }
}

/* ---------------- "Book your seat" before real payments (owner, 15 Nov 2026) ----------------
   Anyone books with name, email and phone (no account needed). One seat is held, with no time limit,
   until the ERTSSAM team marks it paid or it is cancelled. Saved as status 'pending' with hold_until empty.
   The institute and the admin see it in their dashboards; it goes to Bashro Sales to collect the payment. */
function erCourseBook(int $courseId, ?array $user, string $name, string $email, string $phone, string $lang): array {
    $db = getDB();
    $email = strtolower(trim($email));
    try {
        $db->beginTransaction();
        $st = $db->prepare('SELECT * FROM courses WHERE id = :id FOR UPDATE'); $st->execute([':id' => $courseId]);
        $c = $st->fetch();
        $full = $c ? erCourseGet($courseId) : null;
        if (!$c || !$full || !erCoursePublic($full) || ($c['start_date'] !== null && $c['start_date'] <= date('Y-m-d'))) { $db->rollBack(); return [0, ['Booking for this course is closed', 'الحجز في هذه الدورة مغلق']]; }
        $ex = $db->prepare("SELECT id, ref_no, status FROM course_registrations WHERE course_id = :c AND status IN ('pending','confirmed') AND (student_email = :e" . ($user ? ' OR user_id = :u' : '') . ') LIMIT 1');
        $ex->execute([':c' => $courseId, ':e' => $email] + ($user ? [':u' => (int) $user['id']] : []));
        if ($old = $ex->fetch()) { $db->rollBack(); return [(int) $old['id'], ['You already booked this course. Booking number ' . $old['ref_no'] . '.', 'لقد حجزت هذه الدورة بالفعل. رقم الحجز ' . $old['ref_no'] . '.']]; }
        if ((int) $c['seats_remaining'] < 1) { $db->rollBack(); return [0, ['Sorry, this course is full', 'عذرا، اكتمل العدد في هذه الدورة']]; }
        $db->prepare('UPDATE courses SET seats_remaining = seats_remaining - 1 WHERE id = :id')->execute([':id' => $courseId]);
        $split = erSplit((float) $c['price'], erCourseCommission());
        $uid = $user ? (int) $user['id'] : null;
        if ($uid !== null) {   // an earlier cancelled row of the same account (one row per account and course)
            $old = $db->prepare("SELECT id FROM course_registrations WHERE course_id = :c AND user_id = :u"); $old->execute([':c' => $courseId, ':u' => $uid]);
            if ($oid = $old->fetchColumn()) $db->prepare('UPDATE course_registrations SET user_id = NULL WHERE id = :id')->execute([':id' => (int) $oid]);
        }
        $ref = erBookRef('C', 'course_registrations');
        $db->prepare("INSERT INTO course_registrations (course_id, user_id, status, ref_no, student_name, student_email, student_phone, amount, commission_rate, commission_amount, partner_amount, hold_until, notes)
                      VALUES (:c, :u, 'pending', :ref, :n, :e, :p, :am, :cr, :ca, :pa, NULL, :note)")
           ->execute([':c' => $courseId, ':u' => $uid, ':ref' => $ref, ':n' => mb_substr($name, 0, 150), ':e' => mb_substr($email, 0, 190), ':p' => mb_substr($phone, 0, 30),
                      ':am' => $split['gross'], ':cr' => $split['rate'], ':ca' => $split['commission'], ':pa' => $split['partner'],
                      ':note' => 'Booked before online payment (lang ' . ($lang === 'ar' ? 'ar' : 'en') . ')']);
        $id = (int) $db->lastInsertId();
        $db->commit();
        erLog('course_book_seat', 'course_registration', $id, 'course ' . $courseId, $user ? ['type' => erActorType($user['role'] ?? 'collector'), 'id' => (int) $user['id']] : ['type' => 'system', 'id' => null]);
        if ((float) $c['price'] <= 0) {   // a free course: registered at once, no payment, no commission (owner, 27 Nov 2026)
            erCourseConfirmFree($id);   // the student's confirmation and the institute's "new registration" email
            require_once __DIR__ . '/alert_lib.php';
            erAdminAlert('booking', 'New free course registration: ' . $full['title_en'] . ' · ' . $ref, 'تسجيل جديد في دورة مجانية: ' . $full['title_ar'] . ' · ' . $ref, 'admin_bookings.php#registrations');
            require_once __DIR__ . '/bashro_send.php';
            erBashroCourseBooking($id);   // the lead goes to Bashro, marked free
            return [$id, null];
        }
        erCourseBookedMails($id, $lang);
        require_once __DIR__ . '/alert_lib.php';
        erAdminAlert('booking', 'New course booking (waiting for payment): ' . $full['title_en'] . ' · ' . $ref, 'حجز دورة جديد (بانتظار الدفع): ' . $full['title_ar'] . ' · ' . $ref, 'admin_bookings.php#registrations');
        require_once __DIR__ . '/bashro_send.php';
        erBashroCourseBooking($id);
        return [$id, null];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('erCourseBook: ' . $e->getMessage());
        return [0, ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.']];
    }
}
/* "We received your booking" to the student, and "new booking" to the institute */
function erCourseBookedMails(int $regId, string $lang): void {
    try {
        $st = getDB()->prepare('SELECT * FROM course_registrations WHERE id = :id'); $st->execute([':id' => $regId]); $r = $st->fetch();
        if (!$r) return;
        $c = erCourseGet((int) $r['course_id']); if (!$c) return;
        $h = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
        [$dEn, $dAr] = erDateRangeBi($c['start_date'], $c['end_date']);
        $amt = number_format((float) $r['amount'], (float) $r['amount'] == floor((float) $r['amount']) ? 0 : 2);
        if (filter_var($r['student_email'], FILTER_VALIDATE_EMAIL)) {
            $en = '<p><b>We received your booking.</b></p><p>' . $h($c['title_en']) . '<br>' . $h($c['inst_en']) . '<br>' . $h($dEn) . '</p>'
                . '<p>Booking number: <b>' . $h($r['ref_no']) . '</b><br>Price: ' . $amt . ' SAR</p>'
                . '<p>Your seat is held. The ERTSSAM team will contact you soon to arrange the payment. Your place is confirmed once it is paid.</p>';
            $ar = '<p><b>وصلنا حجزك.</b></p><p>' . $h($c['title_ar']) . '<br>' . $h($c['inst_ar']) . '<br>' . $h($dAr) . '</p>'
                . '<p>رقم الحجز: <b>' . $h($r['ref_no']) . '</b><br>السعر: ' . $amt . ' ر.س</p>'
                . '<p>مقعدك محجوز. سيتواصل معك فريق ارتسام قريبا لترتيب الدفع، ويتأكد مكانك بعد الدفع.</p>';
            erSendMail((string) $r['student_email'], 'We received your booking · وصلنا حجزك: ' . $c['title_en'], $lang === 'ar' ? erBookMailHtml($ar, $en) : erBookMailHtml($en, $ar), true);
        }
        $inst = trim((string) $c['inst_email']);
        if ($inst !== '' && filter_var($inst, FILTER_VALIDATE_EMAIL))
            erSendMail($inst, 'New booking · حجز جديد: ' . $c['title_en'], "A student booked a seat in {$c['title_en']} ({$r['ref_no']}). ERTSSAM is arranging the payment. See your dashboard: " . erSiteBase() . "/institute_dashboard.php?tab=registrations\r\n\r\n"
                . "حجز طالب مقعدا في {$c['title_ar']} ({$r['ref_no']}). يرتب ارتسام الدفع. لوحتك: " . erSiteBase() . '/institute_dashboard.php?tab=registrations');
    } catch (Throwable $e) { error_log('erCourseBookedMails: ' . $e->getMessage()); }
}
/* The ERTSSAM team collected the payment by hand: confirm the seat, make the institute's payout row, send the confirmation */
function erCourseMarkPaid(int $regId, array $actor, string $note = ''): ?array {
    $db = getDB();
    try {
        $db->beginTransaction();
        $st = $db->prepare('SELECT * FROM course_registrations WHERE id = :id FOR UPDATE'); $st->execute([':id' => $regId]); $r = $st->fetch();
        if (!$r || !erRegIsBooking($r)) { $db->rollBack(); return ['This booking is not waiting for payment', 'هذا الحجز ليس بانتظار الدفع']; }
        $db->prepare("UPDATE course_registrations SET status = 'confirmed', paid_at = NOW(), notes = CONCAT(COALESCE(notes, ''), :n) WHERE id = :id")
           ->execute([':n' => "\nPaid outside the site" . ($note !== '' ? ': ' . mb_substr($note, 0, 300) : ''), ':id' => $regId]);
        $c = erCourseGet((int) $r['course_id']);
        if ((float) $r['amount'] > 0)
            $db->prepare("INSERT IGNORE INTO partner_payouts (payee_kind, payee_id, source_kind, source_id, amount, commission, due_on) VALUES ('institute', :i, 'course', :s, :a, :c, :d)")
               ->execute([':i' => (int) $c['institute_id'], ':s' => $regId, ':a' => $r['partner_amount'], ':c' => $r['commission_amount'], ':d' => $c['start_date']]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('erCourseMarkPaid: ' . $e->getMessage()); return ['Something went wrong', 'حدث خطأ']; }
    erLog('course_book_paid_by_hand', 'course_registration', $regId, mb_substr($note, 0, 200), $actor);
    erCourseConfirmMail($regId);
    return null;
}

/* ---------------- "Notify me" leads for an institute with no courses yet (owner, 15 Nov 2026) ---------------- */
function erCourseLeadsReady(): bool { return erHasTable('course_leads'); }
function erCourseLeadSave(?int $instId, ?int $placeId, string $name, string $email, string $phone, string $lang, string $instEn, string $instAr, string $city = '', string $art = ''): ?array {
    if (!erCourseLeadsReady()) return ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.'];
    try {
        $db = getDB();
        $dup = $db->prepare('SELECT id FROM course_leads WHERE phone = :p AND institute_id <=> :i AND place_id <=> :pl AND created_at > (NOW() - INTERVAL 1 DAY) LIMIT 1');
        $dup->execute([':p' => $phone, ':i' => $instId, ':pl' => $placeId]);
        if ($dup->fetchColumn()) return null;   // the same request today: saved once
        $vals = [':i' => $instId, ':pl' => $placeId, ':n' => mb_substr($name, 0, 150), ':e' => mb_substr(strtolower($email), 0, 190), ':p' => mb_substr($phone, 0, 30), ':l' => $lang === 'ar' ? 'ar' : 'en'];
        if (erHasColumn('course_leads', 'city') && erHasColumn('course_leads', 'art_type')) {   // + "Which art?" (21 Nov 2026; courses_art_type.sql)
            $vals[':c'] = mb_substr($city, 0, 120); $vals[':a'] = $art === 'any' || isset(ER_COURSE_ARTS[$art]) ? $art : '';
            $db->prepare('INSERT INTO course_leads (institute_id, place_id, name, email, phone, city, art_type, lang) VALUES (:i, :pl, :n, :e, :p, :c, :a, :l)')->execute($vals);
        } elseif (erHasColumn('course_leads', 'city')) {   // "City or Online" (21 Nov 2026; course_leads_city.sql)
            $vals[':c'] = mb_substr($city, 0, 120);
            $db->prepare('INSERT INTO course_leads (institute_id, place_id, name, email, phone, city, lang) VALUES (:i, :pl, :n, :e, :p, :c, :l)')->execute($vals);
        } else {
            $db->prepare('INSERT INTO course_leads (institute_id, place_id, name, email, phone, lang) VALUES (:i, :pl, :n, :e, :p, :l)')->execute($vals);
        }
        $id = (int) $db->lastInsertId();
        erLog('course_lead', 'course_lead', $id, $instEn !== '' ? $instEn : 'any institute', ['type' => 'system', 'id' => null]);
        require_once __DIR__ . '/alert_lib.php';
        erAdminAlert('booking', 'Notify me (courses): ' . ($instEn !== '' ? $instEn : 'any institute'), 'نبّهني (الدورات): ' . ($instAr !== '' ? $instAr : 'أي معهد'), 'admin_bookings.php#leads');
        require_once __DIR__ . '/bashro_send.php';
        erBashroCourseLead($name, $email, $phone, $lang, $instEn, $city, $art);
        return null;
    } catch (Throwable $e) { error_log('erCourseLeadSave: ' . $e->getMessage()); return ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.']; }
}

/* ---------------- museums and tickets ---------------- */
function erMuseumGet(int $id): ?array {
    if (!erBookingsReady()) return null;
    $st = getDB()->prepare("SELECT * FROM art_places WHERE id = :id AND kind = 'museum'"); $st->execute([':id' => $id]);
    return $st->fetch() ?: null;
}
function erMyMuseum(int $userId): ?array {
    $st = getDB()->prepare("SELECT * FROM art_places WHERE user_id = :u AND kind = 'museum' ORDER BY id LIMIT 1"); $st->execute([':u' => $userId]);
    return $st->fetch() ?: null;
}
function erMuseumTypes(int $placeId, bool $activeOnly = true): array {
    $st = getDB()->prepare('SELECT * FROM museum_ticket_types WHERE place_id = :p' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY sort_order, id');
    $st->execute([':p' => $placeId]); return $st->fetchAll();
}
function erMuseumDates(int $placeId, bool $futureOnly = true): array {
    $st = getDB()->prepare('SELECT * FROM museum_ticket_dates WHERE place_id = :p' . ($futureOnly ? ' AND is_active = 1 AND visit_date >= CURDATE()' : '') . ' ORDER BY visit_date LIMIT 400');
    $st->execute([':p' => $placeId]); return $st->fetchAll();
}
function erMuseumSells(array $p): bool {   // a partner museum with at least one type and one date
    return (int) ($p['partner'] ?? 0) === 1 && $p['status'] === 'published' && erMuseumTypes((int) $p['id']) && erMuseumDates((int) $p['id']);
}
/* The Art Map button: "Buy ticket" (partner) or "Official tickets" (others, if we have a link). Nothing while hidden. */
function erTicketButton(array $p): string {
    if (($p['kind'] ?? '') !== 'museum' || !erBookingsReady() || !erBookingsOn()) return '';
    if (!array_key_exists('partner', $p)) { $p = erMuseumGet((int) ($p['id'] ?? 0)); if (!$p) return ''; }
    if ((int) ($p['partner'] ?? 0) === 1 && erMuseumSells($p))
        return '<a class="btn btn-primary btn-sm m-ticket" href="' . e(erBase() . 'ticket_buy.php?p=' . (int) $p['id']) . '">' . erBi('Buy ticket', 'اشترِ تذكرتك') . '</a>';
    $u = trim((string) ($p['tickets_url'] ?? ''));
    if ($u === '') $u = trim((string) ($p['website'] ?? ''));
    if ($u === '') return '';
    [$link, $ok] = erSafeLink($u, 'web');
    return $ok ? '<a class="btn btn-secondary btn-sm m-ticket" href="' . e($link) . '" target="_blank" rel="noopener">' . erBi('Official tickets', 'التذاكر الرسمية') . ' <span aria-hidden="true">↗</span></a>' : '';
}
/* When a museum is paid for one visit, by its own rule */
function erMuseumDueOn(array $p, string $visitDate): ?string {
    $rule = (string) ($p['payout_rule'] ?? 'after_visit');
    if ($rule === 'agreement') return null;
    if ($rule === 'month_end') return date('Y-m-01', strtotime(date('Y-m-01', strtotime($visitDate)) . ' +1 month'));
    return date('Y-m-d', strtotime($visitDate . ' +' . max(0, (int) ($p['payout_days'] ?? 7)) . ' days'));
}
function erMuseumRuleBi(array $p): array {
    $rule = (string) ($p['payout_rule'] ?? 'after_visit'); $d = (int) ($p['payout_days'] ?? 7);
    $r = match ($rule) {
        'month_end' => ['Paid once a month, after the month of the visit', 'يُدفع مرة في الشهر، بعد انتهاء شهر الزيارة'],
        'agreement' => ['Paid by hand, as written in the agreement', 'يُدفع يدويا، كما في الاتفاقية'],
        default     => ["Paid $d days after the visit date.", "يُدفع بعد $d أيام من تاريخ الزيارة."],
    };
    $note = trim((string) ($p['payout_note'] ?? ''));
    return $note !== '' ? [$r[0] . ' ' . $note, $r[1] . ' ' . $note] : $r;
}
/* Hold tickets for one date: $qty = [typeId => count]. Returns [ticketId, errorBi|null] */
function erTicketHold(array $place, int $dateId, array $qty, array $user, string $name, string $email, string $phone): array {
    $types = []; foreach (erMuseumTypes((int) $place['id']) as $t) $types[(int) $t['id']] = $t;
    $lines = []; $people = 0; $amount = 0.0;
    foreach ($qty as $tid => $n) {
        $n = max(0, min(20, (int) $n)); $tid = (int) $tid;
        if ($n < 1 || !isset($types[$tid])) continue;
        $t = $types[$tid];
        $lines[] = ['type' => $tid, 'en' => $t['name_en'], 'ar' => $t['name_ar'], 'qty' => $n, 'price' => (float) $t['price']];
        $people += $n * max(1, (int) $t['people']); $amount += $n * (float) $t['price'];
    }
    if (!$lines) return [0, ['Please choose at least one ticket', 'يرجى اختيار تذكرة واحدة على الأقل']];
    if ($people > 40) return [0, ['For more than 40 people, please contact us', 'لأكثر من 40 شخصا، يرجى التواصل معنا']];
    $db = getDB();
    try {
        $db->beginTransaction();
        $st = $db->prepare('SELECT * FROM museum_ticket_dates WHERE id = :d AND place_id = :p AND is_active = 1 AND visit_date >= CURDATE() FOR UPDATE');
        $st->execute([':d' => $dateId, ':p' => (int) $place['id']]);
        $d = $st->fetch();
        if (!$d) { $db->rollBack(); return [0, ['Please choose a date', 'يرجى اختيار تاريخ']]; }
        if ((int) $d['capacity'] - (int) $d['sold'] < $people) { $db->rollBack(); return [0, ['Not enough tickets left on this date. Please choose another date or fewer tickets.', 'لا تكفي التذاكر المتبقية في هذا التاريخ. اختر تاريخا آخر أو عددا أقل.']]; }
        $db->prepare('UPDATE museum_ticket_dates SET sold = sold + :n WHERE id = :d')->execute([':n' => $people, ':d' => $dateId]);
        $split = erSplit(round($amount, 2), (float) $place['ticket_commission']);
        $db->prepare("INSERT INTO museum_tickets (ref_no, qr_token, place_id, date_id, visit_date, user_id, buyer_name, buyer_email, buyer_phone, lines_json, people, amount,
                      commission_rate, commission_amount, partner_amount, status, hold_until)
                      VALUES (:ref, :q, :p, :d, :vd, :u, :n, :e, :ph, :l, :pe, :am, :cr, :ca, :pa, 'pending', NOW() + INTERVAL " . ER_BOOK_HOLD_MIN . " MINUTE)")
           ->execute([':ref' => erBookRef('T', 'museum_tickets'), ':q' => bin2hex(random_bytes(20)), ':p' => (int) $place['id'], ':d' => $dateId, ':vd' => $d['visit_date'],
                      ':u' => (int) $user['id'], ':n' => mb_substr($name, 0, 150), ':e' => mb_substr($email, 0, 190), ':ph' => mb_substr($phone, 0, 30),
                      ':l' => json_encode($lines, JSON_UNESCAPED_UNICODE), ':pe' => $people, ':am' => $split['gross'],
                      ':cr' => $split['rate'], ':ca' => $split['commission'], ':pa' => $split['partner']]);
        $id = (int) $db->lastInsertId();
        $db->commit();
        erLog('ticket_book_start', 'museum_ticket', $id, 'place ' . $place['id'], ['type' => erActorType($user['role'] ?? 'collector'), 'id' => (int) $user['id']]);
        return [$id, null];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('erTicketHold: ' . $e->getMessage());
        return [0, ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.']];
    }
}
function erTicketLinesBi(array $t): array {
    $en = []; $ar = [];
    foreach (json_decode((string) $t['lines_json'], true) ?: [] as $l) { $en[] = $l['qty'] . ' × ' . $l['en']; $ar[] = $l['qty'] . ' × ' . $l['ar']; }
    return [implode(', ', $en), implode('، ', $ar)];
}

/* Ticket types and dates: the same form for the museum's dashboard and for the owner (admin_bookings.php) */
/* $dry = true only checks (a museum's request is checked, then waits for the owner's approval: approval_lib.php, owner 16 Nov 2026) */
function erMuseumSetupPost(array $p, array $in, array $actor, bool $dry = false): ?array {
    $db = getDB(); $pid = (int) $p['id']; $do = (string) ($in['do'] ?? '');
    if ($do === 'type_save') {
        $id = (int) ($in['id'] ?? 0);
        $ne = mb_substr(trim((string) ($in['name_en'] ?? '')), 0, 120); $na = mb_substr(trim((string) ($in['name_ar'] ?? '')), 0, 120);
        $price = round((float) str_replace(',', '', (string) ($in['price'] ?? '')), 2); $people = max(1, min(10, (int) ($in['people'] ?? 1)));
        if ($ne === '' || $na === '') return ['The ticket name is needed in Arabic and English', 'اسم التذكرة مطلوب بالعربية والإنجليزية'];
        if ($price <= 0 || $price > 100000) return ['Please write a price above 0', 'يرجى كتابة سعر أكبر من صفر'];
        if ($id && !erMuseumOwnRow('museum_ticket_types', $id, $pid)) return ['Not found', 'غير موجود'];
        if ($dry) return null;
        $args = [':ne' => $ne, ':na' => $na, ':pr' => $price, ':pe' => $people, ':a' => !empty($in['is_active']) ? 1 : 0, ':p' => $pid];
        if ($id) $db->prepare('UPDATE museum_ticket_types SET name_en = :ne, name_ar = :na, price = :pr, people = :pe, is_active = :a WHERE id = :id AND place_id = :p')->execute($args + [':id' => $id]);
        else $db->prepare('INSERT INTO museum_ticket_types (place_id, name_en, name_ar, price, people, is_active) VALUES (:p, :ne, :na, :pr, :pe, :a)')->execute($args);
        erLog('ticket_type_save', 'art_place', $pid, $ne . ' ' . $price, $actor);
        return null;
    }
    if ($do === 'dates_add') {
        $from = erFormDate((string) ($in['from'] ?? '')); $to = erFormDate((string) ($in['to'] ?? '')); $cap = max(1, min(100000, (int) ($in['capacity'] ?? 0)));
        $days = array_map('intval', (array) ($in['wd'] ?? []));
        if (!$from || !$to || $to < $from) return ['Please choose the first and last date', 'يرجى اختيار أول تاريخ وآخر تاريخ'];
        if ($from < date('Y-m-d')) return ['The first date cannot be in the past', 'لا يمكن أن يكون أول تاريخ في الماضي'];
        if ((strtotime($to) - strtotime($from)) / 86400 > 366) return ['Please add at most one year at a time', 'يرجى إضافة سنة واحدة كحد أقصى في كل مرة'];
        if (!$days) return ['Please tick the open days', 'يرجى تحديد أيام العمل'];
        if ($dry) return null;
        $ins = $db->prepare('INSERT INTO museum_ticket_dates (place_id, visit_date, capacity, is_active) VALUES (:p, :d, :c, 1) ON DUPLICATE KEY UPDATE capacity = GREATEST(sold, VALUES(capacity)), is_active = 1');
        $n = 0;
        for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) if (in_array((int) date('w', $t), $days, true)) { $ins->execute([':p' => $pid, ':d' => date('Y-m-d', $t), ':c' => $cap]); $n++; }
        erLog('ticket_dates_add', 'art_place', $pid, "$from..$to $n days cap $cap", $actor);
        return null;
    }
    if ($do === 'date_save') {
        $id = (int) ($in['id'] ?? 0); $cap = max(0, min(100000, (int) ($in['capacity'] ?? 0)));
        if (!erMuseumOwnRow('museum_ticket_dates', $id, $pid)) return ['Not found', 'غير موجود'];
        if ($dry) return null;
        $db->prepare('UPDATE museum_ticket_dates SET capacity = GREATEST(sold, :c), is_active = :a WHERE id = :id AND place_id = :p')
           ->execute([':c' => $cap, ':a' => !empty($in['is_active']) ? 1 : 0, ':id' => $id, ':p' => $pid]);
        erLog('ticket_date_save', 'art_place', $pid, "date $id cap $cap", $actor);
        return null;
    }
    return ['Unknown action', 'إجراء غير معروف'];
}
function erMuseumOwnRow(string $table, int $id, int $pid): bool {
    if (!in_array($table, ['museum_ticket_types', 'museum_ticket_dates'], true)) return false;
    $st = getDB()->prepare("SELECT COUNT(*) FROM $table WHERE id = :id AND place_id = :p"); $st->execute([':id' => $id, ':p' => $pid]);
    return (int) $st->fetchColumn() > 0;
}
/* Only the fields of one ticket-types-and-dates request, kept for the owner's approval */
function erMuseumSetupClean(array $in): array {
    $op = ['do' => (string) ($in['do'] ?? '')];
    foreach (['id', 'name_en', 'name_ar', 'price', 'people', 'from', 'to', 'capacity'] as $k) if (isset($in[$k]) && !is_array($in[$k])) $op[$k] = mb_substr(trim((string) $in[$k]), 0, 120);
    $op['is_active'] = !empty($in['is_active']) ? 1 : 0;
    if ($op['do'] === 'dates_add') { $op['wd'] = array_values(array_unique(array_filter(array_map('intval', (array) ($in['wd'] ?? [])), fn($d) => $d >= 0 && $d <= 6))); if (!empty($op['from'])) $op['from'] = erFormDate($op['from']); if (!empty($op['to'])) $op['to'] = erFormDate($op['to']); }
    return $op;
}
/* One request in plain words [en, ar], for Admin and the museum's dashboard */
function erMuseumSetupWords(array $op, int $pid): array {
    $on = !empty($op['is_active']); $id = (int) ($op['id'] ?? 0);
    if (($op['do'] ?? '') === 'type_save') {
        $p = rtrim(rtrim(number_format((float) str_replace(',', '', (string) ($op['price'] ?? '0')), 2), '0'), '.');
        $n = max(1, (int) ($op['people'] ?? 1));
        $what = ($op['name_en'] ?? '') . ': ' . $p . ' SAR, ' . $n . ($n === 1 ? ' person' : ' people') . ($on ? ', on sale' : ', not on sale');
        $whatAr = ($op['name_ar'] ?? '') . ': ' . $p . ' ر.س، ' . $n . ' ' . ($n === 1 ? 'شخص' : 'أشخاص') . ($on ? '، معروضة' : '، غير معروضة');
        return $id ? ['Change ticket type ' . $what, 'تعديل نوع التذكرة ' . $whatAr] : ['New ticket type ' . $what, 'نوع تذكرة جديد ' . $whatAr];
    }
    if (($op['do'] ?? '') === 'dates_add') {
        $wd = [['Sun', 'الأحد'], ['Mon', 'الاثنين'], ['Tue', 'الثلاثاء'], ['Wed', 'الأربعاء'], ['Thu', 'الخميس'], ['Fri', 'الجمعة'], ['Sat', 'السبت']];
        $de = []; $da = []; foreach ((array) ($op['wd'] ?? []) as $d) if (isset($wd[$d])) { $de[] = $wd[$d][0]; $da[] = $wd[$d][1]; }
        [$re, $ra] = erDateRangeBi((string) ($op['from'] ?? ''), (string) ($op['to'] ?? ''));
        $c = (int) ($op['capacity'] ?? 0);
        return ['Add dates ' . $re . ' (' . implode(', ', $de) . '), ' . $c . ' tickets per day', 'إضافة تواريخ ' . $ra . ' (' . implode('، ', $da) . ')، ' . $c . ' تذكرة في اليوم'];
    }
    if (($op['do'] ?? '') === 'date_save') {
        $st = getDB()->prepare('SELECT visit_date FROM museum_ticket_dates WHERE id = :id AND place_id = :p'); $st->execute([':id' => $id, ':p' => $pid]);
        [$de, $da] = erDateRangeBi((string) ($st->fetchColumn() ?: ''), null); $c = (int) ($op['capacity'] ?? 0);
        return ['Change date ' . $de . ': ' . $c . ' tickets' . ($on ? ', on sale' : ', not on sale'), 'تعديل تاريخ ' . $da . ': ' . $c . ' تذكرة' . ($on ? '، معروض' : '، غير معروض')];
    }
    return ['Change', 'تعديل'];
}
function erMuseumSetupCss(): string {
    return '.ms-row{display:grid;grid-template-columns:1fr 1fr 110px 90px auto auto;gap:var(--space-xs);align-items:end;padding:8px 0;border-bottom:1px solid var(--color-border);}
.ms-row .field{margin:0;}.ms-days{display:flex;flex-wrap:wrap;gap:4px 12px;margin:6px 0 var(--space-sm);}
.ms-dates{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:6px;max-height:420px;overflow:auto;}
.ms-dates form{display:flex;gap:6px;align-items:center;border:1px solid var(--color-border);border-radius:10px;padding:6px 8px;margin:0;font-size:14px;}
.ms-dates input[type=number]{width:72px;padding:4px;min-height:32px;}
@media(max-width:700px){.ms-row{grid-template-columns:1fr 1fr;}}';
}
function erMuseumSetupHtml(array $p, string $action): string {
    $pid = (int) $p['id']; $ar = erIsAr();
    $field = fn($id, $label, $input) => '<div class="field"><label for="' . $id . '">' . $label . '</label>' . $input . '</div>';
    $h = '<div class="card"><h2>' . erBi('Ticket types', 'أنواع التذاكر') . '</h2><p class="mini">' . erBi('For example Adult, Child, Family. "People" is how many people one ticket lets in (a family ticket can be 4).', 'مثل: بالغ، طفل، عائلة. «الأشخاص» هو عدد من تُدخلهم التذكرة الواحدة (تذكرة العائلة قد تكون 4).') . '</p>';
    foreach (array_merge(erMuseumTypes($pid, false), [['id' => 0, 'name_en' => '', 'name_ar' => '', 'price' => '', 'people' => 1, 'is_active' => 1]]) as $t) {
        $k = 'tt' . (int) $t['id'];
        $h .= '<form method="post" action="' . e($action) . '" class="ms-row">' . csrfField() . '<input type="hidden" name="do" value="type_save"><input type="hidden" name="place" value="' . $pid . '"><input type="hidden" name="id" value="' . (int) $t['id'] . '">'
            . $field($k . 'e', erBi('Name (English)', 'الاسم (بالإنجليزية)'), '<input id="' . $k . 'e" name="name_en" maxlength="120" dir="ltr" required value="' . e($t['name_en']) . '">')
            . $field($k . 'a', erBi('Name (Arabic)', 'الاسم (بالعربية)'), '<input id="' . $k . 'a" name="name_ar" maxlength="120" dir="rtl" required value="' . e($t['name_ar']) . '">')
            . $field($k . 'p', erBi('Price (SAR)', 'السعر (ر.س)'), '<input id="' . $k . 'p" name="price" inputmode="decimal" dir="ltr" required value="' . e((string) $t['price']) . '">')
            . $field($k . 'n', erBi('People', 'الأشخاص'), '<input id="' . $k . 'n" name="people" type="number" min="1" max="10" value="' . (int) $t['people'] . '">')
            . '<label class="chk" style="display:flex;gap:6px;align-items:center;margin:0 0 12px"><input type="checkbox" name="is_active" value="1"' . ((int) $t['is_active'] ? ' checked' : '') . '> ' . erBi('On sale', 'معروضة') . '</label>'
            . '<button class="btn btn-' . ((int) $t['id'] ? 'secondary' : 'primary') . ' btn-sm" style="margin-bottom:8px">' . ((int) $t['id'] ? erBi('Save', 'حفظ') : erBi('Add', 'إضافة')) . '</button></form>';
    }
    $h .= '</div><div class="card"><h2>' . erBi('Dates on sale', 'التواريخ المعروضة') . '</h2>'
        . '<form method="post" action="' . e($action) . '">' . csrfField() . '<input type="hidden" name="do" value="dates_add"><input type="hidden" name="place" value="' . $pid . '">'
        . '<div class="g2">' . $field('md-f', erBi('From', 'من'), '<input id="md-f" type="date" name="from" required>') . $field('md-t', erBi('To', 'إلى'), '<input id="md-t" type="date" name="to" required>') . '</div>'
        . $field('md-c', erBi('Tickets per day (people)', 'عدد التذاكر في اليوم (أشخاص)'), '<input id="md-c" name="capacity" type="number" min="1" max="100000" required style="max-width:160px">')
        . '<fieldset style="border:0;padding:0;margin:0"><legend class="mini">' . erBi('Open days', 'أيام العمل') . '</legend><div class="ms-days">';
    $wd = [['Sun', 'الأحد'], ['Mon', 'الاثنين'], ['Tue', 'الثلاثاء'], ['Wed', 'الأربعاء'], ['Thu', 'الخميس'], ['Fri', 'الجمعة'], ['Sat', 'السبت']];
    foreach ($wd as $i => $w) $h .= '<label class="chk" style="display:flex;gap:4px;align-items:center"><input type="checkbox" name="wd[]" value="' . $i . '" checked> ' . erBi($w[0], $w[1]) . '</label>';
    $h .= '</div></fieldset><button class="btn btn-primary btn-sm">' . erBi('Add these dates', 'أضف هذه التواريخ') . '</button></form>';
    $dates = erMuseumDates($pid, false);
    $dates = array_values(array_filter($dates, fn($d) => $d['visit_date'] >= date('Y-m-d')));
    if ($dates) {
        $h .= '<p class="mini" style="margin-top:var(--space-md)">' . erBi('Each date: tickets per day, sold so far, and whether it is on sale', 'لكل تاريخ: التذاكر في اليوم، والمباع حتى الآن، وهل هو معروض') . '</p><div class="ms-dates">';
        foreach ($dates as $d) {
            [$de, $da] = erDateRangeBi($d['visit_date'], null);
            $h .= '<form method="post" action="' . e($action) . '">' . csrfField() . '<input type="hidden" name="do" value="date_save"><input type="hidden" name="place" value="' . $pid . '"><input type="hidden" name="id" value="' . (int) $d['id'] . '">'
                . '<span style="flex:1">' . erBi($de, $da) . '<br><span class="mini">' . erBi((int) $d['sold'] . ' sold', 'مباع ' . (int) $d['sold']) . '</span></span>'
                . '<input type="number" name="capacity" min="' . (int) $d['sold'] . '" value="' . (int) $d['capacity'] . '" aria-label="' . e('Tickets per day · التذاكر في اليوم') . '">'
                . '<input type="checkbox" name="is_active" value="1"' . ((int) $d['is_active'] ? ' checked' : '') . ' aria-label="' . e('On sale · معروض') . '"><button class="btn btn-ghost btn-sm">' . erBi('Save', 'حفظ') . '</button></form>';
        }
        $h .= '</div>';
    }
    return $h . '</div>';
}

/* ---------------- after the money arrives ---------------- */
/* Called once a payment is confirmed (pay_lib.php). Safe to call twice. */
function erBookingPaid(array $pay): bool {
    $db = getDB();
    try {
        $db->beginTransaction();
        $st = $db->prepare('SELECT * FROM booking_payments WHERE id = :id FOR UPDATE'); $st->execute([':id' => (int) $pay['id']]);
        $pay = $st->fetch();
        if (!$pay || $pay['status'] === 'paid') { $db->rollBack(); return (bool) $pay; }
        $db->prepare("UPDATE booking_payments SET status = 'paid', paid_at = NOW() WHERE id = :id")->execute([':id' => (int) $pay['id']]);
        if ($pay['kind'] === 'order') {   // an artwork bought in the Gallery (order_lib.php, owner 15 Dec 2026)
            $db->commit();
            require_once __DIR__ . '/order_lib.php'; require_once __DIR__ . '/pay_lib.php';
            return erOrderArtworkPaid(erPayByToken((string) $pay['token']) ?? $pay);
        }
        if ($pay['kind'] === 'course') {
            $r = $db->prepare('SELECT * FROM course_registrations WHERE id = :id FOR UPDATE'); $r->execute([':id' => (int) $pay['ref_id']]); $reg = $r->fetch();
            if (!$reg) throw new RuntimeException('registration missing');
            if ($reg['status'] === 'cancelled') {   // the hold ran out before the money came: take the seat back if one is free
                $s = $db->prepare('UPDATE courses SET seats_remaining = seats_remaining - 1 WHERE id = :c AND seats_remaining > 0'); $s->execute([':c' => $reg['course_id']]);
                if (!$s->rowCount()) { $db->prepare("UPDATE booking_payments SET note = 'paid after the hold ran out and the course was full: refund needed' WHERE id = :id")->execute([':id' => (int) $pay['id']]); $db->commit(); return false; }
            }
            $db->prepare("UPDATE course_registrations SET status = 'confirmed', paid_at = NOW(), payment_id = :p, hold_until = NULL, cancelled_at = NULL WHERE id = :id")
               ->execute([':p' => (int) $pay['id'], ':id' => (int) $reg['id']]);
            $c = erCourseGet((int) $reg['course_id']);
            $db->prepare("INSERT IGNORE INTO partner_payouts (payee_kind, payee_id, source_kind, source_id, amount, commission, due_on) VALUES ('institute', :i, 'course', :s, :a, :c, :d)")
               ->execute([':i' => (int) $c['institute_id'], ':s' => (int) $reg['id'], ':a' => $reg['partner_amount'], ':c' => $reg['commission_amount'], ':d' => $c['start_date']]);
            $db->commit();
            erLog('course_book_paid', 'course_registration', (int) $reg['id'], $pay['gateway'], ['type' => 'system', 'id' => null]);
            erCourseConfirmMail((int) $reg['id']);
            return true;
        }
        $r = $db->prepare('SELECT * FROM museum_tickets WHERE id = :id FOR UPDATE'); $r->execute([':id' => (int) $pay['ref_id']]); $t = $r->fetch();
        if (!$t) throw new RuntimeException('ticket missing');
        if ($t['status'] === 'expired') {
            $s = $db->prepare('UPDATE museum_ticket_dates SET sold = sold + :n WHERE id = :d AND capacity >= sold + :n2'); $s->execute([':n' => (int) $t['people'], ':n2' => (int) $t['people'], ':d' => $t['date_id']]);
            if (!$s->rowCount()) { $db->prepare("UPDATE booking_payments SET note = 'paid after the hold ran out and the date was full: refund needed' WHERE id = :id")->execute([':id' => (int) $pay['id']]); $db->commit(); return false; }
        }
        $db->prepare("UPDATE museum_tickets SET status = 'paid', paid_at = NOW(), payment_id = :p, hold_until = NULL WHERE id = :id")->execute([':p' => (int) $pay['id'], ':id' => (int) $t['id']]);
        $place = erMuseumGet((int) $t['place_id']);
        $db->prepare("INSERT IGNORE INTO partner_payouts (payee_kind, payee_id, source_kind, source_id, amount, commission, due_on) VALUES ('museum', :m, 'ticket', :s, :a, :c, :d)")
           ->execute([':m' => (int) $t['place_id'], ':s' => (int) $t['id'], ':a' => $t['partner_amount'], ':c' => $t['commission_amount'], ':d' => erMuseumDueOn($place ?: [], (string) $t['visit_date'])]);
        $db->commit();
        erLog('ticket_paid', 'museum_ticket', (int) $t['id'], $pay['gateway'], ['type' => 'system', 'id' => null]);
        erTicketMail((int) $t['id']);
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('erBookingPaid: ' . $e->getMessage());
        return false;
    }
}
/* Free courses: no payment at all */
function erCourseConfirmFree(int $regId): bool {
    $db = getDB();
    $r = $db->prepare("UPDATE course_registrations SET status = 'confirmed', paid_at = NOW(), hold_until = NULL WHERE id = :id AND status = 'pending' AND amount = 0");
    $r->execute([':id' => $regId]);
    if (!$r->rowCount()) return false;
    erLog('course_book_free', 'course_registration', $regId, '', ['type' => 'system', 'id' => null]);
    erCourseConfirmMail($regId);
    return true;
}

/* Cancel (by the admin or the institute / museum), with a refund when it was paid. Returns errorBi or null */
function erBookingCancel(string $kind, int $id, array $actor, bool $refund, string $why = ''): ?array {
    require_once __DIR__ . '/pay_lib.php';
    $db = getDB();
    $table = $kind === 'course' ? 'course_registrations' : 'museum_tickets';
    $st = $db->prepare("SELECT * FROM $table WHERE id = :id"); $st->execute([':id' => $id]); $row = $st->fetch();
    if (!$row) return ['Not found', 'غير موجود'];
    $paidStates = $kind === 'course' ? ['confirmed'] : ['paid'];
    if (!in_array($row['status'], array_merge($paidStates, ['pending']), true)) return ['This one is already closed', 'هذا الحجز مغلق بالفعل'];
    $wasPaid = in_array($row['status'], $paidStates, true) && (float) $row['amount'] > 0 && $row['payment_id'];
    if ($wasPaid && $refund) {
        $p = $db->prepare('SELECT * FROM booking_payments WHERE id = :id'); $p->execute([':id' => (int) $row['payment_id']]); $pay = $p->fetch();
        if (!$pay || !erPayRefund($pay)) return ['The refund could not be made with the payment provider. Nothing was changed.', 'تعذّر الاسترداد لدى مزوّد الدفع. لم يتغير شيء.'];
    }
    try {
        $db->beginTransaction();
        if ($kind === 'course') {
            $u = $db->prepare("UPDATE course_registrations SET status = 'cancelled', cancelled_at = NOW(), hold_until = NULL, refund_amount = :r, notes = :n WHERE id = :id AND status IN ('pending','confirmed')");
            $u->execute([':r' => $wasPaid && $refund ? $row['amount'] : 0, ':n' => mb_substr($why, 0, 1000), ':id' => $id]);
            if ($u->rowCount()) $db->prepare('UPDATE courses SET seats_remaining = LEAST(seats_total, seats_remaining + 1) WHERE id = :c')->execute([':c' => $row['course_id']]);
        } else {
            $u = $db->prepare("UPDATE museum_tickets SET status = 'cancelled', cancelled_at = NOW(), hold_until = NULL, refund_amount = :r WHERE id = :id AND status IN ('pending','paid')");
            $u->execute([':r' => $wasPaid && $refund ? $row['amount'] : 0, ':id' => $id]);
            if ($u->rowCount()) $db->prepare('UPDATE museum_ticket_dates SET sold = GREATEST(0, CAST(sold AS SIGNED) - :p) WHERE id = :d')->execute([':p' => (int) $row['people'], ':d' => $row['date_id']]);
        }
        $db->prepare("UPDATE partner_payouts SET status = 'cancelled' WHERE source_kind = :k AND source_id = :id AND status = 'pending'")->execute([':k' => $kind === 'course' ? 'course' : 'ticket', ':id' => $id]);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('erBookingCancel: ' . $e->getMessage()); return ['Something went wrong', 'حدث خطأ']; }
    erLog($kind === 'course' ? 'course_book_cancel' : 'ticket_cancel', $kind === 'course' ? 'course_registration' : 'museum_ticket', $id, ($wasPaid && $refund ? 'refunded ' : '') . $why, $actor);
    $email = $kind === 'course' ? (string) $row['student_email'] : (string) $row['buyer_email'];
    if ($email !== '' && $row['status'] !== 'pending') {
        require_once __DIR__ . '/request_lib.php';
        erReqTellBuyer($email, 'Your booking is cancelled · تم إلغاء حجزك',
            'Your booking ' . $row['ref_no'] . ' is cancelled.' . ($wasPaid && $refund ? ' The full amount (' . number_format((float) $row['amount'], 2) . ' SAR) is refunded to the way you paid.' : ''),
            'تم إلغاء حجزك ' . $row['ref_no'] . '.' . ($wasPaid && $refund ? ' أعدنا المبلغ كاملا (' . number_format((float) $row['amount'], 2) . ' ر.س) إلى وسيلة الدفع نفسها.' : ''), 'my_bookings.php');
    }
    return null;
}

/* ---------------- emails ---------------- */
function erBookMailHtml(string $en, string $ar, string $extra = ''): string {
    $box = 'font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.7;color:#23314A;';
    return '<div style="' . $box . '">' . $en . '<hr style="border:0;border-top:1px solid #e5e7eb;margin:20px 0">'
         . '<div dir="rtl" style="text-align:right">' . $ar . '</div>' . $extra . '</div>';
}
function erCourseConfirmMail(int $regId): void {
    try {
        $st = getDB()->prepare('SELECT * FROM course_registrations WHERE id = :id'); $st->execute([':id' => $regId]); $r = $st->fetch();
        if (!$r || !filter_var($r['student_email'], FILTER_VALIDATE_EMAIL)) return;
        $c = erCourseGet((int) $r['course_id']); if (!$c) return;
        $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        [$dEn, $dAr] = erDateRangeBi($c['start_date'], $c['end_date']);
        $online = $c['course_type'] === 'online';
        $whereEn = $online ? 'Online. Your meeting link: <a href="' . $h($c['meeting_link']) . '">' . $h($c['meeting_link']) . '</a>' : 'Place: ' . $h($c['location_en']);
        $whereAr = $online ? 'عن بُعد. رابط الاجتماع: <a href="' . $h($c['meeting_link']) . '">' . $h($c['meeting_link']) . '</a>' : 'المكان: ' . $h($c['location_ar']);
        $amt = (float) $r['amount'];
        $en = '<p><b>You are registered.</b></p><p>' . $h($c['title_en']) . '<br>' . $h($c['inst_en']) . '<br>' . $h($dEn) . ' · ' . $h($c['schedule_en']) . '<br>' . $whereEn . '</p>'
            . '<p>Booking number: <b>' . $h($r['ref_no']) . '</b><br>Paid: ' . ($amt > 0 ? number_format($amt, 2) . ' SAR' : 'Free') . '</p>'
            . '<p>See your bookings: <a href="' . erSiteBase() . '/my_bookings.php">' . erSiteBase() . '/my_bookings.php</a></p>';
        $ar = '<p><b>تم تسجيلك.</b></p><p>' . $h($c['title_ar']) . '<br>' . $h($c['inst_ar']) . '<br>' . $h($dAr) . ' · ' . $h($c['schedule_ar']) . '<br>' . $whereAr . '</p>'
            . '<p>رقم الحجز: <b>' . $h($r['ref_no']) . '</b><br>المدفوع: ' . ($amt > 0 ? number_format($amt, 2) . ' ر.س' : 'مجاني') . '</p>'
            . '<p>حجوزاتك: <a href="' . erSiteBase() . '/my_bookings.php?lang=ar">' . erSiteBase() . '/my_bookings.php</a></p>';
        require_once __DIR__ . '/invoice_lib.php';
        [$att, $inv] = erInvoiceAttachFor('course', $regId);   // the receipt or tax invoice travels with this email (27 Nov 2026)
        if ($inv) { $en .= '<p>Your ' . strtolower(erInvTitle($inv)[0]) . ' ' . $h($inv['invoice_no']) . ' is attached as a PDF.</p>'; $ar .= '<p>' . erInvTitle($inv)[1] . ' رقم ' . $h($inv['invoice_no']) . ' مرفق بصيغة PDF.</p>'; }
        if (erSendMail((string) $r['student_email'], 'You are registered · تم تسجيلك: ' . $c['title_en'], erBookMailHtml($en, $ar), true, $mlog, $att ? ['attach' => $att] : []) && $inv && $att) erInvMarkEmailed($inv);
        $inst = trim((string) $c['inst_email']);
        if ($inst !== '' && filter_var($inst, FILTER_VALIDATE_EMAIL))
            erSendMail($inst, 'New registration · تسجيل جديد: ' . $c['title_en'], "A new student registered for {$c['title_en']} ({$r['ref_no']}). See your dashboard: " . erSiteBase() . "/institute_dashboard.php\r\n\r\n"
                . "طالب جديد سجّل في {$c['title_ar']} ({$r['ref_no']}). لوحتك: " . erSiteBase() . '/institute_dashboard.php');
    } catch (Throwable $e) { error_log('erCourseConfirmMail: ' . $e->getMessage()); }
}
function erTicketUrl(array $t): string { return erSiteBase() . '/ticket.php?k=' . $t['qr_token']; }
function erTicketCheckUrl(array $t): string { return erSiteBase() . '/ticket_check.php?k=' . $t['qr_token']; }
function erTicketMail(int $ticketId): void {
    try {
        $st = getDB()->prepare('SELECT * FROM museum_tickets WHERE id = :id'); $st->execute([':id' => $ticketId]); $t = $st->fetch();
        if (!$t || !filter_var($t['buyer_email'], FILTER_VALIDATE_EMAIL)) return;
        $p = erMuseumGet((int) $t['place_id']); if (!$p) return;
        $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        [$lEn, $lAr] = erTicketLinesBi($t);
        [$dEn, $dAr] = erDateRangeBi($t['visit_date'], null);
        $qr = '<p style="text-align:center;margin:20px 0"><img src="' . erSiteBase() . '/ticket_qr.php?k=' . $h($t['qr_token']) . '" width="220" height="220" alt="QR code · رمز QR" style="border:1px solid #e5e7eb"></p>'
            . '<p style="text-align:center"><a href="' . $h(erTicketUrl($t)) . '">' . $h(erTicketUrl($t)) . '</a></p>';
        $en = '<p><b>Your ticket</b></p><p>' . $h($p['name_en']) . '<br>' . $h($p['city_en']) . '<br>Visit date: ' . $h($dEn) . '<br>' . $h($lEn) . '</p>'
            . '<p>Ticket number: <b>' . $h($t['ref_no']) . '</b><br>Paid: ' . number_format((float) $t['amount'], 2) . ' SAR</p><p>Show the QR code at the entrance. It works once.</p>';
        $ar = '<p><b>تذكرتك</b></p><p>' . $h($p['name_ar']) . '<br>' . $h($p['city_ar']) . '<br>تاريخ الزيارة: ' . $h($dAr) . '<br>' . $h($lAr) . '</p>'
            . '<p>رقم التذكرة: <b>' . $h($t['ref_no']) . '</b><br>المدفوع: ' . number_format((float) $t['amount'], 2) . ' ر.س</p><p>اعرض رمز QR عند المدخل. يعمل مرة واحدة.</p>';
        require_once __DIR__ . '/invoice_lib.php';
        [$att, $inv] = erInvoiceAttachFor('ticket', $ticketId);   // the receipt or tax invoice travels with the ticket (27 Nov 2026)
        if ($inv) { $en .= '<p>Your ' . strtolower(erInvTitle($inv)[0]) . ' ' . $h($inv['invoice_no']) . ' is attached as a PDF.</p>'; $ar .= '<p>' . erInvTitle($inv)[1] . ' رقم ' . $h($inv['invoice_no']) . ' مرفق بصيغة PDF.</p>'; }
        if (erSendMail((string) $t['buyer_email'], 'Your ticket · تذكرتك: ' . $p['name_en'], erBookMailHtml($en, $ar, $qr), true, $mlog, $att ? ['attach' => $att] : []) && $inv && $att) erInvMarkEmailed($inv);
    } catch (Throwable $e) { error_log('erTicketMail: ' . $e->getMessage()); }
}

/* ---------------- payouts ---------------- */
function erPayoutDueBi(?string $due): array {
    if ($due === null) return ['By agreement', 'حسب الاتفاقية'];
    [$en, $ar] = erDateRangeBi($due, null);
    return $due <= date('Y-m-d') ? ['Due now (since ' . $en . ')', 'مستحق الآن (منذ ' . $ar . ')'] : ['Due on ' . $en, 'يستحق في ' . $ar];
}
function erPayoutsFor(string $kind, int $payeeId): array {
    $st = getDB()->prepare('SELECT * FROM partner_payouts WHERE payee_kind = :k AND payee_id = :p ORDER BY (status = \'pending\') DESC, due_on IS NULL, due_on, id DESC LIMIT 300');
    $st->execute([':k' => $kind, ':p' => $payeeId]); return $st->fetchAll();
}
function erPayoutTotals(array $rows): array {
    $t = ['earned' => 0.0, 'paid' => 0.0, 'due' => 0.0, 'waiting' => 0.0];
    foreach ($rows as $r) {
        if ($r['status'] === 'cancelled') continue;
        $a = (float) $r['amount']; $t['earned'] += $a;
        if ($r['status'] === 'paid') $t['paid'] += $a;
        elseif ($r['due_on'] !== null && $r['due_on'] <= date('Y-m-d')) $t['due'] += $a;
        else $t['waiting'] += $a;
    }
    return array_map(fn($v) => round($v, 2), $t);
}

/* ---------------- cancellation and refund terms (draft) ---------------- */
const ER_LAW_ECOMMERCE = 'https://laws.boe.gov.sa/BoeLaws/Laws/LawDetails/360de590-0286-4fa5-a243-aa9100c31979/1';
const ER_LAW_MC        = 'https://mc.gov.sa';
/* Each rule: [en, ar, source en, source ar, url] */
function erBookingRules(?bool $courses = null, ?bool $tickets = null): array {
    $courses ??= erCoursesOn(); $tickets ??= erBookingsOn();
    $all = erBookingRulesAll();
    $out = [];
    foreach ($all as $r) {
        $scope = $r[5] ?? 'both';
        if ($scope === 'c' && !$courses) continue;
        if ($scope === 't' && !$tickets) continue;
        if ($scope === 'both' && !$tickets && isset($r[6])) { $r[0] = $r[6]; $r[1] = $r[7]; }   // the course-only wording
        $out[] = $r;
    }
    return $out;
}
/* Every rule: [en, ar, source en, source ar, link, scope c / t / both, course-only en, course-only ar] */
function erBookingRulesAll(): array {
    return [
        ['Courses: you can cancel and get the full amount back until the day before the course starts.',
         'الدورات: يمكنك الإلغاء واسترداد المبلغ كاملا حتى اليوم السابق لبداية الدورة.',
         'E-Commerce Law, Article 13 (the right to cancel within 7 days if the service has not been used). ERTSSAM gives more time than the law.',
         'نظام التجارة الإلكترونية، المادة 13 (حق فسخ العقد خلال 7 أيام ما لم تُستخدم الخدمة). يمنحك ارتسام مدة أطول من النظام.', ER_LAW_ECOMMERCE, 'c'],
        ['Once a course has started, it is not refunded, because the service is being used.',
         'بعد بداية الدورة لا يُسترد المبلغ، لأن الخدمة بدأت تُستخدم.',
         'E-Commerce Law, Article 13 (the right to cancel applies only when the service has not been used).',
         'نظام التجارة الإلكترونية، المادة 13 (حق الفسخ ما لم يُستفد من الخدمة).', ER_LAW_ECOMMERCE, 'c'],
        ['Museum tickets: you can cancel and get the full amount back until the day before your visit date, if the ticket has not been used.',
         'تذاكر المتاحف: يمكنك الإلغاء واسترداد المبلغ كاملا حتى اليوم السابق لتاريخ زيارتك، ما لم تُستخدم التذكرة.',
         'E-Commerce Law, Article 13.', 'نظام التجارة الإلكترونية، المادة 13.', ER_LAW_ECOMMERCE, 't'],
        ['A used ticket, or a visit date that has passed, is not refunded.',
         'التذكرة المستخدمة، أو التي مضى تاريخ زيارتها، لا تُسترد.',
         'E-Commerce Law, Article 13.', 'نظام التجارة الإلكترونية، المادة 13.', ER_LAW_ECOMMERCE, 't'],
        ['If the institute or the museum cancels, changes the date, or the course does not start within 15 days of the agreed date, you get the full amount back.',
         'إذا ألغى المعهد أو المتحف، أو غيّر الموعد، أو لم تبدأ الدورة خلال 15 يوما من الموعد المتفق عليه، يُعاد إليك المبلغ كاملا.',
         'E-Commerce Law, Article 14 (delay of more than 15 days: the right to cancel and get the money back).',
         'نظام التجارة الإلكترونية، المادة 14 (التأخير أكثر من 15 يوما: حق الفسخ واسترداد المبلغ).', ER_LAW_ECOMMERCE, 'both',
         'If the institute cancels, changes the date, or the course does not start within 15 days of the agreed date, you get the full amount back.',
         'إذا ألغى المعهد، أو غيّر الموعد، أو لم تبدأ الدورة خلال 15 يوما من الموعد المتفق عليه، يُعاد إليك المبلغ كاملا.'],
        ['Refunds go back to the same way you paid. We start them within 3 working days of the cancellation.',
         'يعود المبلغ إلى وسيلة الدفع نفسها. نبدأ إجراءه خلال 3 أيام عمل من الإلغاء.',
         'ERTSSAM’s own promise. The details of refunds are in the Implementing Regulations of the E-Commerce Law (Ministry of Commerce).',
         'التزام من ارتسام. تفاصيل الاسترداد في اللائحة التنفيذية لنظام التجارة الإلكترونية (وزارة التجارة).', ER_LAW_MC],
        ['Before you pay, we show the full price, what it includes, the date, and these rules. You get a confirmation email with your booking number.',
         'قبل الدفع نعرض لك السعر كاملا، وما يشمله، والموعد، وهذه القواعد. وتصلك رسالة تأكيد برقم حجزك.',
         'E-Commerce Law, Articles 7 and 8 (clear information before and after the contract).',
         'نظام التجارة الإلكترونية، المادتان 7 و8 (وضوح البيانات قبل التعاقد وبعده).', ER_LAW_ECOMMERCE],
        ['To cancel, write to us from the email you booked with, with your booking number.',
         'للإلغاء، راسلنا من البريد الذي حجزت به، مع رقم الحجز.',
         'ERTSSAM’s own process.', 'إجراء ارتسام.', ''],
    ];
}
/* The Terms section (terms.php shows it only while the switch is on) */
function erBookingTermsHtml(): string {
    $h = '<ol class="bk-rules">';
    foreach (erBookingRules() as $r) {
        $src = $r[4] !== '' ? '<a href="' . e($r[4]) . '" target="_blank" rel="noopener">' . erBi($r[2], $r[3]) . ' ↗</a>' : erBi($r[2], $r[3]);
        $h .= '<li>' . erBi($r[0], $r[1]) . '<br><small>' . erBi('Source: ', 'المصدر: ') . $src . '</small></li>';
    }
    return $h . '</ol>';
}

/* ---------------- a simple page frame for the public booking pages ---------------- */
function erBookTop(string $titleEn, string $titleAr, string $path, bool $preview, string $css = '', bool $noindex = true, string $role = 'role-collector', string $heroPhoto = '', array $desc = []): void {
    $GLOBALS['ER_BOOK_PREVIEW'] = $preview; ?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(); ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => $titleEn, 'ar' => $titleAr, 'path' => $path, 'noindex' => $noindex || $preview, 'desc_en' => (string) ($desc[0] ?? ''), 'desc_ar' => (string) ($desc[1] ?? '')]);   /* a description for Google (15 Dec 2026) */ ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<link rel="stylesheet" href="<?= erAsset('assets/css/nav.css') ?>">
<style>
.page{position:relative;z-index:10;}
.bk{max-width:860px;margin:0 auto;}
.bk .card{padding:var(--space-md);margin-top:var(--space-sm);}
.bk h1{font-size:var(--fs-section);margin:0 0 4px;}
.bk h2{font-size:20px;margin:0 0 var(--space-sm);}
.mini{font-size:var(--fs-caption);color:var(--color-body);}
.kv{display:grid;grid-template-columns:max-content 1fr;gap:6px var(--space-sm);font-size:15px;margin:0;}
.kv dt{font-weight:700;color:var(--color-dark);}
.kv dd{margin:0;overflow-wrap:anywhere;}
.pillx{display:inline-block;font-size:var(--fs-min);font-weight:700;padding:2px 10px;border-radius:var(--radius-pill);border:1px solid var(--color-border-strong);white-space:nowrap;}
.pillx.on{background:rgba(var(--rgb-accent),.1);border-color:rgba(var(--rgb-accent),.35);}
.pillx.warn{background:rgba(var(--rgb-primary),.18);border-color:rgba(var(--rgb-primary),.45);}
.acts{display:flex;gap:var(--space-xs);flex-wrap:wrap;align-items:center;margin-top:var(--space-sm);}
.acts form{margin:0;}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:0 var(--space-sm);}
.bk-rules{margin:0;padding-inline-start:20px;display:grid;gap:10px;font-size:15px;}
.bk-rules small{font-size:var(--fs-caption);color:var(--color-body);}
.bk-rules a{color:var(--color-accent);}
@media(max-width:700px){.g2{grid-template-columns:1fr;}.kv{grid-template-columns:1fr;}.kv dd{margin-bottom:6px;}}
<?= $css ?>
</style>
</head>
<body class="er<?= $heroPhoto !== '' ? ' er-short-hero' : '' ?><?= str_starts_with($path, 'register_') ? ' er-join-form' : '' ?>">
<?php if ($heroPhoto !== '') { require_once __DIR__ . '/studio_lib.php'; echo erStudioBackdrop($heroPhoto); }   /* the short photo title, like Join as an Artist (owner, 29 Nov 2026; only Join as an art institute asks for it) */ ?>
<div class="bg-wrap" aria-hidden="true"></div>
<?php include __DIR__ . '/nav.php'; ?>
<?php if ($preview) echo erHiddenNotice(); ?>
<main class="page dash <?= e($role) ?> dash-wrap"><div class="bk">
<?php }
function erBookBottom(): void { ?>
</div></main>
<?php include __DIR__ . '/footer.php'; ?>
</body></html>
<?php }
