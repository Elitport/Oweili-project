<?php
/* TEMPORARY (owner, 13 Dec 2026): the owner types ONE password for the four TEST accounts. Locked by its own secret key; works once; removed straight after.
   The password is never shown, logged or stored in clear: only its one-way hash goes into the four accounts. */
if (!hash_equals('929b989851ec697fe902d6597952416e6ab52b60a9f8635cd9a6ad924fd12886', hash('sha256', (string) ($_GET['k'] ?? '')))) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/platform_lib.php';
require_once __DIR__ . '/test_lib.php';
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex'); header('Content-Type: text/html; charset=utf-8'); header('Referrer-Policy: no-referrer');
if (realpath(__DIR__) !== '/home/u405344949/domains/ertssam.com/public_html') { echo 'Stopped'; exit; }
$done = __DIR__ . '/.logs/zz-testacc-done';
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$err = ''; $made = null;
if (is_file($done) || erTestUserIds()) { $made = erTestAccounts(true); }
elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $p1 = (string) ($_POST['p1'] ?? ''); $p2 = (string) ($_POST['p2'] ?? '');
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) $err = 'The page was open too long. Please try again. · انتهت صلاحية الصفحة، حاول مرة أخرى';
    elseif ($p1 !== $p2) $err = 'The two passwords are not the same. · كلمتا المرور غير متطابقتين';
    elseif (mb_strlen($p1) < 10 || !preg_match('/[A-Za-z]/', $p1) || !preg_match('/\d/', $p1)) $err = 'Please use at least 10 characters with letters and numbers. · استخدم 10 أحرف على الأقل فيها حروف وأرقام';
    else {
        try { $made = erTestCreate($p1); @file_put_contents($done, gmdate('c')); }
        catch (Throwable $e) { error_log('testacc page: ' . get_class($e)); $err = 'Something went wrong, nothing was made. · حدث خطأ، لم يُنشأ شيء'; }
    }
    $p1 = $p2 = ''; unset($_POST['p1'], $_POST['p2']);
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>ERTSSAM test accounts</title>
<style>body{font-family:system-ui,Arial,sans-serif;background:#fff;color:#23314A;max-width:520px;margin:40px auto;padding:0 16px;line-height:1.6}
label{display:block;font-weight:700;margin:16px 0 6px}input{width:100%;box-sizing:border-box;height:48px;padding:0 12px;border:1px solid #8FA1B1;border-radius:8px;font-size:16px}
button{margin-top:20px;height:48px;padding:0 24px;border:0;border-radius:8px;background:#DB8084;color:#23314A;font-weight:700;font-size:15px;cursor:pointer}
.err{background:#fdecec;border:1px solid #e0a0a0;padding:10px 12px;border-radius:8px}.ok{background:#eaf6ee;border:1px solid #9ccfae;padding:10px 12px;border-radius:8px}
li{direction:ltr}</style></head><body>
<h1>ERTSSAM test accounts · الحسابات التجريبية</h1>
<?php if ($made && $made['users']): ?>
  <p class="ok">The four test accounts are ready. Sign in with these emails and the password you chose. · الحسابات الأربعة جاهزة. ادخل بهذه العناوين وكلمة المرور التي اخترتها</p>
  <ul><?php foreach ($made['emails'] as $e): ?><li><?= $h($e) ?></li><?php endforeach; ?></ul>
  <p>Please tell Claude "done" so this page is removed. · أخبر Claude بكلمة "done" ليُزال هذه الصفحة</p>
<?php else: ?>
  <p>Type ONE password for all four test accounts (artist, collector, art institute, museum). It is never shown or saved in clear. · اكتب كلمة مرور واحدة للحسابات الأربعة. لا تُعرض ولا تُحفظ كما هي</p>
  <?php if ($err !== ''): ?><p class="err"><?= $h($err) ?></p><?php endif; ?>
  <form method="post" autocomplete="off"><input type="hidden" name="csrf_token" value="<?= $h(csrfToken()) ?>">
    <label for="p1">Password · كلمة المرور</label><input id="p1" name="p1" type="password" autocomplete="new-password" required minlength="10">
    <label for="p2">Password again · كلمة المرور مرة أخرى</label><input id="p2" name="p2" type="password" autocomplete="new-password" required minlength="10">
    <button type="submit">Make the four test accounts · أنشئ الحسابات الأربعة</button>
  </form>
<?php endif; ?>
</body></html>
