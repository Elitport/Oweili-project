<?php
/* =====================================================================
 *  museum_dashboard.php — a museum's own dashboard. Only its own data.
 *  Museums join themselves (register_museum.php, owner 11 Dec 2026) and wait
 *  for the owner's approval; partner museums can also be made by the owner
 *  in Admin → Art Map.
 *  Always: "My museum" — its Art Map details (description, photo, opening
 *  hours, entry). Every change waits for the owner's approval (museum_lib.php).
 *  Only while museum tickets are switched on (booking_lib.php, a separate
 *  switch never changed here): its tickets, a QR scanner, its ticket types
 *  and dates, and its earnings and payouts.
 *  Tables: art_places, museum_signups, pending_changes, museum_ticket_types,
 *          museum_ticket_dates, museum_tickets, partner_payouts
 * ===================================================================== */
require_once 'config.php';
require_once __DIR__ . '/booking_lib.php';
require_once __DIR__ . '/approval_lib.php';
require_once __DIR__ . '/museum_lib.php';
if (!isLoggedIn()) { header('Location: login.php?next=museum_dashboard.php'); exit; }
$me = currentUser();
if (!$me || ($me['role'] ?? '') !== 'museum') { header('Location: ' . owDashFor($me['role'] ?? '')); exit; }
$ticketsOn = owBookingsReady() && owBookingsOn();   // museum tickets: OFF until the owner switches them on
$p = owMyMuseum((int) $me['id']);
$signup = owMuseumSignupOf((int) $me['id']);
/* not approved yet (or refused): only the status, nothing to edit */
if (!$p || (int) ($me['is_approved'] ?? 0) !== 1) {
    require_once __DIR__ . '/dash_shell.php';
    owDashTop(['titleEn' => 'My museum', 'titleAr' => 'متحفي', 'path' => 'museum_dashboard.php', 'tab' => 'place', 'link' => fn($t) => 'museum_dashboard.php', 'role' => 'role-institute',
        'heading' => ['My museum', 'متحفي'], 'menu' => [[['My museum', 'متحفي'], [['place', 'My museum', 'متحفي', 'place']]]],
        'extraFoot' => [['art_map.php?tab=museums', 'Art Map', 'وجهات', 'mapview']]]); ?>
<div class="card">
  <p class="mini" style="margin:0"><?= owBi('My museum', 'متحفي') ?></p>
  <h1><?= $signup ? owBi((string) $signup['name_en'], (string) $signup['name_ar']) : owBi('My museum', 'متحفي') ?></h1>
  <?php if ($signup && $signup['status'] === 'refused'): ?>
    <div class="alert alert-error" role="status"><?= owBi('Your museum was not approved. Reason: ', 'لم يُعتمد متحفك. السبب: ') . e((string) $signup['reject_reason']) ?></div>
    <p><?= owBi('Questions? Write to ', 'لأي سؤال راسلنا على ') ?><a href="mailto:<?= e(owContactEmail()) ?>" dir="ltr"><?= e(owContactEmail()) ?></a></p>
  <?php else: ?>
    <div class="alert alert-ok" role="status"><?= owBi('Your museum is waiting for the ERTSSAM team’s review. We will email you once it is approved', 'متحفك بانتظار مراجعة فريق ارتسام. سنراسلك بعد اعتماده') ?></div>
    <?php if (!(int) ($me['is_verified'] ?? 1)): ?><p class="mini"><?= owBi('Please confirm your email too: open the link we sent you', 'يرجى أيضا تأكيد بريدك: افتح الرابط الذي أرسلناه لك') ?></p><?php endif; ?>
  <?php endif; ?>
</div>
<?php owDashBottom(); exit;
}
$pid = (int) $p['id']; $db = getDB(); $actor = ['type' => 'museum', 'id' => (int) $me['id']];
$TABS = ['place' => ['My museum', 'متحفي']];
if ($ticketsOn) $TABS += ['tickets' => ['Tickets', 'التذاكر'], 'scan' => ['Scan a ticket', 'امسح تذكرة'], 'setup' => ['Ticket types and dates', 'أنواع التذاكر والتواريخ'], 'money' => ['Earnings and payouts', 'الأرباح والمستحقات']];
$tab = isset($TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : ($ticketsOn ? 'tickets' : 'place');
$err = null; $done = (string) ($_GET['done'] ?? '');
if ($ticketsOn) owBookingCleanup();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $isPlace = ($_POST['do'] ?? '') === 'place';
    $tab = $isPlace ? 'place' : 'setup';
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $err = ['The page was open too long. Please try again.', 'انتهت صلاحية الصفحة. حاول مرة أخرى.'];
    elseif ($isPlace) {
        /* the museum's Art Map details wait for the owner's approval (owner, 11 Dec 2026) */
        [$data, $err] = owMuseumPlaceClean($p, $_POST);
        $photo = '';
        if (!$err && !empty($_FILES['photo']['name'])) { $r = owMuseumPhotoStore($_FILES['photo']); if ($r['ok']) $photo = $r['name']; else $err = $r['err']; }
        if (!$err && $photo !== '') $data['photo'] = $photo;
        if (!$err && !$data) $err = ['Nothing changed', 'لم يتغير شيء'];
        if (!$err && !owSubmitChange((int) $me['id'], 'profile', (int) $me['id'], ['museum_place' => $data])) { if ($photo !== '') owMuseumPhotoDelete($photo); $err = ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.']; }
        if (!$err) { header('Location: museum_dashboard.php?tab=place&done=wait'); exit; }
    } elseif (!$ticketsOn) {
        $err = ['Museum tickets are not switched on yet', 'لم تُفعّل تذاكر المتاحف بعد'];
    } else {
        /* the museum's ticket types and dates wait for the owner's approval (owner, 16 Nov 2026); checked first, then kept aside */
        $err = owMuseumSetupPost($p, $_POST, $actor, true);
        if (!$err && !owSubmitChange((int) $me['id'], 'profile', (int) $me['id'], ['museum_setup' => [owMuseumSetupClean($_POST)]])) $err = ['Something went wrong. Please try again.', 'حدث خطأ. يرجى المحاولة مرة أخرى.'];
        if (!$err) { header('Location: museum_dashboard.php?tab=setup&done=wait'); exit; }
    }
}
if ($ticketsOn) {
$day = owFormDate((string) ($_GET['day'] ?? '')) ?: '';
$sql = "SELECT * FROM museum_tickets WHERE place_id = :p AND status IN ('paid','used','cancelled')" . ($day !== '' ? ' AND visit_date = :d' : '') . ' ORDER BY visit_date DESC, id DESC LIMIT 500';
$st = $db->prepare($sql); $st->execute([':p' => $pid] + ($day !== '' ? [':d' => $day] : [])); $tickets = $st->fetchAll();
$payouts = owPayoutsFor('museum', $pid); $tot = owPayoutTotals($payouts);
$today = $db->prepare("SELECT COUNT(*), COALESCE(SUM(people),0), COALESCE(SUM(status='used'),0) FROM museum_tickets WHERE place_id = :p AND visit_date = CURDATE() AND status IN ('paid','used')");
$today->execute([':p' => $pid]); [$tN, $tPeople, $tUsed] = $today->fetch(PDO::FETCH_NUM);
[$rEn, $rAr] = owMuseumRuleBi($p);
}
$musWait = owPendingChange('profile', (int) $me['id']);
$placeWait = (array) ($musWait['data']['museum_place'] ?? []);

require_once __DIR__ . '/dash_shell.php';
$TICON = ['place' => 'place', 'tickets' => 'ticket', 'scan' => 'scan', 'setup' => 'calendar', 'money' => 'coin'];
$mItems = []; foreach ($TABS as $k => $w) $mItems[] = [$k, $w[0], $w[1], $TICON[$k]];
owDashTop(['titleEn' => 'My museum', 'titleAr' => 'متحفي', 'path' => 'museum_dashboard.php', 'tab' => $tab, 'link' => fn($t) => 'museum_dashboard.php?tab=' . $t, 'role' => 'role-institute',
    'heading' => $TABS[$tab], 'menu' => [[['My museum', 'متحفي'], $mItems]],
    'extraFoot' => [['art_map.php?tab=museums', 'Art Map', 'وجهات', 'mapview']],
    'css' => '
.tbl{width:100%;border-collapse:collapse;font-size:15px;}
.tbl th,.tbl td{padding:8px;border-bottom:1px solid var(--color-border);text-align:start;vertical-align:top;}
#scan-video{width:100%;max-width:420px;border-radius:12px;background:#000;display:none;}
@media(max-width:700px){.tbl thead{display:none;}.tbl td{display:block;border:0;padding:2px 0;}.tbl tr{display:block;border-bottom:1px solid var(--color-border);padding:8px 0;}}
' . ($ticketsOn ? owMuseumSetupCss() : '') . '
.mp-now{display:grid;grid-template-columns:240px 1fr;gap:var(--space-sm);align-items:start;}
.mp-now img{width:100%;height:auto;border-radius:12px;}
.mp-ph{display:flex;align-items:center;justify-content:center;aspect-ratio:8/5;border-radius:12px;background:var(--color-surface-2);color:var(--color-body);font-size:14px;text-align:center;padding:8px;}
@media(max-width:700px){.mp-now{grid-template-columns:1fr;}}
']);
?>
<p class="mini" style="margin:0 0 var(--space-xs)"><?= owBi('My museum', 'متحفي') ?> · <b><?= owBi($p['name_en'], $p['name_ar']) ?></b></p>
<div class="d-alerts">
  <?php if ($ticketsOn && !(int) $p['partner']): ?><div class="alert alert-error" role="status"><?= owBi('Ticket sales are not switched on for your museum yet. The ERTSSAM team will let you know.', 'لم يُفعّل بيع التذاكر لمتحفك بعد. سيبلغك فريق ارتسام.') ?></div><?php endif; ?>
  <?php if ($done === 'wait'): ?><div class="alert alert-ok" role="status"><?= owBi('Sent. Your change waits for the ERTSSAM team’s approval. Visitors see it once it is approved.', 'تم الإرسال. ينتظر تعديلك موافقة فريق ارتسام. يراه الزوار بعد الموافقة.') ?></div>
  <?php elseif ($done): ?><div class="alert alert-ok" role="status"><?= owBi('Saved', 'تم الحفظ') ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error" role="alert"><?= owBi($err[0], $err[1]) ?></div><?php endif; ?>
</div>
<?php if ($ticketsOn): ?><div class="stat-row">
  <div class="card"><span class="mini"><?= owBi('Visitors today', 'زوار اليوم') ?></span><b><?= (int) $tPeople ?></b></div>
  <div class="card"><span class="mini"><?= owBi('Tickets used today', 'تذاكر استُخدمت اليوم') ?></span><b><?= (int) $tUsed ?> / <?= (int) $tN ?></b></div>
  <div class="card"><span class="mini"><?= owBi('Earned (after commission)', 'المكتسب (بعد العمولة)') ?></span><b><?= owSar($tot['earned']) ?></b></div>
  <div class="card"><span class="mini"><?= owBi('Paid to you', 'دُفع لك') ?></span><b><?= owSar($tot['paid']) ?></b></div>
</div><?php endif; ?>

<?php if ($tab === 'place'):
  require_once __DIR__ . '/artmap_lib.php';
  $pv = fn(string $k) => array_key_exists($k, $placeWait) ? $placeWait[$k] : ($p[$k] ?? '');
  $photoBase = owPlacePhotoBase($p); ?>
  <div class="card">
    <h2><?= owBi('Your museum on the Art Map', 'متحفك على وجهات') ?></h2>
    <p class="mini"><?= owBi('Every change waits for the ERTSSAM team’s approval. Visitors see the approved details until then', 'كل تعديل ينتظر موافقة فريق ارتسام. يرى الزوار البيانات المعتمدة حتى ذلك الحين') ?>
      <?php if (($p['status'] ?? '') !== 'published'): ?> · <b><?= owBi('Your place is not shown on the Art Map yet. The ERTSSAM team publishes it after checking it', 'مكانك غير ظاهر على وجهات بعد. ينشره فريق ارتسام بعد مراجعته') ?></b><?php endif; ?></p>
    <?php if ($placeWait): ?><div class="alert alert-ok" role="status"><?= owBi('Your last changes are waiting for approval. The form shows them', 'تعديلاتك الأخيرة بانتظار الموافقة، ويعرضها النموذج') ?><?= !empty($placeWait['photo']) ? ' · ' . owBi('A new photo is waiting too', 'وصورة جديدة بانتظار الموافقة أيضا') : '' ?></div><?php endif; ?>
    <div class="mp-now">
      <?= $photoBase !== '' ? owPlacePicture($photoBase, ($p['name_en'] ?? '') . ' · ' . ($p['name_ar'] ?? ''), 480, 300, false) : '<div class="mp-ph">' . owBi('No photo yet', 'لا توجد صورة بعد') . '</div>' ?>
      <dl class="kv">
        <dt><?= owBi('Name', 'الاسم') ?></dt><dd><?= owBi((string) $p['name_en'], (string) (($p['name_ar'] ?? '') ?: $p['name_en'])) ?></dd>
        <dt><?= owBi('City', 'المدينة') ?></dt><dd><?= owBi((string) $p['city_en'], (string) (($p['city_ar'] ?? '') ?: $p['city_en'])) ?></dd>
        <?php if (owEntryReady()): ?><dt><?= owBi('Entry', 'الدخول') ?></dt><dd><?= owMuseumPlaceShow('entry_kind', $p['entry_kind'] ?? '') ?><?= in_array((string) ($p['entry_kind'] ?? ''), ['paid', 'paid_from'], true) ? ' · ' . owMuseumPlaceShow('entry_price', $p['entry_price'] ?? null) : '' ?></dd><?php endif; ?>
        <?php if (owMuseumHoursReady() && trim((string) $p['hours_en'] . (string) $p['hours_ar']) !== ''): ?><dt><?= owBi('Opening hours', 'أوقات الزيارة') ?></dt><dd><?= owBi(nl2br(e((string) ($p['hours_en'] ?: $p['hours_ar']))), nl2br(e((string) ($p['hours_ar'] ?: $p['hours_en'])))) ?></dd><?php endif; ?>
      </dl>
    </div>
    <p class="mini"><?= owBi('To change the name, city, address or map location, write to ', 'لتغيير الاسم أو المدينة أو العنوان أو الموقع على الخريطة، راسلنا على ') ?><a href="mailto:<?= e(owContactEmail()) ?>" dir="ltr"><?= e(owContactEmail()) ?></a></p>
  </div>
  <form method="post" action="museum_dashboard.php?tab=place" class="card" enctype="multipart/form-data" novalidate><?= csrfField() ?><input type="hidden" name="do" value="place">
    <h2><?= owBi('Change the details', 'عدّل البيانات') ?></h2>
    <div class="g2">
      <div class="field"><label for="mp-de"><?= owBi('Description (English)', 'الوصف (بالإنجليزية)') ?></label><textarea id="mp-de" name="desc_en" rows="4" maxlength="1500" dir="ltr"><?= e((string) $pv('desc_en')) ?></textarea></div>
      <div class="field"><label for="mp-da"><?= owBi('Description (Arabic)', 'الوصف (بالعربية)') ?></label><textarea id="mp-da" name="desc_ar" rows="4" maxlength="1500" dir="rtl"><?= e((string) $pv('desc_ar')) ?></textarea></div>
      <?php if (owMuseumHoursReady()): ?>
      <div class="field"><label for="mp-he"><?= owBi('Opening hours (English)', 'أوقات الزيارة (بالإنجليزية)') ?></label><textarea id="mp-he" name="hours_en" rows="3" maxlength="400" dir="ltr" placeholder="Sun to Thu 9:00 to 17:00"><?= e((string) $pv('hours_en')) ?></textarea></div>
      <div class="field"><label for="mp-ha"><?= owBi('Opening hours (Arabic)', 'أوقات الزيارة (بالعربية)') ?></label><textarea id="mp-ha" name="hours_ar" rows="3" maxlength="400" dir="rtl" placeholder="الأحد إلى الخميس 9:00 إلى 17:00"><?= e((string) $pv('hours_ar')) ?></textarea></div>
      <?php endif; ?>
      <?php if (owEntryReady()): $ek = (string) $pv('entry_kind'); ?>
      <div class="field"><label for="mp-ek"><?= owBi('Entry', 'الدخول') ?></label><select id="mp-ek" name="entry_kind"><option value=""><?= owIsAr() ? 'غير محدد' : 'Not set' ?></option>
        <?php foreach (OW_ENTRY_KINDS as $k => $w): ?><option value="<?= e($k) ?>"<?= $ek === $k ? ' selected' : '' ?>><?= e(owIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="mp-ep"><?= owBi('Entry price in SAR (paid entry only)', 'سعر الدخول بالريال (للدخول المدفوع فقط)') ?></label><input id="mp-ep" name="entry_price" inputmode="decimal" maxlength="10" dir="ltr" value="<?= $pv('entry_price') === null || $pv('entry_price') === '' ? '' : e(rtrim(rtrim((string) $pv('entry_price'), '0'), '.')) ?>"></div>
      <div class="field"><label for="mp-es"><?= owBi('Official page that shows the entry (https:// link, optional)', 'الصفحة الرسمية التي تذكر الدخول (رابط https://، اختياري)') ?></label><input id="mp-es" name="entry_source" type="url" maxlength="500" dir="ltr" placeholder="https://" value="<?= e((string) $pv('entry_source')) ?>"></div>
      <?php endif; ?>
      <div class="field"><label for="mp-ph"><?= owBi('New photo (optional): JPG, PNG or WebP up to 10 MB, no faces', 'صورة جديدة (اختياري): JPG أو PNG أو WebP حتى 10 ميغابايت، بدون وجوه') ?></label><input id="mp-ph" name="photo" type="file" accept="image/jpeg,image/png,image/webp"></div>
    </div>
    <p class="mini"><?= owBi('By sending a photo you confirm you have the right to share it. It shows on the Art Map once approved', 'بإرسال الصورة تؤكد أن لك حق مشاركتها. تظهر على وجهات بعد الموافقة') ?></p>
    <button class="btn btn-primary" type="submit"><?= owBi('Send for approval', 'أرسل للموافقة') ?></button>
  </form>

<?php elseif ($tab === 'tickets'): ?>
  <form class="card acts" method="get" action="museum_dashboard.php" style="margin-top:var(--space-sm)"><input type="hidden" name="tab" value="tickets">
    <div class="field" style="margin:0"><label for="f-day"><?= owBi('Visit date', 'تاريخ الزيارة') ?></label><input id="f-day" type="date" name="day" value="<?= e($day) ?>"></div>
    <button class="btn btn-secondary btn-sm"><?= owBi('Show', 'عرض') ?></button><a class="btn btn-ghost btn-sm" href="museum_dashboard.php?tab=tickets&day=<?= date('Y-m-d') ?>"><?= owBi('Today', 'اليوم') ?></a></form>
  <div class="card">
    <?php if (!$tickets): ?><p><?= owBi('No tickets yet', 'لا تذاكر بعد') ?></p><?php else: ?>
    <table class="tbl"><thead><tr><th><?= owBi('Ticket', 'التذكرة') ?></th><th><?= owBi('Visit date', 'تاريخ الزيارة') ?></th><th><?= owBi('People', 'الأشخاص') ?></th><th><?= owBi('Status', 'الحالة') ?></th></tr></thead><tbody>
    <?php foreach ($tickets as $t): [$lEn, $lAr] = owTicketLinesBi($t); [$de, $da] = owDateRangeBi($t['visit_date'], null); ?>
      <tr><td><b dir="ltr"><?= e($t['ref_no']) ?></b><br><?= e($t['buyer_name']) ?></td><td><?= owBi($de, $da) ?></td><td><?= owBi($lEn, $lAr) ?></td>
        <td><?= owPill(OW_TICKET_STATUS, (string) $t['status']) ?><?php if ($t['status'] === 'paid'): ?> <a class="btn btn-ghost btn-sm" href="ticket_check.php?k=<?= e($t['qr_token']) ?>"><?= owBi('Check in', 'تسجيل الدخول') ?></a><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table><?php endif; ?>
  </div>

<?php elseif ($tab === 'scan'): ?>
  <div class="card">
    <h2><?= owBi('Scan a ticket', 'امسح تذكرة') ?></h2>
    <p><?= owBi('Point the camera at the visitor’s QR code. You can also scan it with your phone’s own camera, or type the ticket number.', 'وجّه الكاميرا إلى رمز QR لدى الزائر. ويمكنك أيضا مسحه بكاميرا جوالك، أو كتابة رقم التذكرة.') ?></p>
    <button class="btn btn-primary" id="scan-start" type="button"><?= owBi('Open the camera', 'افتح الكاميرا') ?></button>
    <p class="mini" id="scan-msg" role="status"></p>
    <video id="scan-video" playsinline muted></video>
    <form method="get" action="ticket_check.php" class="acts" style="margin-top:var(--space-md)">
      <div class="field" style="margin:0"><label for="s-code"><?= owBi('Ticket number', 'رقم التذكرة') ?></label><input id="s-code" name="code" dir="ltr" maxlength="20" placeholder="T-26-XXXXXX" autocapitalize="characters"></div>
      <button class="btn btn-secondary"><?= owBi('Check', 'افحص') ?></button></form>
  </div>
  <script>
  (function(){
    var b = document.getElementById('scan-start'), v = document.getElementById('scan-video'), m = document.getElementById('scan-msg'), ar = document.documentElement.dir === 'rtl';
    b.addEventListener('click', async function(){
      if (!('BarcodeDetector' in window)) { m.textContent = ar ? 'هذا المتصفح لا يقرأ رمز QR. استخدم كاميرا جوالك أو اكتب رقم التذكرة.' : 'This browser cannot read QR codes. Use your phone’s camera or type the ticket number.'; return; }
      try {
        var d = new BarcodeDetector({formats: ['qr_code']});
        var s = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}});
        v.srcObject = s; v.style.display = 'block'; await v.play(); b.disabled = true;
        (async function loop(){
          try { var r = await d.detect(v); if (r.length) { var u = r[0].rawValue || ''; var k = (u.match(/[?&]k=([a-f0-9]{40})/) || [])[1];
            if (k) { s.getTracks().forEach(function(t){ t.stop(); }); location.href = 'ticket_check.php?k=' + k; return; } } } catch (e) {}
          requestAnimationFrame(loop); })();
      } catch (e) { m.textContent = ar ? 'تعذّر فتح الكاميرا' : 'The camera could not be opened'; }
    });
  })();
  </script>

<?php elseif ($tab === 'setup'): $msWait = owPendingChange('profile', (int) $me['id']); $msOps = (array) ($msWait['data']['museum_setup'] ?? []); ?>
  <div class="card">
    <p class="mini" style="margin:0"><?= owBi('Every change to your ticket types and dates waits for the ERTSSAM team’s approval. Visitors see the approved ones until then.', 'كل تعديل على أنواع التذاكر والتواريخ ينتظر موافقة فريق ارتسام. يرى الزوار المعتمد منها حتى ذلك الحين.') ?></p>
    <?php if ($msOps): ?>
    <h2 style="margin-top:var(--space-sm)"><?= owBi('Waiting for approval', 'بانتظار الموافقة') ?></h2>
    <ol class="mini"><?php foreach ($msOps as $mop): [$me1, $ma1] = owMuseumSetupWords((array) $mop, $pid); ?><li><?= owBi($me1, $ma1) ?></li><?php endforeach; ?></ol>
    <?php endif; ?>
  </div>
  <?= owMuseumSetupHtml($p, 'museum_dashboard.php?tab=setup') ?>

<?php else: ?>
  <div class="card">
    <h2><?= owBi('How you are paid', 'كيف تُدفع مستحقاتك') ?></h2>
    <p><?= owBi('For each ticket ERTSSAM keeps ' . rtrim(rtrim(number_format((float) $p['ticket_commission'], 2), '0'), '.') . '% (before VAT). ' . $rEn, 'يحتفظ ارتسام بـ ' . rtrim(rtrim(number_format((float) $p['ticket_commission'], 2), '0'), '.') . '٪ من كل تذكرة (قبل الضريبة). ' . $rAr) ?></p>
    <div class="stat-row">
      <div class="card"><span class="mini"><?= owBi('Earned', 'المكتسب') ?></span><b><?= owSar($tot['earned']) ?></b></div>
      <div class="card"><span class="mini"><?= owBi('Due now', 'مستحق الآن') ?></span><b><?= owSar($tot['due']) ?></b></div>
      <div class="card"><span class="mini"><?= owBi('Not due yet', 'لم يستحق بعد') ?></span><b><?= owSar($tot['waiting']) ?></b></div>
      <div class="card"><span class="mini"><?= owBi('Paid to you', 'دُفع لك') ?></span><b><?= owSar($tot['paid']) ?></b></div>
    </div>
  </div>
  <div class="card">
    <?php if (!$payouts): ?><p><?= owBi('Nothing yet', 'لا شيء بعد') ?></p><?php else: ?>
    <table class="tbl"><thead><tr><th><?= owBi('Ticket', 'التذكرة') ?></th><th><?= owBi('Your share', 'حصتك') ?></th><th><?= owBi('When', 'متى') ?></th><th><?= owBi('Status', 'الحالة') ?></th></tr></thead><tbody>
    <?php $tById = []; foreach ($tickets as $t) $tById[(int) $t['id']] = $t;
      foreach ($payouts as $po): $t = $tById[(int) $po['source_id']] ?? null; [$we, $wa] = owPayoutDueBi($po['due_on']); ?>
      <tr><td dir="ltr"><?= $t ? e($t['ref_no']) : '#' . (int) $po['source_id'] ?></td><td><?= owSar((float) $po['amount']) ?></td>
        <td><?= $po['status'] === 'paid' ? owBi('Paid ' . substr((string) $po['paid_at'], 0, 10), 'دُفع ' . substr((string) $po['paid_at'], 0, 10)) : owBi($we, $wa) ?></td>
        <td><?= owPill(OW_PAYOUT_STATUS, (string) $po['status']) ?></td></tr>
    <?php endforeach; ?></tbody></table><?php endif; ?>
  </div>
<?php endif; ?>
<?php owDashBottom();
