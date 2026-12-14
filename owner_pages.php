<?php
/* =====================================================================
 *  owner_pages.php — the inside of each owner dashboard page.
 *  Only included by owner.php after the sign-in check ($V, $page set).
 * ===================================================================== */
if (!isset($V) || !$V) { http_response_code(404); exit; }
$isOwner = $V['owner'];
$delta = function (float $now, float $before): string {
    if ($now == 0 && $before == 0) return '<span class="o-dl same">' . erBi('Same as before', 'مثل الفترة السابقة') . '</span>';
    $p = erPct($now, $before);
    if ($p === null) return '<span class="o-dl up">' . erBi('New this period', 'جديد في هذه الفترة') . '</span>';
    if ($p == 0) return '<span class="o-dl same">' . erBi('Same as before', 'مثل الفترة السابقة') . '</span>';
    $cls = $p > 0 ? 'up' : 'down'; $arrow = $p > 0 ? '▲' : '▼';
    return '<span class="o-dl ' . $cls . '">' . $arrow . ' ' . erNum(abs($p)) . '% ' . erBi('vs before', 'عن السابقة') . '</span>';
};
$periodBtns = function (array $keep = []) use ($qs): string {
    $d = erOwnerPeriod(); $h = '<div class="o-seg" role="group" aria-label="' . (erIsAr() ? 'الفترة' : 'Period') . '">';
    foreach ([1 => ['Today', 'اليوم'], 7 => ['7 days', '7 أيام'], 30 => ['30 days', '30 يوما']] as $k => $w)
        $h .= '<a class="o-sb' . ($d === $k ? ' on' : '') . '" href="' . e($qs(['d' => $k])) . '"' . ($d === $k ? ' aria-current="true"' : '') . '>' . erBi($w[0], $w[1]) . '</a>';
    return $h . '</div>';
};
$devName = ['phone' => ['Phone', 'جوال'], 'tablet' => ['iPad and tablets', 'آيباد وأجهزة لوحية'], 'computer' => ['Computer', 'كمبيوتر']];
$devIcon = function (?string $d): string {
    $p = ['phone' => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>', 'tablet' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 18h2"/>',
          'computer' => '<rect x="3" y="4" width="18" height="12" rx="1"/><path d="M8 20h8M12 16v4"/>'][$d ?? ''] ?? '<circle cx="12" cy="12" r="2"/>';
    $t = ['phone' => 'Phone · جوال', 'tablet' => 'iPad · آيباد', 'computer' => 'Computer · كمبيوتر'][$d ?? ''] ?? '';
    return '<svg class="o-ic o-dev" viewBox="0 0 24 24" role="img" aria-label="' . e($t ?: (erIsAr() ? 'جهاز غير معروف' : 'Unknown device')) . '">' . $p . '</svg>';
};
$empty = function (string $en, string $ar): string { return '<p class="o-empty">' . erBi($en, $ar) . '</p>'; };

/* =============================== HOME =============================== */
if ($page === 'home'):
    $d = erOwnerPeriod(); $R = erRange($d);
    $hour = (int) (new DateTime('now', new DateTimeZone('Asia/Riyadh')))->format('G');
    $hello = $hour < 12 ? ['Good morning', 'صباح الخير'] : ['Good evening', 'مساء الخير'];
    $name = $isOwner ? erOwnerName() : erPersonName($V['user']);
    $nameAr = $isOwner ? erOwnerNameAr() : $name;
    $can = fn(string $g) => erOwnerCan($V, $g);
    /* key numbers, each compared with the period just before */
    $K = [];
    if ($can('content')) {
        $K[] = ['Visitors', 'الزوار', erKVisitors($R['from'], $R['to']), erKVisitors($R['pfrom'], $R['pto']), false, 'admin.php#stats'];
        $K[] = ['Artworks sent for review', 'أعمال أُرسلت للمراجعة', erKSent($R['from'], $R['to']), erKSent($R['pfrom'], $R['pto']), false, $isOwner ? 'admin.php#pending' : 'subadmin_dashboard.php'];
    }
    if ($can('people')) {
        $K[] = ['New artists', 'فنانون جدد', erKNewUsers('artist', $R['from'], $R['to']), erKNewUsers('artist', $R['pfrom'], $R['pto']), false, 'owner.php?p=crm&t=artist'];
        $K[] = ['New collectors', 'مقتنون جدد', erKNewUsers('collector', $R['from'], $R['to']), erKNewUsers('collector', $R['pfrom'], $R['pto']), false, 'owner.php?p=crm&t=collector'];
    }
    if ($can('money')) {
        $s = erKSales($R['from'], $R['to']); $sp = erKSales($R['pfrom'], $R['pto']);
        $K[] = ['Artwork sales', 'مبيعات الأعمال', $s['value'], $sp['value'], true, 'owner.php?p=money', erBi(erNum($s['n']) . ' sold', erNum($s['n']) . ' مباع')];
        $K[] = ['Course bookings', 'حجوزات الدورات', erKBookings($R['from'], $R['to']), erKBookings($R['pfrom'], $R['pto']), false, 'owner.php?p=orders'];
        $c = $s['commission'] + erKPartnerCommission($R['from'], $R['to']); $cp = $sp['commission'] + erKPartnerCommission($R['pfrom'], $R['pto']);
        $K[] = ['ERTSSAM commission earned', 'عمولة ارتسام المكتسبة', $c, $cp, true, 'owner.php?p=money'];
    }
    if ($isOwner) {   // the owner's six, in this order
        $by = []; foreach ($K as $k) $by[$k[0]] = $k;
        $K = array_values(array_filter([$by['Visitors'] ?? null, $by['New artists'] ?? null, ['Artworks waiting', 'أعمال بانتظار المراجعة',
             (int) erQ('SELECT COUNT(*) FROM artworks a WHERE a.is_approved = 0' . erNotDraftSql('a') . (erHasColumn('artworks', 'rejected_at') ? ' AND a.rejected_at IS NULL' : '')), null, false, 'admin.php#pending',
             erBi(erNum(erKSent($R['from'], $R['to'])) . ' sent in this period', erNum(erKSent($R['from'], $R['to'])) . ' أُرسلت في هذه الفترة')],
             $by['Artwork sales'] ?? null, $by['Course bookings'] ?? null, $by['ERTSSAM commission earned'] ?? null]));
    }
    if ($can('messages')) {
        $mb = erHasTable('sent_messages') ? erQAll("SELECT SUM(status = 'sent' AND DATE(sent_at) BETWEEN :a AND :b) s, SUM(status = 'queued') q FROM sent_messages", [':a' => $R['from'], ':b' => $R['to']])[0] ?? [] : [];
        if (!$isOwner) {
            $K[] = ['Messages sent', 'رسائل أُرسلت', (int) ($mb['s'] ?? 0), null, false, 'owner.php?p=messages'];
            $K[] = ['Messages waiting to go out', 'رسائل بانتظار الإرسال', (int) ($mb['q'] ?? 0), null, false, 'owner.php?p=messages'];
        }
    }
    $tR = $d === 1 ? erRange(7) : $R;
    ?>
    <div class="o-bento<?= $isOwner ? '' : ' sub' ?>">
      <section class="o-t t-hi">
        <div class="o-hi-l">
          <h2 class="o-hello"><?= '<span class="bi-en" lang="en">' . e($hello[0]) . ($name !== '' ? ', ' . erBdi($name) : '') . '</span><span class="bi-ar" lang="ar">' . e($hello[1]) . ($nameAr !== '' ? '، ' . erBdi($nameAr) : '') . '</span>' ?></h2>
          <p class="o-sub"><?= $isOwner ? erBi('Here is ERTSSAM at a glance', 'هذه ارتسام في لمحة') : erBi('Your sections at a glance', 'أقسامك في لمحة') ?> · <?= erODate($R['to']) ?></p>
        </div>
        <?= $periodBtns() ?>
        <div class="o-quick">
          <?php if ($isOwner): ?>
            <a class="o-qa" href="admin.php#pending"><?= $icon('wait') ?><?= erBi('Approvals', 'الموافقات') ?></a>
            <a class="o-qa" href="owner.php?p=messages"><?= $icon('mail') ?><?= erBi('Send a message', 'إرسال رسالة') ?></a>
            <a class="o-qa" href="admin_articles.php"><?= $icon('article') ?><?= erBi('Write an article', 'كتابة مقال') ?></a>
            <a class="o-qa" href="admin_art_map.php"><?= $icon('map') ?><?= erBi('Art Map', 'وجهات') ?></a>
            <a class="o-qa" href="admin_gallery.php"><?= $icon('star') ?><?= erBi('Artist of the week', 'فنان الأسبوع') ?></a>
            <a class="o-qa" href="admin.php?settings=1"><?= $icon('gear') ?><?= erBi('Site settings', 'إعدادات الموقع') ?></a>
          <?php else: ?>
            <?php if ($can('content')): ?><a class="o-qa" href="subadmin_dashboard.php"><?= $icon('art') ?><?= erBi('Approve artworks', 'الموافقة على الأعمال') ?></a><a class="o-qa" href="admin_articles.php"><?= $icon('article') ?><?= erBi('Articles', 'المقالات') ?></a><?php endif; ?>
            <?php if ($can('people')): ?><a class="o-qa" href="owner.php?p=crm&f=due"><?= $icon('users') ?><?= erBi('Follow-ups due', 'متابعات مستحقة') ?></a><?php endif; ?>
            <?php if ($can('messages')): ?><a class="o-qa" href="owner.php?p=messages"><?= $icon('mail') ?><?= erBi('Send a message', 'إرسال رسالة') ?></a><?php endif; ?>
          <?php endif; ?>
        </div>
      </section>

      <?php if ($K): ?>
      <section class="o-kpis" style="--k:<?= count($K) ?>" aria-label="<?= erIsAr() ? 'الأرقام الرئيسية' : 'Key numbers' ?>">
        <?php foreach ($K as $k): ?>
          <a class="o-t o-kpi" href="<?= e($k[5]) ?>">
            <span class="o-kl"><?= erBi($k[0], $k[1]) ?></span>
            <span class="o-kv"><?= $k[4] ? erMoney($k[2]) : erNum($k[2]) ?></span>
            <?php if (isset($k[6])): ?><span class="o-ks"><?= $k[6] ?></span><?php endif; ?>
            <?php if ($k[3] !== null): ?><?= $delta((float) $k[2], (float) $k[3]) ?><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </section>
      <?php endif; ?>

      <?php if ($can('content') || $isOwner):
        $series = ['visitors' => ['Visitors', 'الزوار'], 'accounts' => ['New accounts', 'حسابات جديدة'], 'requests' => ['"I’m Interested"', '«أنا مهتم»'], 'bookings' => ['Course bookings', 'حجوزات الدورات']]; ?>
      <section class="o-t t-trend">
        <div class="o-th"><h2><?= erBi('Trend', 'الاتجاه') ?></h2><span class="o-thn"><?= $d === 1 ? erBi('Last 7 days', 'آخر 7 أيام') : erBi('By day', 'يوما بيوم') ?></span></div>
        <div class="o-tabs">
          <?php $i = 0; foreach ($series as $sk => $sw): ?>
            <input type="radio" name="o-tr" id="tr-<?= $sk ?>" class="o-tr-in"<?= $i++ === 0 ? ' checked' : '' ?>><label for="tr-<?= $sk ?>" class="o-tr-lb"><?= erBi($sw[0], $sw[1]) ?></label>
          <?php endforeach; ?>
          <?php foreach ($series as $sk => $sw): $vals = erDaily($sk, $tR['from'], $tR['to']); ?>
            <div class="o-tr-pane" data-s="<?= $sk ?>"><?= erSvgLine($vals, (erIsAr() ? $sw[1] : $sw[0])) ?><p class="o-thn"><?= erBi('Total', 'المجموع') ?>: <b><?= erNum(array_sum($vals)) ?></b></p></div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>

      <?php if ($isOwner) { require_once __DIR__ . '/identity_lib.php'; echo erIdKeyAlertHtml(); } ?>
      <?php if ($isOwner): $AL = erOwnerAlerts(); ?>
      <section class="o-t t-alert">
        <div class="o-th"><h2><?= erBi('Needs you', 'يحتاجك') ?></h2><?php if ($AL): ?><span class="o-badge hot"><?= erNum(array_sum(array_column($AL, 'n'))) ?></span><?php endif; ?></div>
        <?php if (!$AL): ?><?= $empty('Nothing needs you right now', 'لا شيء يحتاجك الآن') ?><?php else: ?>
          <ul class="o-alerts"><?php foreach ($AL as $a): ?>
            <li><a href="<?= e($a['href']) ?>"><span class="o-an <?= $a['tone'] ?>"><?= erNum($a['n']) ?></span><span><?= erBi($a['en'], $a['ar']) ?></span><span class="o-go" aria-hidden="true">›</span></a></li>
          <?php endforeach; ?></ul>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <?php if ($can('content') || $isOwner): $J = erJourney($R['from'], $R['to']); $first = max(1, (int) $J['steps'][0]['n']); $hasJ = array_sum(array_column($J['steps'], 'n')) > 0; ?>
      <section class="o-t t-journey">
        <div class="o-th"><h2><?= erBi('Visitor journey', 'رحلة الزائر') ?></h2><span class="o-thn"><?= erBi('Browsers, once a day', 'المتصفحات، مرة في اليوم') ?></span></div>
        <?php if (!$hasJ): ?><?= $empty('Counting started on 24 Nov 2026. The journey shows here as visitors come', 'بدأ العد في 24 نوفمبر 2026. تظهر الرحلة هنا مع قدوم الزوار') ?><?php endif; ?>
        <ol class="o-funnel">
          <?php foreach ($J['steps'] as $i => $st): ?>
            <li class="<?= $J['worst'] === $i ? 'worst' : '' ?>">
              <span class="o-fl"><?= erBi($st['en'], $st['ar']) ?></span>
              <span class="o-fbar"><span style="width:<?= max(2, (int) round($st['n'] / $first * 100)) ?>%"></span></span>
              <span class="o-fn"><?= erNum($st['n']) ?></span>
              <?php if ($st['drop'] !== null): ?><span class="o-fd"><bdi dir="ltr">−<?= erNum($st['drop']) ?>%</bdi></span><?php else: ?><span class="o-fd"></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
        <?php if ($J['worst'] !== null && $hasJ): $w = $J['steps'][$J['worst']]; $pv = $J['steps'][$J['worst'] - 1]; ?>
          <p class="o-note"><?= erBi('Biggest drop: ' . $pv['en'] . ' → ' . $w['en'] . ' (−' . erNum($w['drop']) . '%)', 'أكبر انخفاض: ' . $pv['ar'] . ' ← ' . $w['ar'] . ' (' . erNum($w['drop']) . '% انخفاض)') ?></p>
        <?php endif; ?>
      </section>

      <?php $DV = erStatSum('visit', $R['from'], $R['to'], '', '', 'device'); $dvT = array_sum($DV); ?>
      <section class="o-t t-dev">
        <div class="o-th"><h2><?= erBi('Devices', 'الأجهزة') ?></h2></div>
        <?php if ($dvT === 0): ?><?= $empty('No visits counted yet in this period', 'لا زيارات محسوبة بعد في هذه الفترة') ?><?php endif; ?>
        <ul class="o-bars">
          <?php foreach ($devName as $dk => $dw): $n = (int) ($DV[$dk] ?? 0); $pc = $dvT ? (int) round($n / $dvT * 100) : 0; ?>
            <li><span class="o-bl"><?= $devIcon($dk) ?><?= erBi($dw[0], $dw[1]) ?></span><span class="o-bb"><span style="width:<?= $pc ?>%"></span></span><span class="o-bn"><?= erNum($pc) ?>%</span></li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>

      <?php if ($isOwner): $H = erSiteHealth(); ?>
      <section class="o-t t-health">
        <div class="o-th"><h2><?= erBi('Site health', 'صحة الموقع') ?></h2></div>
        <ul class="o-health">
          <li class="<?= $H['errors'] ? 'warn' : 'ok' ?>"><span><?= erBi('Errors in the last 24 hours', 'أخطاء آخر 24 ساعة') ?></span><b><?= erNum($H['errors']) ?></b></li>
          <li class="<?= $H['backup'] && $H['backup'] > time() - 14 * 86400 ? 'ok' : 'warn' ?>"><span><?= erBi('Newest database backup', 'أحدث نسخة احتياطية') ?></span><b><?= $H['backup'] ? erODate(date('Y-m-d', $H['backup'])) : erBi('None', 'لا يوجد') ?></b></li>
          <li class="<?= $H['demo'] ? 'warn' : 'ok' ?>"><span><?= erBi('Demo content', 'المحتوى التجريبي') ?></span><b><?= $H['demo'] ? erBi('Shown to everyone', 'ظاهر للجميع') : erBi('Off', 'مُطفأ') ?></b></li>
          <li class="info"><span><?= erBi('Online payments', 'الدفع الإلكتروني') ?></span><b><?= $H['payments'] ? erBi('On', 'مُشغّل') : erBi('Off', 'مُطفأ') ?></b></li>
          <li class="info"><span><?= erBi('Course booking', 'حجز الدورات') ?></span><b><?= $H['courses'] ? erBi('On', 'مُشغّل') : erBi('Off', 'مُطفأ') ?></b></li>
          <li class="info"><span><?= erBi('Museum tickets', 'تذاكر المتاحف') ?></span><b><?= $H['tickets'] ? erBi('On', 'مُشغّل') : erBi('Off', 'مُطفأ') ?></b></li>
        </ul>
        <a class="o-more" href="admin.php?error_log=1"><?= erBi('Open the error log', 'فتح سجل الأخطاء') ?></a>
      </section>

      <?php $ACT = erRecentActivity(8); ?>
      <section class="o-t t-act">
        <div class="o-th"><h2><?= erBi('Recent activity', 'آخر النشاط') ?></h2></div>
        <?php if (!$ACT): ?><?= $empty('No activity yet', 'لا نشاط بعد') ?><?php else: ?>
        <ul class="o-act">
          <?php foreach ($ACT as $a): [$aen, $aar] = erActionText((string) $a['action']); $who = ER_ACTOR_WORDS[$a['actor_type']] ?? ['Someone', 'شخص'];
            $nm = $a['actor_id'] ? erPersonName(['id' => $a['actor_id'], 'artist_name' => $a['artist_name'], 'full_name_en' => $a['full_name_en']]) : ''; ?>
            <li><?= $devIcon($a['device'] ?? null) ?>
              <span class="o-aw"><b><?= erBi($who[0], $who[1]) ?><?= $nm !== '' ? ' · ' . erBdi($nm) : '' ?></b> <?= erBi($aen, $aar) ?></span>
              <time class="o-at" datetime="<?= e((string) $a['created_at']) ?>"><?= erODate((string) $a['created_at'], true) ?></time></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <?php if ($can('content') || $isOwner): $TOP = erStatSum('artwork', $R['from'], $R['to'], '', '', 'item', 8);
        $titles = []; if ($TOP) foreach (erQAll('SELECT id, title_en, title_ar FROM artworks WHERE id IN (' . implode(',', array_map('intval', array_keys($TOP))) . ')') as $r) $titles[(int) $r['id']] = $r; ?>
      <section class="o-t t-top">
        <div class="o-th"><h2><?= erBi('Most viewed artworks', 'الأعمال الأكثر مشاهدة') ?></h2></div>
        <?php if (!$TOP): ?><?= $empty('No artwork views counted yet in this period', 'لا مشاهدات محسوبة بعد في هذه الفترة') ?><?php else: ?>
          <ol class="o-rank"><?php foreach ($TOP as $id => $n): $t = $titles[(int) $id] ?? null; ?>
            <li><a href="artwork.php?id=<?= (int) $id ?>"><?= $t ? erBi((string) ($t['title_en'] ?: $t['title_ar']), (string) ($t['title_ar'] ?: $t['title_en'])) : '#' . (int) $id ?></a><b><?= erNum($n) ?></b></li>
          <?php endforeach; ?></ol>
        <?php endif; ?>
        <a class="o-more" href="owner.php?p=content&d=<?= $d === 1 ? 7 : $d ?>"><?= erBi('All content statistics', 'كل إحصاءات المحتوى') ?></a>
      </section>
      <?php endif; ?>
    </div>
    <p class="o-foot-note"><?= erBi('Never counted: the owner and the team, robots, data centers and demo content', 'لا يُحسب أبدا: المالك والفريق، والروبوتات، ومراكز البيانات، والمحتوى التجريبي') ?></p>

<?php
/* =============================== ACCOUNTING =============================== */
elseif ($page === 'money'):
    $rows = erMonthReport(12); $vat = erVat(); $po = erPayoutsOpen();
    $sum = function (string $k) use ($rows) { return array_sum(array_column($rows, $k)); };
    $thisM = $rows[0] ?? null; ?>
    <div class="o-grid4">
      <div class="o-t o-kpi"><span class="o-kl"><?= erBi('ERTSSAM commission this month', 'عمولة ارتسام هذا الشهر') ?></span><span class="o-kv"><?= erMoney($thisM['commission'] ?? 0) ?></span></div>
      <div class="o-t o-kpi"><span class="o-kl"><?= erBi('ERTSSAM commission, last 12 months', 'عمولة ارتسام، آخر 12 شهرا') ?></span><span class="o-kv"><?= erMoney($sum('commission')) ?></span></div>
      <div class="o-t o-kpi"><span class="o-kl"><?= erBi('Artist payouts waiting', 'دفعات الفنانين المنتظرة') ?></span><span class="o-kv"><?= erMoney($po['artists']) ?></span><span class="o-ks"><?= erBi(erNum($po['artists_n']) . ($po['artists_n'] === 1 ? ' payout' : ' payouts'), erNum($po['artists_n']) . ' دفعة') ?></span></div>
      <div class="o-t o-kpi"><span class="o-kl"><?= erBi('Institute and museum payouts waiting', 'دفعات المعاهد والمتاحف المنتظرة') ?></span><span class="o-kv"><?= erMoney($po['partners']) ?></span><span class="o-ks"><?= erBi(erNum($po['partners_n']) . ($po['partners_n'] === 1 ? ' payout' : ' payouts'), erNum($po['partners_n']) . ' دفعة') ?></span></div>
    </div>
    <section class="o-t">
      <div class="o-th"><h2><?= erBi('Month by month', 'شهرا بشهر') ?></h2>
        <a class="btn btn-secondary btn-sm" href="owner.php?p=money&csv=1" data-no-prefetch><?= erBi('Export to Excel (CSV)', 'تصدير إلى Excel (CSV)') ?></a></div>
      <p class="o-note"><?= erBi('Commission is before VAT, each sale at the rate on its sale day. Sales are artworks marked as sold; course and ticket money counts once it is paid', 'العمولة قبل ضريبة القيمة المضافة، وكل بيع بالنسبة المعمول بها يوم بيعه. المبيعات هي الأعمال المعلّمة كمباعة، وأموال الدورات والتذاكر تُحسب بعد دفعها') ?>
        · <?= $vat['on'] ? erBi('VAT on ERTSSAM commission: ' . erNum($vat['rate'], 1) . '% (for your reports only, not a tax invoice)', 'ضريبة القيمة المضافة على عمولة ارتسام: ' . erNum($vat['rate'], 1) . '% (لتقاريرك فقط، وليست فاتورة ضريبية)') : erBi('VAT is off in Owner settings', 'ضريبة القيمة المضافة مُطفأة في إعدادات المالك') ?></p>
      <div class="o-tablewrap"><table class="o-table">
        <thead><tr><th><?= erBi('Month', 'الشهر') ?></th><th><?= erBi('Artworks sold', 'أعمال مباعة') ?></th><th><?= erBi('Artwork sales', 'مبيعات الأعمال') ?></th>
          <th><?= erBi('Commission on artworks', 'العمولة على الأعمال') ?></th><th><?= erBi('Artists’ share', 'حصة الفنانين') ?></th><th><?= erBi('Courses and tickets paid', 'الدورات والتذاكر المدفوعة') ?></th>
          <th><?= erBi('Commission on courses and tickets', 'العمولة على الدورات والتذاكر') ?></th><th><?= erBi('Institutes and museums share', 'حصة المعاهد والمتاحف') ?></th>
          <th><?= erBi('ERTSSAM commission', 'عمولة ارتسام') ?></th><?php if ($vat['on']): ?><th><?= erBi('VAT on commission', 'الضريبة على العمولة') ?></th><?php endif; ?>
          <th><?= erBi('Refunds', 'المبالغ المستردة') ?></th><th><?= erBi('Payouts paid', 'دفعات مدفوعة') ?></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr><th scope="row"><?= erMonthBi($r['month']) ?></th><td><?= erNum($r['sold']) ?></td><td><?= erMoney($r['sales']) ?></td><td><?= erMoney($r['art_com']) ?></td><td><?= erMoney($r['artist_share']) ?></td>
              <td><?= erMoney($r['partner_sales']) ?></td><td><?= erMoney($r['partner_com']) ?></td><td><?= erMoney($r['partner_share']) ?></td><td><b><?= erMoney($r['commission']) ?></b></td>
              <?php if ($vat['on']): ?><td><?= erMoney($r['vat']) ?></td><?php endif; ?><td><?= erMoney($r['refunds']) ?></td><td><?= erMoney($r['paid_out']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row"><?= erBi('12 months', '12 شهرا') ?></th><td><?= erNum($sum('sold')) ?></td><td><?= erMoney($sum('sales')) ?></td><td><?= erMoney($sum('art_com')) ?></td><td><?= erMoney($sum('artist_share')) ?></td>
          <td><?= erMoney($sum('partner_sales')) ?></td><td><?= erMoney($sum('partner_com')) ?></td><td><?= erMoney($sum('partner_share')) ?></td><td><b><?= erMoney($sum('commission')) ?></b></td>
          <?php if ($vat['on']): ?><td><?= erMoney($sum('vat')) ?></td><?php endif; ?><td><?= erMoney($sum('refunds')) ?></td><td><?= erMoney($sum('paid_out')) ?></td></tr></tfoot>
      </table></div>
    </section>
    <?php if ($isOwner): require_once __DIR__ . '/invoice_lib.php'; $iq = mb_substr(trim((string) ($_GET['iq'] ?? '')), 0, 60); $invs = erInvAll(200, $iq); $taxNow = erInvTaxNow(); ?>
    <section class="o-t" id="invoices">
      <div class="o-th"><h2><?= erBi('Invoices', 'الفواتير') ?></h2>
        <form method="get" action="owner.php#invoices" class="o-inline-search" role="search"><input type="hidden" name="p" value="money">
          <label class="sr-only" for="iq"><?= erBi('Search invoices', 'ابحث في الفواتير') ?></label>
          <input id="iq" name="iq" type="search" value="<?= e($iq) ?>" placeholder="<?= e(erIsAr() ? 'رقم أو اسم أو بريد' : 'Number, name or email') ?>">
          <button class="btn btn-secondary btn-sm" type="submit"><?= erBi('Search', 'بحث') ?></button></form></div>
      <p class="o-note"><?= $taxNow['tax']
          ? erBi('New invoices are tax invoices with VAT ' . erNum($taxNow['rate'], 1) . '% included and your VAT number', 'الفواتير الجديدة فواتير ضريبية شاملة ضريبة القيمة المضافة ' . erNum($taxNow['rate'], 1) . '% ومعها رقمك الضريبي')
          : erBi('New invoices are purchase receipts, "Not a tax invoice", with no VAT. They become tax invoices once you turn VAT on with a VAT number', 'الفواتير الجديدة إيصالات شراء «ليست فاتورة ضريبية» وبلا ضريبة. وتصبح فواتير ضريبية عندما تفعّل الضريبة مع رقم ضريبي') ?>
        · <?= erBi('Full ZATCA e-invoicing (Fatoora) is not built yet', 'الفوترة الإلكترونية الكاملة من هيئة الزكاة (فاتورة) لم تُبنَ بعد') ?></p>
      <?php if (!$invs): ?><p class="o-empty"><?= $iq !== '' ? erBi('No invoice matches your search', 'لا توجد فاتورة تطابق البحث') : erBi('No invoices yet. One is made with every purchase', 'لا فواتير بعد. تُنشأ فاتورة مع كل عملية شراء') ?></p>
      <?php else: ?><div class="o-tablewrap"><table class="o-table">
        <thead><tr><th><?= erBi('Number', 'الرقم') ?></th><th><?= erBi('Date', 'التاريخ') ?></th><th><?= erBi('Customer', 'العميل') ?></th><th><?= erBi('Item', 'البند') ?></th>
          <th><?= erBi('Order or booking', 'الطلب أو الحجز') ?></th><th><?= erBi('Amount', 'المبلغ') ?></th><th><?= erBi('VAT', 'الضريبة') ?></th><th><?= erBi('Type', 'النوع') ?></th><th><?= erBi('Emailed', 'أُرسلت') ?></th></tr></thead>
        <tbody><?php foreach ($invs as $iv): [$tEn, $tAr] = erInvTitle($iv); ?>
          <tr><td><a href="invoice.php?no=<?= e(rawurlencode($iv['invoice_no'])) ?>" target="_blank" rel="noopener" data-no-prefetch><bdi dir="ltr"><?= e($iv['invoice_no']) ?></bdi></a></td>
            <td><?= erODate($iv['issued_at']) ?></td><td><?= e((string) $iv['customer_name']) ?><br><span class="o-sm"><?= e((string) $iv['customer_email']) ?></span></td>
            <td><?= erBi((string) $iv['item_en'], (string) $iv['item_ar']) ?></td><td><bdi dir="ltr"><?= e((string) $iv['ref_no']) ?></bdi></td><td><?= erMoney($iv['amount']) ?></td>
            <td><?= (int) $iv['is_tax'] === 1 ? erMoney($iv['vat_amount']) : '—' ?></td><td><?= erBi($tEn, $tAr) ?></td><td><?= $iv['emailed_at'] ? erODate($iv['emailed_at']) : '—' ?></td></tr>
        <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($isOwner): ?><p class="o-foot-note"><a href="admin_bookings.php"><?= erBi('Mark course payouts as paid in Manage courses and tickets', 'سجّل دفع مستحقات الدورات في إدارة الدورات والتذاكر') ?></a> · <a href="admin_orders.php"><?= erBi('Artwork orders and escrow', 'طلبات الأعمال والضمان') ?></a> · <a href="owner.php?p=settings#vat"><?= erBi('VAT settings', 'إعدادات الضريبة') ?></a></p><?php endif; ?>

<?php
/* =============================== ORDERS (read only) =============================== */
elseif ($page === 'orders'):
    $v = (string) ($_GET['v'] ?? 'bookings'); $V2 = ['bookings' => ['Course bookings', 'حجوزات الدورات'], 'orders' => ['Orders', 'الطلبات'], 'tickets' => ['Museum tickets', 'تذاكر المتاحف'], 'payments' => ['Payments', 'المدفوعات'], 'payouts' => ['Payouts', 'الدفعات للمستحقين']];
    if (!isset($V2[$v])) $v = 'bookings'; ?>
    <p class="o-note"><?= erBi('Read only. To change something, open its own admin page', 'للعرض فقط. لتغيير أي شيء افتح صفحة الإدارة الخاصة به') ?></p>
    <div class="o-seg o-seg-wide" role="tablist"><?php foreach ($V2 as $k => $w): ?><a class="o-sb<?= $v === $k ? ' on' : '' ?>" href="owner.php?p=orders&v=<?= $k ?>"<?= $v === $k ? ' aria-current="true"' : '' ?>><?= erBi($w[0], $w[1]) ?></a><?php endforeach; ?></div>
    <section class="o-t">
    <?php
    $tbl = function (array $head, array $rows, callable $cell) use ($empty) {
        if (!$rows) { echo $empty('Nothing here yet', 'لا شيء هنا بعد'); return; }
        echo '<div class="o-tablewrap"><table class="o-table"><thead><tr>';
        foreach ($head as $h) echo '<th>' . erBi($h[0], $h[1]) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $r) { echo '<tr>'; foreach ($cell($r) as $c) echo '<td>' . $c . '</td>'; echo '</tr>'; }
        echo '</tbody></table></div>';
    };
    $stw = fn(string $s) => '<span class="o-pill s-' . e($s) . '">' . e($s) . '</span>';
    if ($v === 'bookings') {
        $col = erHasColumn('course_registrations', 'registered_at') ? 'r.registered_at' : 'NULL';
        $hasM = erHasColumn('course_registrations', 'amount');
        $rows = erHasTable('course_registrations') ? erQAll("SELECT r.id, r.status, $col AS at, " . ($hasM ? 'r.ref_no, r.student_name, r.amount, r.paid_at' : "'' ref_no, '' student_name, 0 amount, NULL paid_at") . ", c.title_en, c.title_ar
            FROM course_registrations r LEFT JOIN courses c ON c.id = r.course_id ORDER BY r.id DESC LIMIT 50") : [];
        $tbl([['Date', 'التاريخ'], ['Booking', 'الحجز'], ['Course', 'الدورة'], ['Student', 'الطالب'], ['Amount', 'المبلغ'], ['Status', 'الحالة'], ['Paid', 'الدفع']], $rows,
            fn($r) => [erODate($r['at']), e((string) ($r['ref_no'] ?: '#' . $r['id'])), erBi((string) $r['title_en'], (string) ($r['title_ar'] ?: $r['title_en'])), e((string) $r['student_name']), erMoney($r['amount']), $stw((string) $r['status']), $r['paid_at'] ? erODate($r['paid_at']) : '—']);
    } elseif ($v === 'orders') {
        require_once __DIR__ . '/address_lib.php';
        $addrCol = erAddrReady() && erAddrAllowed() && erHasColumn('orders', 'address_id');   // the delivery address: the owner and the ticked sub-admins only (owner, 29 Nov 2026)
        $rows = erHasTable('orders') ? erQAll('SELECT id, order_no, kind, title, amount, commission_amount, status, created_at' . ($addrCol ? ', address_id' : '') . ' FROM orders ORDER BY id DESC LIMIT 50') : [];
        echo '<p class="o-note">' . erBi('Online payments are switched off, so there are no orders yet', 'الدفع الإلكتروني مُطفأ، لذلك لا توجد طلبات بعد') . '</p>';
        $head = [['Date', 'التاريخ'], ['Order', 'الطلب'], ['Kind', 'النوع'], ['Title', 'العنوان'], ['Amount', 'المبلغ'], ['Commission', 'العمولة'], ['Status', 'الحالة']];
        if ($addrCol) $head[] = ['Delivery address', 'عنوان التوصيل'];
        $tbl($head, $rows, function ($r) use ($stw, $addrCol) {
            $c = [erODate($r['created_at']), e((string) $r['order_no']), e((string) $r['kind']), e((string) $r['title']), erMoney($r['amount']), erMoney($r['commission_amount']), $stw((string) $r['status'])];
            if ($addrCol) $c[] = $r['address_id'] ? '<a href="' . e(erAddrViewUrl('o', (int) $r['id'])) . '" target="_blank" rel="noopener">' . erBi('Open', 'افتح') . '</a>' : '—';
            return $c; });
    } elseif ($v === 'tickets') {
        $rows = erHasTable('museum_tickets') ? erQAll('SELECT t.ref_no, t.visit_date, t.people, t.amount, t.status, t.created_at, p.name_en, p.name_ar FROM museum_tickets t LEFT JOIN art_places p ON p.id = t.place_id ORDER BY t.id DESC LIMIT 50') : [];
        $tbl([['Date', 'التاريخ'], ['Ticket', 'التذكرة'], ['Museum', 'المتحف'], ['Visit', 'الزيارة'], ['People', 'الأشخاص'], ['Amount', 'المبلغ'], ['Status', 'الحالة']], $rows,
            fn($r) => [erODate($r['created_at']), e((string) $r['ref_no']), erBi((string) $r['name_en'], (string) ($r['name_ar'] ?: $r['name_en'])), erODate($r['visit_date']), erNum($r['people']), erMoney($r['amount']), $stw((string) $r['status'])]);
    } elseif ($v === 'payments') {
        $rows = erHasTable('booking_payments') ? erQAll('SELECT kind, ref_id, amount, gateway, test_mode, status, created_at, paid_at FROM booking_payments ORDER BY id DESC LIMIT 50') : [];
        $tbl([['Date', 'التاريخ'], ['For', 'مقابل'], ['Amount', 'المبلغ'], ['Way', 'الطريقة'], ['Test', 'تجربة'], ['Status', 'الحالة']], $rows,
            fn($r) => [erODate($r['created_at']), e($r['kind'] . ' #' . $r['ref_id']), erMoney($r['amount']), e((string) $r['gateway']), (int) $r['test_mode'] ? erBi('Yes', 'نعم') : erBi('No', 'لا'), $stw((string) $r['status'])]);
    } else {
        $a = erHasTable('payouts') ? erQAll("SELECT 'artist' who, p.amount, p.status, p.reference, p.created_at, COALESCE(NULLIF(u.artist_name,''), u.full_name_en) name FROM payouts p LEFT JOIN users u ON u.id = p.artist_id ORDER BY p.id DESC LIMIT 25") : [];
        $b = erHasTable('partner_payouts') ? erQAll("SELECT payee_kind who, amount, status, reference, created_at, CONCAT(payee_kind, ' #', payee_id) name FROM partner_payouts ORDER BY id DESC LIMIT 25") : [];
        $rows = array_merge($a, $b); usort($rows, fn($x, $y) => strcmp((string) $y['created_at'], (string) $x['created_at']));
        $tbl([['Date', 'التاريخ'], ['To', 'إلى'], ['Who', 'المستفيد'], ['Amount', 'المبلغ'], ['Status', 'الحالة'], ['Transfer reference', 'مرجع التحويل']], $rows,
            fn($r) => [erODate($r['created_at']), e((string) $r['who']), e((string) $r['name']), erMoney($r['amount']), $stw((string) $r['status']), e((string) ($r['reference'] ?: '—'))]);
    }
    ?></section>

<?php
/* =============================== PEOPLE (CRM) =============================== */
elseif ($page === 'crm'):
    $uid = (int) ($_GET['u'] ?? 0);
    if ($uid > 0 && ($P = erCrmPerson($uid))):
        $tw = ER_CRM_TYPES[$P['role']]; $msgs = erHasTable('sent_messages') ? erQAll('SELECT subject, kind, status, created_at, sent_at FROM sent_messages WHERE user_id = :u ORDER BY id DESC LIMIT 30', [':u' => $uid]) : []; ?>
      <p><a class="o-more" href="owner.php?p=crm&t=<?= e($P['role']) ?>">‹ <?= erBi('Back to ' . strtolower($tw[0]), 'العودة إلى ' . $tw[1]) ?></a></p>
      <div class="o-two">
        <section class="o-t">
          <div class="o-th"><h2><?= erBdi(erPersonName($P)) ?></h2><span class="o-pill"><?= erBi($tw[2], $tw[3]) ?></span></div>
          <dl class="o-kvl">
            <dt><?= erBi('Email', 'البريد') ?></dt><dd><a href="mailto:<?= e((string) $P['email']) ?>"><?= e((string) $P['email']) ?></a><?= (int) ($P['is_verified'] ?? 0) ? '' : ' · ' . erBi('not confirmed', 'غير مؤكد') ?></dd>
            <dt><?= erBi('Phone', 'الجوال') ?></dt><dd dir="ltr"><?= e((string) ($P['phone'] ?: '—')) ?></dd>
            <dt><?= erBi('City', 'المدينة') ?></dt><dd><?= e(trim((string) $P['city'] . ' ' . (string) ($P['country'] ?? '')) ?: '—') ?></dd>
            <dt><?= erBi('Joined', 'انضم') ?></dt><dd><?= erODate($P['created_at']) ?></dd>
            <dt><?= erBi('Last sign-in', 'آخر دخول') ?></dt><dd><?= erODate($P['last_login_at'], true) ?></dd>
            <dt><?= erBi('Status', 'الحالة') ?></dt><dd><?= (int) $P['is_banned'] ? erBi('Suspended', 'موقوف') : ($P['role'] === 'artist' && !(int) $P['is_approved'] ? erBi('Waiting for approval', 'بانتظار الموافقة') : erBi('Active', 'نشط')) ?></dd>
            <dt><?= erBi('ERTSSAM news', 'أخبار ارتسام') ?></dt><dd><?= (int) $P['notify_news'] ? erBi('Yes, wants news', 'نعم، يريد الأخبار') : erBi('No news', 'لا يريد الأخبار') ?></dd>
          </dl>
          <?php if ($isOwner): ?><a class="o-more" href="admin.php?person=<?= (int) $P['id'] ?>"><?= erBi('Full account page', 'صفحة الحساب الكاملة') ?></a><?php endif; ?>
        </section>
        <section class="o-t">
          <div class="o-th"><h2><?= erBi('Follow-up', 'المتابعة') ?></h2></div>
          <?php if (!erHasTable('crm_people')): ?><?= $empty('The follow-up notes start once the new database part is added', 'تبدأ ملاحظات المتابعة بعد إضافة جزء قاعدة البيانات الجديد') ?><?php else: ?>
          <form method="post" class="o-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="crm_save"><input type="hidden" name="uid" value="<?= (int) $P['id'] ?>">
            <label class="o-lbl" for="c-st"><?= erBi('Stage', 'المرحلة') ?></label>
            <select class="o-in" id="c-st" name="stage"><?php foreach (ER_CRM_STAGES as $k => $w): ?><option value="<?= $k ?>"<?= $P['stage'] === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select>
            <label class="o-lbl" for="c-fu"><?= erBi('Follow-up date', 'تاريخ المتابعة') ?></label>
            <input class="o-in" id="c-fu" type="date" name="follow_up" value="<?= e((string) ($P['follow_up'] ?? '')) ?>">
            <label class="o-lbl" for="c-nt"><?= erBi('Note (only the team sees it)', 'ملاحظة (يراها الفريق فقط)') ?></label>
            <textarea class="o-in" id="c-nt" name="note" rows="5" maxlength="4000"><?= e((string) ($P['note'] ?? '')) ?></textarea>
            <button class="btn btn-primary" type="submit"><?= erBi('Save', 'حفظ') ?></button>
          </form>
          <?php endif; ?>
        </section>
      </div>
      <section class="o-t">
        <div class="o-th"><h2><?= erBi('Message history', 'سجل الرسائل') ?></h2>
          <?php if (erOwnerCan($V, 'messages')): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="crm_pick"><input type="hidden" name="ids[]" value="<?= (int) $P['id'] ?>"><button class="btn btn-secondary btn-sm" type="submit"><?= erBi('Send a message', 'إرسال رسالة') ?></button></form><?php endif; ?></div>
        <?php if (!$msgs): ?><?= $empty('No group messages sent to this person yet', 'لم تُرسل رسائل جماعية لهذا الشخص بعد') ?><?php else: ?>
          <ul class="o-act"><?php foreach ($msgs as $m): ?><li><span class="o-pill s-<?= e($m['status']) ?>"><?= e($m['status']) ?></span><span class="o-aw"><?= e((string) $m['subject']) ?> · <?= $m['kind'] === 'news' ? erBi('News', 'أخبار') : erBi('Service', 'خدمة') ?></span><time class="o-at"><?= erODate($m['sent_at'] ?: $m['created_at'], true) ?></time></li><?php endforeach; ?></ul>
        <?php endif; ?>
      </section>
    <?php else:
      $f = ['t' => (string) ($_GET['t'] ?? 'artist'), 's' => (string) ($_GET['s'] ?? ''), 'f' => (string) ($_GET['f'] ?? ''), 'st' => (string) ($_GET['st'] ?? ''), 'q' => (string) ($_GET['q'] ?? '')];
      if (!isset(ER_CRM_TYPES[$f['t']]) && $f['t'] !== 'all') $f['t'] = 'artist';
      $pg = max(1, (int) ($_GET['pg'] ?? 1)); $L = erCrmList($f, 50, ($pg - 1) * 50); ?>
      <form class="o-t o-filters" method="get" action="owner.php" role="search">
        <input type="hidden" name="p" value="crm">
        <label class="o-fi"><span><?= erBi('Who', 'مَن') ?></span><select class="o-in" name="t"><?php foreach (array_merge(['all' => ['Everyone', 'الجميع']], ER_CRM_TYPES) as $k => $w): ?><option value="<?= $k ?>"<?= $f['t'] === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></label>
        <label class="o-fi grow"><span><?= erBi('Search', 'بحث') ?></span><input class="o-in" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= erIsAr() ? 'الاسم أو البريد أو الجوال أو المدينة' : 'Name, email, phone or city' ?>"></label>
        <label class="o-fi"><span><?= erBi('Stage', 'المرحلة') ?></span><select class="o-in" name="s"><option value=""><?= erIsAr() ? 'كل المراحل' : 'All stages' ?></option><?php foreach (ER_CRM_STAGES as $k => $w): ?><option value="<?= $k ?>"<?= $f['s'] === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></label>
        <label class="o-fi"><span><?= erBi('Follow-up', 'المتابعة') ?></span><select class="o-in" name="f"><?php foreach (['' => ['Any', 'الكل'], 'due' => ['Due today or late', 'اليوم أو متأخرة'], 'soon' => ['Coming', 'قادمة']] as $k => $w): ?><option value="<?= $k ?>"<?= $f['f'] === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></label>
        <label class="o-fi"><span><?= erBi('Status', 'الحالة') ?></span><select class="o-in" name="st"><?php foreach (['' => ['Any', 'الكل'], 'active' => ['Active', 'نشط'], 'pending' => ['Waiting for approval', 'بانتظار الموافقة'], 'suspended' => ['Suspended', 'موقوف']] as $k => $w): ?><option value="<?= $k ?>"<?= $f['st'] === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-primary" type="submit"><?= erBi('Show', 'عرض') ?></button>
      </form>
      <form method="post" class="o-t" id="crm-list">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="crm_pick">
        <div class="o-th"><h2><?= erBi(erNum($L['total']) . ' people', erNum($L['total']) . ' شخصا') ?></h2>
          <?php if (erOwnerCan($V, 'messages') && $L['rows']): ?><button class="btn btn-secondary btn-sm" type="submit"><?= erBi('Message the ticked people', 'مراسلة المحددين') ?></button><?php endif; ?></div>
        <?php if (!$L['rows']): ?><?= $empty('Nobody matches these choices', 'لا أحد يطابق هذه الاختيارات') ?><?php else: ?>
        <div class="o-tablewrap"><table class="o-table o-crm">
          <thead><tr><?php if (erOwnerCan($V, 'messages')): ?><th><span class="sr-only"><?= erBi('Tick', 'تحديد') ?></span></th><?php endif; ?><th><?= erBi('Name', 'الاسم') ?></th><th><?= erBi('Type', 'النوع') ?></th><th><?= erBi('City', 'المدينة') ?></th><th><?= erBi('Joined', 'انضم') ?></th><th><?= erBi('Stage', 'المرحلة') ?></th><th><?= erBi('Follow-up', 'المتابعة') ?></th></tr></thead>
          <tbody><?php foreach ($L['rows'] as $r): $late = $r['follow_up'] && $r['follow_up'] <= date('Y-m-d'); ?>
            <tr><?php if (erOwnerCan($V, 'messages')): ?><td><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" aria-label="<?= e(erPersonName($r)) ?>"></td><?php endif; ?>
              <td><a href="owner.php?p=crm&u=<?= (int) $r['id'] ?>"><b><?= erBdi(erPersonName($r)) ?></b></a><span class="o-sm"><?= e((string) $r['email']) ?></span></td>
              <td><?= erBi(ER_CRM_TYPES[$r['role']][2], ER_CRM_TYPES[$r['role']][3]) ?><?= (int) $r['is_banned'] ? ' · ' . erBi('Suspended', 'موقوف') : ($r['role'] === 'artist' && !(int) $r['is_approved'] ? ' · ' . erBi('Waiting', 'بانتظار') : '') ?></td>
              <td><?= e((string) ($r['city'] ?: '—')) ?></td><td><?= erODate($r['created_at']) ?></td>
              <td><span class="o-pill st-<?= e($r['stage']) ?>"><?= erBi(ER_CRM_STAGES[$r['stage']][0] ?? $r['stage'], ER_CRM_STAGES[$r['stage']][1] ?? $r['stage']) ?></span></td>
              <td class="<?= $late ? 'o-late' : '' ?>"><?= $r['follow_up'] ? erODate($r['follow_up']) : '—' ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php if ($L['total'] > 50): ?><div class="o-pager"><?php if ($pg > 1): ?><a class="btn btn-secondary btn-sm" href="<?= e($qs(['pg' => $pg - 1])) ?>"><?= erBi('Previous', 'السابق') ?></a><?php endif; ?><span><?= erNum($pg) ?> / <?= erNum((int) ceil($L['total'] / 50)) ?></span><?php if ($pg * 50 < $L['total']): ?><a class="btn btn-secondary btn-sm" href="<?= e($qs(['pg' => $pg + 1])) ?>"><?= erBi('Next', 'التالي') ?></a><?php endif; ?></div><?php endif; ?>
        <?php endif; ?>
      </form>
    <?php endif; ?>

<?php
/* =============================== CONTENT STATISTICS =============================== */
elseif ($page === 'content'):
    $d = (int) ($_GET['d'] ?? 7); if (!in_array($d, [7, 30], true)) $d = 7; $R = erRange($d);
    $lg = in_array($_GET['l'] ?? '', ['en', 'ar'], true) ? $_GET['l'] : ''; $dv = isset($devName[$_GET['dv'] ?? '']) ? $_GET['dv'] : '';
    $pages = erStatSum('page', $R['from'], $R['to'], $lg, $dv, 'item', 10);
    $arts = erStatSum('artwork', $R['from'], $R['to'], $lg, $dv, 'item', 10);
    $artists = erStatSum('artist', $R['from'], $R['to'], $lg, $dv, 'item', 10);
    $styles = erStatSum('style', $R['from'], $R['to'], $lg, $dv, 'item', 10);
    $places = erStatSum('place', $R['from'], $R['to'], $lg, $dv, 'item', 10);
    $langs = erStatSum('visit', $R['from'], $R['to'], '', $dv, 'lang'); $devs = erStatSum('visit', $R['from'], $R['to'], $lg, '', 'device');
    $PN = ['index' => ['Home', 'الرئيسية'], 'marketplace' => ['Gallery', 'المعرض'], 'explore' => ['Art Styles', 'الأساليب الفنية'], 'articles_list' => ['Art Events and Art Education lists', 'قوائم الملتقيات والتثقيف'],
           'article' => ['Articles', 'المقالات'], 'art_map' => ['Art Map', 'وجهات'], 'art_place' => ['Art Map place and region pages', 'صفحات الأماكن والمناطق في وجهات'], 'institutes' => ['Art Institutes', 'المعاهد الفنية'],
           'course' => ['Course pages', 'صفحات الدورات'], 'support' => ['Help and Support', 'المساعدة والدعم'], 'about' => ['About', 'من نحن'], 'terms' => ['Terms', 'الشروط'], 'privacy' => ['Privacy', 'الخصوصية'],
           'artwork' => ['Artwork pages', 'صفحات الأعمال'], 'artist_dashboard' => ['Artist profiles', 'ملفات الفنانين'], 'register' => ['Join', 'انضم'], 'register_artist' => ['Join as an artist', 'انضم كفنان'],
           'register_collector' => ['Join as a collector', 'انضم كمقتن'], 'register_institute' => ['Join as an institute', 'انضم كمعهد'], 'login' => ['Sign in', 'تسجيل الدخول'], 'cert_verify' => ['Verify a certificate', 'التحقق من شهادة'],
           'auctions' => ['Auctions', 'المزاد'], 'gifts' => ['Gifts', 'الهدايا'], 'commission' => ['Private commissions', 'الأعمال الخاصة'], 'community' => ['Community', 'المجتمع'], '404' => ['Page not found', 'صفحة غير موجودة']];
    $artN = []; if ($arts) foreach (erQAll('SELECT a.id, a.title_en, a.title_ar, ' . erArtistNameSql('u') . ' FROM artworks a LEFT JOIN users u ON u.id = a.artist_id WHERE a.id IN (' . implode(',', array_map('intval', array_keys($arts))) . ')') as $r) $artN[(int) $r['id']] = $r;
    $peopleN = []; if ($artists) foreach (erQAll('SELECT id, artist_name, full_name_en, full_name_ar FROM users WHERE id IN (' . implode(',', array_map('intval', array_keys($artists))) . ')') as $r) $peopleN[(int) $r['id']] = $r;
    $TYPES = $styles ? (require __DIR__ . '/art_types.php') : [];
    $placeN = []; if ($places) { try { require_once __DIR__ . '/artmap_lib.php'; foreach (erMapDirectory() as $p) $placeN[$p['region'] . '/' . $p['slug']] = $p; } catch (Throwable $e) {} }
    $list = function (string $en, string $ar, array $data, callable $name, string $cls = '') use ($empty) {
        $max = max(1, max($data ?: [0]));
        echo '<section class="o-t ' . $cls . '"><div class="o-th"><h2>' . erBi($en, $ar) . '</h2></div>';
        if (!$data) { echo $empty('Nothing counted yet in this period', 'لا شيء محسوب بعد في هذه الفترة'); echo '</section>'; return; }
        echo '<ol class="o-rank bars">';
        foreach ($data as $k => $n) echo '<li><span class="o-rn">' . $name((string) $k) . '</span><span class="o-bb"><span style="width:' . (int) round($n / $max * 100) . '%"></span></span><b>' . erNum($n) . '</b></li>';
        echo '</ol></section>';
    }; ?>
    <form class="o-t o-filters" method="get" action="owner.php">
      <input type="hidden" name="p" value="content">
      <label class="o-fi"><span><?= erBi('Period', 'الفترة') ?></span><select class="o-in" name="d"><option value="7"<?= $d === 7 ? ' selected' : '' ?>><?= erIsAr() ? '7 أيام' : '7 days' ?></option><option value="30"<?= $d === 30 ? ' selected' : '' ?>><?= erIsAr() ? '30 يوما' : '30 days' ?></option></select></label>
      <label class="o-fi"><span><?= erBi('Language', 'اللغة') ?></span><select class="o-in" name="l"><option value=""><?= erIsAr() ? 'العربية والإنجليزية' : 'Arabic and English' ?></option><option value="ar"<?= $lg === 'ar' ? ' selected' : '' ?>><?= erIsAr() ? 'العربية' : 'Arabic' ?></option><option value="en"<?= $lg === 'en' ? ' selected' : '' ?>><?= erIsAr() ? 'الإنجليزية' : 'English' ?></option></select></label>
      <label class="o-fi"><span><?= erBi('Device', 'الجهاز') ?></span><select class="o-in" name="dv"><option value=""><?= erIsAr() ? 'كل الأجهزة' : 'All devices' ?></option><?php foreach ($devName as $k => $w): ?><option value="<?= $k ?>"<?= $dv === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn-primary" type="submit"><?= erBi('Show', 'عرض') ?></button>
    </form>
    <p class="o-note"><?= erBi('Each page or item counts once per browser a day. No names, no addresses, no outside tools. Counting started on 24 Nov 2026', 'تُحسب كل صفحة أو عنصر مرة واحدة لكل متصفح في اليوم. بلا أسماء ولا عناوين ولا أدوات خارجية. بدأ العد في 24 نوفمبر 2026') ?></p>
    <div class="o-grid2">
      <?php
      $list('Pages', 'الصفحات', $pages, fn($k) => isset($PN[$k]) ? erBi($PN[$k][0], $PN[$k][1]) : e($k));
      $list('Artworks', 'الأعمال الفنية', $arts, function ($k) use ($artN) { $r = $artN[(int) $k] ?? null; return $r ? '<a href="artwork.php?id=' . (int) $k . '">' . erBi((string) ($r['title_en'] ?: $r['title_ar']), (string) ($r['title_ar'] ?: $r['title_en'])) . '</a><span class="o-sm">' . erBiName((string) $r['artist_en'], (string) $r['artist_ar']) . '</span>' : '#' . (int) $k; });
      $list('Artists', 'الفنانون', $artists, function ($k) use ($peopleN) { $r = $peopleN[(int) $k] ?? null; return '<a href="artist_dashboard.php?id=' . (int) $k . '">' . erBdi($r ? erPersonName($r + ['id' => $k]) : '#' . $k) . '</a>'; });
      $list('Art Styles', 'الأساليب الفنية', $styles, function ($k) use ($TYPES) { $t = $TYPES[$k] ?? null; $en = (string) ($t['en'] ?? $t['label_en'] ?? $k); $ar = (string) ($t['ar'] ?? $t['label_ar'] ?? $en); return '<a href="explore.php#' . e($k) . '">' . erBi($en, $ar) . '</a>'; });
      $list('Art Map places', 'أماكن وجهات', $places, function ($k) use ($placeN) { $p = $placeN[$k] ?? null; return $p ? '<a href="' . e($p['url']) . '">' . erBi((string) $p['name_en'], (string) $p['name_ar']) . '</a><span class="o-sm">' . erBi((string) $p['city_en'], (string) $p['city_ar']) . '</span>' : e($k); });
      ?>
      <section class="o-t">
        <div class="o-th"><h2><?= erBi('Visits by language and device', 'الزيارات حسب اللغة والجهاز') ?></h2></div>
        <?php $lt = array_sum($langs); $dt = array_sum($devs); if (!$lt && !$dt): ?><?= $empty('Nothing counted yet in this period', 'لا شيء محسوب بعد في هذه الفترة') ?><?php else: ?>
        <ul class="o-bars">
          <?php foreach (['ar' => ['Arabic', 'العربية'], 'en' => ['English', 'الإنجليزية']] as $k => $w): $pc = $lt ? (int) round(($langs[$k] ?? 0) / $lt * 100) : 0; ?>
            <li><span class="o-bl"><?= erBi($w[0], $w[1]) ?></span><span class="o-bb"><span style="width:<?= $pc ?>%"></span></span><span class="o-bn"><?= erNum($pc) ?>%</span></li><?php endforeach; ?>
          <?php foreach ($devName as $k => $w): $pc = $dt ? (int) round(($devs[$k] ?? 0) / $dt * 100) : 0; ?>
            <li><span class="o-bl"><?= $devIcon($k) ?><?= erBi($w[0], $w[1]) ?></span><span class="o-bb"><span style="width:<?= $pc ?>%"></span></span><span class="o-bn"><?= erNum($pc) ?>%</span></li><?php endforeach; ?>
        </ul><?php endif; ?>
      </section>
    </div>

<?php
/* =============================== GROUP MESSAGES =============================== */
elseif ($page === 'messages'):
    $m = (array) ($_SESSION['owner_msg'] ?? []); $step = (string) ($_GET['step'] ?? '');
    $picked = (array) ($_SESSION['owner_picked'] ?? []);
    $who = (string) ($_GET['who'] ?? ($m['who'] ?? 'artist'));
    if ($step === '' && !isset($_GET['who'])) { $m = []; unset($_SESSION['owner_msg']); }
    $B = erMsgBatches(); $queued = array_sum(array_column($B, 'queued'));
    $WHO = ['artist' => ['All artists', 'كل الفنانين'], 'collector' => ['All collectors', 'كل المقتنين'], 'institute' => ['All institutes', 'كل المعاهد'], 'all' => ['Everyone', 'الجميع']];
    if ($picked) $WHO['picked'] = ['The people I ticked (' . count($picked) . ')', 'الأشخاص الذين حددتهم (' . count($picked) . ')']; ?>
    <div class="o-two">
      <section class="o-t">
        <div class="o-th"><h2><?= $step === 'check' ? erBi('Check before sending', 'راجع قبل الإرسال') : erBi('New message', 'رسالة جديدة') ?></h2></div>
        <?php if (!erHasTable('sent_messages')): ?><?= $empty('Group messages start once the new database part is added', 'تبدأ الرسائل الجماعية بعد إضافة جزء قاعدة البيانات الجديد') ?><?php elseif ($step === 'check' && $m): $n = (int) ($_SESSION['owner_msg_n'] ?? 0); ?>
          <p class="o-big"><?= erBi('It goes to ' . erNum($n) . ' people', 'تذهب إلى ' . erNum($n) . ' شخصا') ?></p>
          <p class="o-note"><?= $m['kind'] === 'news' ? erBi('News: only people who ticked "email me ERTSSAM news". Each email says how to stop', 'أخبار: فقط من اختار «راسلني بأخبار ارتسام». وكل رسالة تشرح كيف يوقفها') : erBi('Service message: everyone in this choice', 'رسالة خدمة: كل من في هذا الاختيار') ?> · <?= erBi('Only confirmed email addresses, never suspended accounts', 'فقط البريد المؤكد، ولا ترسل أبدا للحسابات الموقوفة') ?></p>
          <div class="o-preview"><p><b><?= e($m['subj_en'] . ' · ' . $m['subj_ar']) ?></b></p><p class="pre" dir="ltr"><?= nl2br(e($m['body_en'])) ?></p><hr><p class="pre" dir="rtl"><?= nl2br(e($m['body_ar'])) ?></p></div>
          <form method="post" class="o-row-btns">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <?php foreach (['who', 'kind', 'stage', 'subj_en', 'subj_ar', 'body_en', 'body_ar'] as $k): ?><input type="hidden" name="<?= $k ?>" value="<?= e((string) ($m[$k] ?? '')) ?>"><?php endforeach; ?>
            <a class="btn btn-secondary" href="owner.php?p=messages&step=edit"><?= erBi('Change it', 'تعديل') ?></a>
            <?php if ($n > 0): ?><button class="btn btn-primary" name="act" value="msg_send" type="submit"><?= erBi('Send to ' . erNum($n) . ' people', 'أرسل إلى ' . erNum($n) . ' شخصا') ?></button><?php endif; ?>
          </form>
        <?php else: ?>
          <form method="post" class="o-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="msg_preview">
            <div class="o-g2">
              <label><span class="o-lbl"><?= erBi('To', 'إلى') ?></span><select class="o-in" name="who"><?php foreach ($WHO as $k => $w): ?><option value="<?= $k ?>"<?= $who === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></label>
              <label><span class="o-lbl"><?= erBi('Only this stage', 'هذه المرحلة فقط') ?></span><select class="o-in" name="stage"><option value=""><?= erIsAr() ? 'كل المراحل' : 'All stages' ?></option><?php foreach (ER_CRM_STAGES as $k => $w): ?><option value="<?= $k ?>"<?= ($m['stage'] ?? '') === $k ? ' selected' : '' ?>><?= e(erIsAr() ? $w[1] : $w[0]) ?></option><?php endforeach; ?></select></label>
            </div>
            <fieldset class="o-radio"><legend class="o-lbl"><?= erBi('Kind of message', 'نوع الرسالة') ?></legend>
              <label><input type="radio" name="kind" value="service"<?= ($m['kind'] ?? 'service') === 'service' ? ' checked' : '' ?>> <?= erBi('Service (about their account, artworks, bookings): everyone', 'خدمة (عن حساباتهم وأعمالهم وحجوزاتهم): الجميع') ?></label>
              <label><input type="radio" name="kind" value="news"<?= ($m['kind'] ?? '') === 'news' ? ' checked' : '' ?>> <?= erBi('News: only people who ticked "email me ERTSSAM news"', 'أخبار: فقط من اختار «راسلني بأخبار ارتسام»') ?></label>
            </fieldset>
            <div class="o-g2">
              <label><span class="o-lbl"><?= erBi('Subject in English', 'الموضوع بالإنجليزية') ?></span><input class="o-in" name="subj_en" dir="ltr" maxlength="90" value="<?= e((string) ($m['subj_en'] ?? '')) ?>" required></label>
              <label><span class="o-lbl"><?= erBi('Subject in Arabic', 'الموضوع بالعربية') ?></span><input class="o-in" name="subj_ar" dir="rtl" maxlength="90" value="<?= e((string) ($m['subj_ar'] ?? '')) ?>" required></label>
              <label><span class="o-lbl"><?= erBi('Message in English', 'الرسالة بالإنجليزية') ?></span><textarea class="o-in" name="body_en" dir="ltr" rows="7" maxlength="5000" required><?= e((string) ($m['body_en'] ?? '')) ?></textarea></label>
              <label><span class="o-lbl"><?= erBi('Message in Arabic', 'الرسالة بالعربية') ?></span><textarea class="o-in" name="body_ar" dir="rtl" rows="7" maxlength="5000" required><?= e((string) ($m['body_ar'] ?? '')) ?></textarea></label>
            </div>
            <button class="btn btn-primary" type="submit"><?= erBi('See who gets it', 'مَن يستلمها؟') ?></button>
          </form>
        <?php endif; ?>
      </section>
      <section class="o-t"<?= $queued ? ' data-sending="1"' : '' ?> id="o-batches">
        <div class="o-th"><h2><?= erBi('Sent messages', 'الرسائل المرسلة') ?></h2></div>
        <p class="o-note"><?= erBi('Sent in small groups of ' . ER_MSG_BATCH . ', one group every 2 minutes, at most ' . ER_MSG_HOUR . ' an hour, so the email server never blocks ERTSSAM. Keep any owner page open while a message is going out', 'تُرسل على دفعات من ' . ER_MSG_BATCH . '، دفعة كل دقيقتين، وبحد أقصى ' . ER_MSG_HOUR . ' في الساعة، حتى لا يحظر خادم البريد ارتسام. أبقِ أي صفحة من لوحة المالك مفتوحة أثناء الإرسال') ?></p>
        <?php if (!$B): ?><?= $empty('No group messages yet', 'لا رسائل جماعية بعد') ?><?php else: ?>
          <ul class="o-batches"><?php foreach ($B as $b): $tot = max(1, (int) $b['total']); $done = (int) $b['sent'] + (int) $b['failed'] + (int) $b['skipped']; ?>
            <li><div class="o-bt"><b><?= e((string) $b['subject']) ?></b><span class="o-sm"><?= $b['kind'] === 'news' ? erBi('News', 'أخبار') : erBi('Service', 'خدمة') ?> · <?= erODate((string) $b['created_at'], true) ?></span></div>
              <span class="o-bb"><span style="width:<?= (int) round($done / $tot * 100) ?>%"></span></span>
              <span class="o-sm"><?= erBi(erNum($b['sent']) . ' sent · ' . erNum($b['queued']) . ' waiting' . ((int) $b['failed'] ? ' · ' . erNum($b['failed']) . ' failed' : '') . ((int) $b['skipped'] ? ' · ' . erNum($b['skipped']) . ' not sent' : ''),
                                       erNum($b['sent']) . ' أُرسلت · ' . erNum($b['queued']) . ' بالانتظار' . ((int) $b['failed'] ? ' · ' . erNum($b['failed']) . ' فشلت' : '') . ((int) $b['skipped'] ? ' · ' . erNum($b['skipped']) . ' لم تُرسل' : '')) ?></span>
              <?php if ((int) $b['queued']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="msg_stop"><input type="hidden" name="batch" value="<?= e((string) $b['batch']) ?>"><button class="btn btn-ghost btn-sm" type="submit"><?= erBi('Stop sending', 'إيقاف الإرسال') ?></button></form><?php endif; ?>
            </li><?php endforeach; ?></ul>
        <?php endif; ?>
      </section>
    </div>

<?php
/* =============================== OWNER SETTINGS AND TEAM =============================== */
elseif ($page === 'preview' && $isOwner): require_once __DIR__ . '/preview_lib.php';
    $pvDesc = ['collector' => ['Home, My collection, My invoices, bookings, favourites and the artists followed', 'الرئيسية ومجموعتي وفواتيري والحجوزات والمفضلة والفنانون المتابَعون'],
               'artist' => ['My Studio: home, artworks, sales and payouts, certificates and the rest of the menu', 'مرسمي: الرئيسية والأعمال والمبيعات والدفعات والشهادات وبقية القائمة'],
               'institute' => ['Courses, registrations, earnings and the profile of an approved institute', 'الدورات والتسجيلات والأرباح والملف الشخصي لمعهد معتمد']]; ?>
    <p class="o-note"><?= erBi('Each dashboard exactly as its users see it, filled with fictional people and artworks. Read only: nothing is saved, sent or counted, and no real person’s data is ever shown. Only you can open these pages', 'كل لوحة كما يراها مستخدموها تماما، بأشخاص وأعمال تجريبية. للعرض فقط: لا يُحفظ شيء ولا يُرسل شيء ولا يُحسب شيء، ولا تظهر بيانات أي شخص حقيقي أبدا. لا يفتح هذه الصفحات أحد غيرك') ?></p>
    <div class="o-grid3 o-pv">
      <?php foreach (ER_PREVIEW_ROLES as $k => $r): ?>
        <section class="o-t">
          <div class="o-th"><h2><?= erBi($r[0], $r[1]) ?></h2></div>
          <p class="o-note"><?= erBi($pvDesc[$k][0], $pvDesc[$k][1]) ?></p>
          <p><a class="btn btn-primary" href="preview.php?as=<?= $k ?>" target="_blank" rel="noopener" data-no-prefetch><?= erBi('Open the preview', 'افتح المعاينة') ?></a></p>
        </section>
      <?php endforeach; ?>
    </div>

<?php
elseif ($page === 'settings' && $isOwner):
    $vat = erVat(); $subs = erQAll("SELECT id, email, full_name_en, full_name_ar, artist_name FROM users WHERE role = 'sub_admin' ORDER BY id"); $SG = erSubadminGroupsAll(); ?>
    <div class="o-two">
      <section class="o-t">
        <div class="o-th"><h2><?= erBi('Your name', 'اسمك') ?></h2></div>
        <p class="o-note"><?= erBi('Used in the greeting on the dashboard. You sign in with the admin password, never with an account', 'يظهر في الترحيب في لوحة التحكم. تدخل بكلمة مرور الإدارة، وليس بحساب') ?></p>
        <form method="post" class="o-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="owner_name">
          <div class="o-g2"><label><span class="o-lbl"><?= erBi('Name in English', 'الاسم بالإنجليزية') ?></span><input class="o-in" id="on" name="owner_name" maxlength="60" dir="ltr" value="<?= e(erOwnerName()) ?>"></label>
            <label><span class="o-lbl"><?= erBi('Name in Arabic', 'الاسم بالعربية') ?></span><input class="o-in" id="on-ar" name="owner_name_ar" maxlength="60" dir="rtl" value="<?= e(trim((string) erSetting('owner_name_ar', ''))) ?>"></label></div>
          <button class="btn btn-primary" type="submit"><?= erBi('Save', 'حفظ') ?></button></form>
      </section>
      <section class="o-t" id="vat">
        <div class="o-th"><h2><?= erBi('VAT', 'ضريبة القيمة المضافة') ?></h2></div>
        <p class="o-note"><?= erBi('VAT is charged on the full price of every paid sale (artworks, courses, workshops, tickets) only when VAT is on, the VAT number is filled in AND the sale date is on or after the start date. Then every price visitors see already includes VAT ("VAT included") and the invoice is a tax invoice with its ZATCA QR code. Before that: prices without VAT and a purchase receipt. ERTSSAM’s commission is always worked out on the price before VAT. Full ZATCA e-invoicing (Fatoora phase 2) is not built yet', 'تُحتسب الضريبة على السعر الكامل لكل بيع مدفوع (الأعمال والدورات والورش والتذاكر) فقط عندما تكون الضريبة مفعلة والرقم الضريبي مكتوبا وتاريخ البيع في تاريخ البدء أو بعده. عندها تظهر كل الأسعار للزوار شاملة الضريبة («شامل الضريبة») وتكون الفاتورة فاتورة ضريبية برمز QR الخاص بهيئة الزكاة. وقبل ذلك: أسعار بلا ضريبة وإيصال شراء. وتُحسب عمولة ارتسام دائما على السعر قبل الضريبة. الفوترة الإلكترونية الكاملة (المرحلة الثانية من فاتورة) لم تُبنَ بعد') ?></p>
        <form method="post" class="o-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="vat">
          <label class="o-check"><input type="checkbox" name="on" value="1"<?= $vat['on'] ? ' checked' : '' ?>> <?= erBi('VAT on (Accounting and tax invoices)', 'تفعيل الضريبة (المحاسبة والفواتير الضريبية)') ?></label>
          <div class="o-g2"><label><span class="o-lbl"><?= erBi('Rate %', 'النسبة %') ?></span><input class="o-in" name="rate" inputmode="decimal" value="<?= e(erNum($vat['rate'], 1)) ?>" dir="ltr"></label>
            <label><span class="o-lbl"><?= erBi('VAT number (15 digits)', 'الرقم الضريبي (15 رقما)') ?></span><input class="o-in" name="number" inputmode="numeric" maxlength="15" value="<?= e($vat['number']) ?>" dir="ltr"></label>
            <label><span class="o-lbl"><?= erBi('VAT start date', 'تاريخ بدء الضريبة') ?></span><input class="o-in" name="start" type="date" data-native value="<?= e((string) ($vat['start'] ?? '')) ?>" dir="ltr"></label></div>
          <button class="btn btn-primary" type="submit"><?= erBi('Save', 'حفظ') ?></button></form>
      </section>
    </div>
    <section class="o-t" id="invaddr">
      <div class="o-th"><h2><?= erBi('Invoice address', 'عنوان الفاتورة') ?></h2></div>
      <p class="o-note"><?= erBi('Printed only inside invoice PDFs, under the seller’s name. Never shown anywhere else on the website, in the footer or in emails', 'يُطبع داخل ملفات الفواتير فقط، تحت اسم البائع. ولا يظهر في أي مكان آخر في الموقع أو التذييل أو الرسائل') ?></p>
      <form method="post" class="o-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="invoice_address">
        <label><span class="o-lbl"><?= erBi('Address (up to 4 lines)', 'العنوان (حتى 4 أسطر)') ?></span><textarea class="o-in" name="invoice_address" rows="4" maxlength="400" dir="auto" style="min-height:110px"><?= e(trim((string) erSetting('invoice_address', ''))) ?></textarea></label>
        <button class="btn btn-primary" type="submit"><?= erBi('Save', 'حفظ') ?></button></form>
    </section>
    <section class="o-t">
      <div class="o-th"><h2><?= erBi('Sub-admins: what each one can see', 'المشرفون: ما يراه كل واحد') ?></h2></div>
      <p class="o-note"><?= erBi('Tick the menu groups for each sub-admin. Money, messages and people stay hidden unless you tick them. Settings and the classic admin pages are always yours only', 'حدّد مجموعات القائمة لكل مشرف. يبقى المال والرسائل والأشخاص مخفيا ما لم تحدده. الإعدادات وصفحات الإدارة السابقة لك وحدك دائما') ?>
        · <?= erBi('"Institute documents" lets that sub-admin open the institutes’ private registration and licence documents', '«مستندات المعاهد» يسمح لهذا المشرف بفتح مستندات التسجيل والترخيص الخاصة بالمعاهد') ?>
        · <?= erBi('"Identity documents" lets that sub-admin open artists’ identity documents and institutes’ National Address certificates and photos (every opening is recorded)', '«وثائق الهوية» يسمح لهذا المشرف بفتح وثائق هوية الفنانين وشهادات العنوان الوطني وصور المعاهد (ويُسجَّل كل اطلاع)') ?>
        · <?= erBi('"Museum documents" lets that sub-admin open the museums’ private registration documents (every opening is recorded)', '«مستندات المتاحف» يسمح لهذا المشرف بفتح مستندات تسجيل المتاحف الخاصة (ويُسجَّل كل اطلاع)') ?>
        · <?= erBi('"Delivery addresses" lets that sub-admin open collectors’ delivery addresses (every opening is recorded). Artists never see them', '«عناوين التوصيل» يسمح لهذا المشرف بفتح عناوين توصيل المقتنين (ويُسجَّل كل اطلاع). ولا يراها الفنانون أبدا') ?>
        · <?= erBi('To make someone a sub-admin: Artists or Collectors list in the classic admin page → role "Sub admin"', 'لجعل شخص مشرفا: قائمة الفنانين أو المقتنين في صفحة الإدارة السابقة ← الدور «Sub admin»') ?></p>
      <?php if (!$subs): ?><?= $empty('No sub-admins yet', 'لا يوجد مشرفون بعد') ?><?php else: ?>
      <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="subadmins">
        <div class="o-tablewrap"><table class="o-table"><thead><tr><th><?= erBi('Sub-admin', 'المشرف') ?></th><?php foreach (ER_OWNER_GROUPS as $g => $w): ?><th><?= erBi($w[0], $w[1]) ?></th><?php endforeach; ?><th><?= erBi('Institute documents', 'مستندات المعاهد') ?></th><th><?= erBi('Identity documents', 'وثائق الهوية') ?></th><th><?= erBi('Delivery addresses', 'عناوين التوصيل') ?></th><th><?= erBi('Museum documents', 'مستندات المتاحف') ?></th></tr></thead>
          <tbody><?php foreach ($subs as $s): $have = (array) ($SG[(string) $s['id']] ?? []); ?>
            <tr><th scope="row"><?= erBdi(erPersonName($s)) ?><span class="o-sm"><?= e((string) $s['email']) ?></span></th>
              <?php foreach (ER_OWNER_GROUPS as $g => $w): ?><td><input type="checkbox" name="g[<?= (int) $s['id'] ?>][]" value="<?= $g ?>"<?= in_array($g, $have, true) ? ' checked' : '' ?> aria-label="<?= e(erPersonName($s) . ' · ' . (erIsAr() ? $w[1] : $w[0])) ?>"></td><?php endforeach; ?>
              <td><?php require_once __DIR__ . '/inst_lib.php'; ?><input type="checkbox" name="instdocs[<?= (int) $s['id'] ?>]" value="1"<?= in_array((int) $s['id'], erInstDocsSubadmins(), true) ? ' checked' : '' ?> aria-label="<?= e(erPersonName($s) . ' · ' . (erIsAr() ? 'مستندات المعاهد' : 'Institute documents')) ?>"></td>
              <td><?php require_once __DIR__ . '/identity_lib.php'; ?><input type="checkbox" name="iddocs[<?= (int) $s['id'] ?>]" value="1"<?= in_array((int) $s['id'], erIdSubadmins(), true) ? ' checked' : '' ?> aria-label="<?= e(erPersonName($s) . ' · ' . (erIsAr() ? 'وثائق الهوية' : 'Identity documents')) ?>"></td>
              <td><?php require_once __DIR__ . '/address_lib.php'; ?><input type="checkbox" name="addrs[<?= (int) $s['id'] ?>]" value="1"<?= in_array((int) $s['id'], erAddrSubadmins(), true) ? ' checked' : '' ?> aria-label="<?= e(erPersonName($s) . ' · ' . (erIsAr() ? 'عناوين التوصيل' : 'Delivery addresses')) ?>"></td>
              <td><?php require_once __DIR__ . '/museum_lib.php'; ?><input type="checkbox" name="musdocs[<?= (int) $s['id'] ?>]" value="1"<?= in_array((int) $s['id'], erMuseumDocsSubadmins(), true) ? ' checked' : '' ?> aria-label="<?= e(erPersonName($s) . ' · ' . (erIsAr() ? 'مستندات المتاحف' : 'Museum documents')) ?>"></td></tr>
          <?php endforeach; ?></tbody></table></div>
        <button class="btn btn-primary" type="submit"><?= erBi('Save', 'حفظ') ?></button>
      </form><?php endif; ?>
    </section>
    <?php require_once __DIR__ . '/identity_lib.php'; ?>
    <section class="o-t" id="idkeep">
      <div class="o-th"><h2><?= erBi('Identity documents: how long they are kept', 'وثائق الهوية: مدة الاحتفاظ') ?></h2></div>
      <p class="o-note"><?= erBi('Identity documents are kept after approval, and after the account closes (deleted, or the sign-up refused) for this many years. Then the files and the number are deleted automatically. The sign-up tick and the Privacy Policy say the same number', 'تُحفظ وثائق الهوية بعد الموافقة، وبعد إغلاق الحساب (حذفه أو رفض التسجيل) لهذا العدد من السنوات، ثم تُحذف الملفات والرقم تلقائيا. ويذكر خيار الموافقة عند التسجيل وسياسة الخصوصية الرقم نفسه') ?></p>
      <form method="post" class="o-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="id_keep">
        <label><span class="o-lbl"><?= erBi('Years after the account closes (1 to 20)', 'سنوات بعد إغلاق الحساب (1 إلى 20)') ?></span><input class="o-in" name="years" type="number" min="1" max="20" step="1" inputmode="numeric" dir="ltr" value="<?= erIdKeepYears() ?>" style="max-width:140px"></label>
        <button class="btn btn-primary" type="submit"><?= erBi('Save', 'حفظ') ?></button></form>
    </section>
    <?php require_once __DIR__ . '/address_lib.php'; ?>
    <section class="o-t" id="addrkeep">
      <div class="o-th"><h2><?= erBi('Delivery addresses: how long they are kept', 'عناوين التوصيل: مدة الاحتفاظ') ?></h2></div>
      <p class="o-note"><?= erBi('A collector’s delivery address is kept while they have an open order. Then it is deleted automatically this many years after their last delivery (an address never used for a delivery: this many years after it was last changed). The Privacy Policy and the address form say the same number', 'يُحفظ عنوان توصيل المقتني ما دام لديه طلب مفتوح، ثم يُحذف تلقائيا بعد هذا العدد من السنوات من آخر توصيل (والعنوان الذي لم يُستخدم في أي توصيل: بعد هذا العدد من السنوات من آخر تعديل). وتذكر سياسة الخصوصية ونموذج العنوان الرقم نفسه') ?></p>
      <form method="post" class="o-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="addr_keep">
        <label><span class="o-lbl"><?= erBi('Years after the last delivery (1 to 10)', 'سنوات بعد آخر توصيل (1 إلى 10)') ?></span><input class="o-in" name="years" type="number" min="1" max="10" step="1" inputmode="numeric" dir="ltr" value="<?= erAddrKeepYears() ?>" style="max-width:140px"></label>
        <button class="btn btn-primary" type="submit"><?= erBi('Save', 'حفظ') ?></button></form>
    </section>
    <section class="o-t" id="testacc">
      <div class="o-th"><h2><?= erBi('Test accounts', 'الحسابات التجريبية') ?></h2></div>
      <?php $TA = erTestAccounts(true); $taRows = $TA['users'] ? erQAll('SELECT id, email, role FROM users WHERE id IN (' . implode(',', $TA['users']) . ') ORDER BY id') : []; ?>
      <?php if (!$taRows): ?>
      <p class="o-note"><?= erBi('There are no test accounts', 'لا توجد حسابات تجريبية') ?></p>
      <?php else: ?>
      <p class="o-note"><?= erBi('These accounts are only for you to see each dashboard. Visitors never see them or anything they make, they are left out of every count and statistic, and no email or Bashro message is ever sent to or about them. On launch day, delete them all with one click', 'هذه الحسابات لك فقط لترى كل لوحة. لا يراها الزوار ولا أي شيء تضيفه، ولا تدخل في أي عدد أو إحصائية، ولا تُرسل إليها أو عنها أي رسالة بريد أو رسالة إلى بشرو. يوم الإطلاق احذفها كلها بنقرة واحدة') ?></p>
      <ul class="o-note"><?php foreach ($taRows as $r): ?><li dir="ltr"><?= e((string) $r['email']) ?> · <?= e((string) $r['role']) ?></li><?php endforeach; ?></ul>
      <form method="post" class="o-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="act" value="test_delete">
        <label class="o-check"><input type="checkbox" name="sure" value="1" required> <?= erBi('Yes, delete all test accounts and everything they made', 'نعم، احذف كل الحسابات التجريبية وكل ما أضافته') ?></label>
        <button class="btn btn-danger" type="submit"><?= erBi('Delete all test accounts', 'حذف كل الحسابات التجريبية') ?></button></form>
      <?php endif; ?>
    </section>
    <section class="o-t">
      <div class="o-th"><h2><?= erBi('More settings', 'إعدادات أخرى') ?></h2></div>
      <div class="o-quick">
        <a class="o-qa" href="admin.php?settings=1"><?= $icon('gear') ?><?= erBi('Site settings and switches', 'إعدادات الموقع والمفاتيح') ?></a>
        <a class="o-qa" href="admin.php?error_log=1"><?= $icon('old') ?><?= erBi('Error log', 'سجل الأخطاء') ?></a>
        <a class="o-qa" href="admin.php?mail_check=1"><?= $icon('mail') ?><?= erBi('Email check', 'فحص البريد') ?></a>
        <a class="o-qa" href="admin.php?photo_check=1"><?= $icon('art') ?><?= erBi('Photo check', 'فحص الصور') ?></a>
      </div>
    </section>
<?php endif; ?>
