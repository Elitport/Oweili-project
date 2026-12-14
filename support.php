<?php require_once 'config.php'; require_once __DIR__ . '/platform_lib.php'; require_once __DIR__ . '/studio_lib.php'; require_once __DIR__ . '/page_cache.php'; erPublicPage(); ?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => 'Help & Support', 'ar' => 'المساعدة والدعم', 'desc_en' => 'Questions about buying, selling or joining ERTSSAM? The answers are here.', 'desc_ar' => 'أسئلة عن الشراء أو البيع أو الانضمام إلى ارتسام؟ الإجابات هنا.', 'path' => 'support.php']); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;min-height:100vh;background:var(--color-bg);font-family:var(--font-sans);overflow-x:hidden;}
.page{position:relative;z-index:10;width:100%;max-width:1000px;margin:0 auto;padding:calc(var(--nav-h) + var(--space-xl)) var(--space-lg) var(--space-2xl);}
.page-header{margin-bottom:48px;animation:riseUp .15s ease-out both;margin-inline:auto;text-align:center;}   /* the same centred title card as the other pages (owner, 13 Nov 2026) */
.er-backdrop ~ * .page-header h1#t-h1{font-size:clamp(28px,3vw,40px);}
.page-header p{margin-inline:auto;}
.page-badge{display:inline-flex;align-items:center;gap:8px;padding:5px 14px;border-radius:999px;margin-bottom:16px;background:rgba(var(--rgb-accent),0.05);border:1px solid rgba(var(--rgb-accent),0.15);font-size:12px;letter-spacing:0.14em;text-transform:uppercase;color:var(--color-accent);}
.pulse-dot{width:6px;height:6px;border-radius:50%;background:var(--color-accent);box-shadow:0 0 8px rgba(var(--rgb-accent),0.5);animation:pulse 2s infinite;}
.page-header h1{font-size:clamp(28px,4vw,48px);font-weight:700;color:var(--color-dark);margin-bottom:12px;letter-spacing:-0.02em;}
.page-header h1 em{font-style:normal;font-weight:700;color:var(--color-highlight);}
.page-header p{font-size:var(--fs-body);color:var(--color-body);line-height:1.7;max-width:580px;}.section-title{font-size:var(--fs-section);font-weight:700;color:var(--color-dark);letter-spacing:-0.02em;margin:0 0 var(--space-md);}
/* CONTACT CARDS */
.contact-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:48px;animation:riseUp .15s ease-out both;}
.contact-card{background:var(--color-surface);border:1px solid rgba(var(--rgb-ink),0.07);border-radius:var(--radius-card);padding:28px;text-align:center;cursor:pointer;transition:all 0.3s;text-decoration:none;display:block;box-shadow:var(--shadow-card);}
.contact-card:hover{transform:translateY(-4px);box-shadow:0 16px 32px rgba(var(--rgb-shadow),0.08);}
.contact-icon{font-size:32px;margin-bottom:14px;color:var(--color-dark);}
.contact-card h3{font-size:var(--fs-subtitle);font-weight:700;color:var(--color-dark);margin-bottom:8px;}
.contact-card p{font-size:var(--fs-body);color:var(--color-body);line-height:1.7;margin-bottom:14px;}
.contact-link{font-size:12px;font-weight:700;color:var(--color-accent);letter-spacing:0.06em;text-transform:uppercase;}
/* FAQ */
.faq-section{margin-bottom:48px;animation:riseUp .15s ease-out both;}
.faq-item{background:var(--color-surface);border:1px solid rgba(var(--rgb-ink),0.07);border-radius:14px;margin-bottom:10px;overflow:hidden;box-shadow:var(--shadow-card);}
.faq-q{padding:18px 20px;font-size:14px;font-weight:600;color:var(--color-dark);cursor:pointer;display:flex;align-items:center;justify-content:space-between;transition:background 0.2s;}
.faq-q:hover{background:rgba(var(--rgb-surface),0.8);}
.faq-arrow{font-size:var(--fs-body);color:var(--color-body);transition:transform 0.3s;}
.faq-item.open .faq-arrow{transform:rotate(180deg);}
.faq-a{max-height:0;overflow:hidden;transition:max-height 0.35s ease,padding 0.35s ease;}
.faq-item.open .faq-a{max-height:200px;padding:0 20px 18px;}
.faq-a p{font-size:var(--fs-body);color:var(--color-body);line-height:1.7;}
/* LEGAL */
.legal-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;animation:riseUp .15s ease-out both;}
.legal-grid.three{grid-template-columns:repeat(3,1fr);}   /* while the 4th card is hidden: the 3 cards in one row (owner, 11 Nov 2026) */
.legal-card{background:var(--color-surface);border:1px solid rgba(var(--rgb-ink),0.07);border-radius:16px;padding:24px;cursor:pointer;transition:all 0.25s;text-decoration:none;display:block;box-shadow:var(--shadow-card);}
.legal-card:hover{background:rgba(var(--rgb-surface),0.85);transform:translateX(4px);}
.legal-card h4{font-size:var(--fs-subtitle);font-weight:700;color:var(--color-dark);margin-bottom:6px;}
.legal-card p{font-size:var(--fs-body);color:var(--color-body);line-height:1.6;}
.legal-arrow{float:right;color:var(--color-body);font-size:14px;}
[dir="rtl"] .legal-card:hover{transform:translateX(-4px);}
[dir="rtl"] .legal-arrow{float:left;}
@keyframes riseUp {from{opacity:1}to{opacity:1}}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:0.4}}
[dir="rtl"] .contact-grid,[dir="rtl"] .legal-grid{direction:rtl;}
[dir="rtl"] .page-header p{text-align:center;}
/* only "Write to Us" shown (Community hidden, owner 8 Nov 2026): it sits in the middle column */
@media(min-width:769px){.contact-grid.one .contact-card{grid-column:2;}.contact-grid.one .sp-form-card{grid-column:1 / -1;width:100%;max-width:640px;margin:0 auto;}}
.sp-form-card{cursor:default;text-align:center;}
.sp-form-card .sp-h{font-size:var(--fs-card);font-weight:700;color:var(--color-dark);letter-spacing:-0.02em;margin-bottom:8px;}
.sp-form-card:hover{transform:none;box-shadow:var(--shadow-card);}
.sp-form{text-align:start;margin-top:4px;}
.sp-form .field{margin-bottom:12px;}
.sp-form textarea{width:100%;min-height:120px;resize:vertical;}
.sp-row{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
@media(max-width:560px){.sp-row{grid-template-columns:1fr;}}
.sp-trap{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);clip-path:inset(50%);white-space:nowrap;}
.sp-note{font-size:13px;color:var(--color-body);margin:0 0 12px;}
.sp-alt{font-size:13px;color:var(--color-body);margin:14px 0 0;}
.sp-form-card .ok-box{text-align:start;}
@media(max-width:768px){.contact-grid{grid-template-columns:1fr;}.legal-grid,.legal-grid.three{grid-template-columns:1fr;}.page{padding:calc(var(--nav-h) + var(--space-md)) var(--space-sm) var(--space-xl);}}
</style>
</head>
<body class="er-short-hero">
<?= erStudioBackdrop('studio-table') ?>
<div class="bg-wrap">
  
</div>
<div class="overlay"></div>
<?php include __DIR__ . "/nav.php"; ?>
<div class="page" id="pg">
  <div class="page-header">
    <h1 id="t-h1">Help &amp; Support</h1>
    <p id="t-desc">Got a question? Just ask. A real person on our team will help you.</p>
  </div>

  <?php require_once __DIR__ . '/gallery_lib.php'; $spOne = !erCommunityPageOn(); /* one card: "Get in Touch" becomes its title, no separate card (owner, 11 Nov 2026) */ ?>
  <?php if (!$spOne): ?><p class="section-title" id="t-ct-title">Get in Touch</p><?php endif; ?>
  <div class="contact-grid<?= $spOne ? ' one' : '' ?>">
    <?php /* "Write to Us" is a real form now (owner, 9 Nov 2026): support_send.php sends it to contact@ertssam.com and Bashro Customer Service */ ?>
    <div class="contact-card sp-form-card" id="write">
      <div class="contact-icon"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5l8.5 6.5 8.5-6.5"/></svg></div><?php /* a thin outline icon like the rest of the site (owner, 15 Dec 2026; was a colour emoji) */ ?>
      <?php if ($spOne): ?><h2 class="sp-h" id="t-ct-title">Get in Touch</h2><?php else: ?><h3 id="t-c1">Write to Us</h3><?php endif; ?>
      <p id="t-c1d">Send us a message. We reply within 24 hours, usually sooner.</p>
      <form class="sp-form" id="sp-form" novalidate>
        <?= csrfField() ?>
        <div class="sp-trap" aria-hidden="true"><label><span class="bi-en">Website</span><span class="bi-ar">الموقع</span> <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="sp-row">
          <div class="field"><label for="sp-name"><span class="bi-en">Your name</span><span class="bi-ar">اسمك</span></label><input id="sp-name" name="name" required maxlength="120" autocomplete="name"></div>
          <div class="field"><label for="sp-email"><span class="bi-en">Email</span><span class="bi-ar">البريد الإلكتروني</span></label><input id="sp-email" name="email" type="email" required maxlength="160" autocomplete="email" dir="ltr"></div>
        </div>
        <div class="field"><label for="sp-phone"><span class="bi-en">Phone (optional)</span><span class="bi-ar">الهاتف (اختياري)</span></label><input id="sp-phone" name="phone" type="tel" maxlength="30" autocomplete="tel" dir="ltr"></div>
        <div class="field"><label for="sp-msg"><span class="bi-en">Your message</span><span class="bi-ar">رسالتك</span></label><textarea id="sp-msg" name="message" required maxlength="3000" rows="5"></textarea></div>
        <p class="sp-note"><span class="bi-en">We use your details only to answer you</span><span class="bi-ar">نستخدم بياناتك فقط للرد عليك</span> <a href="privacy.php"><span class="bi-en">Privacy Policy</span><span class="bi-ar">سياسة الخصوصية</span></a></p>
        <div class="err-box" id="sp-err" role="alert" hidden></div>
        <button type="submit" class="btn btn-primary btn-block" id="sp-send"><span class="bi-en">Send message</span><span class="bi-ar">أرسل الرسالة</span></button>
      </form>
      <div class="ok-box" id="sp-ok" role="status" hidden><span class="bi-en">Thank you! We received your message and will reply soon. We also sent you a short email.</span><span class="bi-ar">شكرا لك! وصلتنا رسالتك وسنرد عليك قريبا، وأرسلنا لك بريدا قصيرا.</span></div>
      <p class="sp-alt"><span class="bi-en">Or write to</span><span class="bi-ar">أو راسلنا على</span> <a href="mailto:<?= e(erContactEmail()) ?>" dir="ltr"><?= e(erContactEmail()) ?></a></p>
    </div>
    <?php /* "Join the Community" is hidden while the Community page is hidden (owner, 8 Nov 2026); it comes back by itself with Admin → Settings → Community */
    require_once __DIR__ . '/gallery_lib.php'; if (erCommunityPageOn()): ?>
    <a class="contact-card" href="register.php">
      <div class="contact-icon"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.7-.8 1.7-1.7 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-.9.8-1.7 1.7-1.7h2.1A4.5 4.5 0 0 0 21 10.7C21 6.4 17 3 12 3z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="12" cy="7.5" r="1.2"/><circle cx="16.5" cy="11" r="1.2"/></svg></div>
      <h3 id="t-c3">Join the Community</h3>
      <p id="t-c3d">Create your free account and meet artists who share your love of art</p>
      <span class="contact-link" id="t-c3l">Join Free →</span>
    </a>
    <?php endif; ?>
  </div>

  <p class="section-title" id="t-faq-title">Frequently Asked Questions</p>
  <div class="faq-section" id="faqSection"></div>

  <p class="section-title" id="t-legal-title">Legal & Policies</p>
  <?php $spReportOn = false;   /* "Report Misuse of Your Art" card: hidden for now (owner, 11 Nov 2026). Set to true to bring it back */ ?>
  <div class="legal-grid<?= $spReportOn ? '' : ' three' ?>">
    <a class="legal-card" href="#">
      <span class="legal-arrow">→</span>
      <h4 id="t-l1">Your Art Stays Yours</h4>
      <p id="t-l1d">Everything you share on ERTSSAM still belongs to you. Always.</p>
    </a>
    <a class="legal-card" href="terms.php">
      <span class="legal-arrow">→</span>
      <h4 id="t-l2">Terms of Use</h4>
      <p id="t-l2d">Using ERTSSAM means you agree to our community guidelines</p>
    </a>
    <a class="legal-card" href="privacy.php">
      <span class="legal-arrow">→</span>
      <h4 id="t-l3">Privacy</h4>
      <p id="t-l3d">We protect your personal data and your creative work. That is a promise.</p>
    </a>
    <?php if ($spReportOn): ?><a class="legal-card" href="mailto:<?= e(erContactEmail()) ?>">
      <span class="legal-arrow">→</span>
      <h4 id="t-l4">Report Misuse of Your Art</h4>
      <p id="t-l4d">Someone used your art without asking? Tell us right away.</p>
    </a><?php endif; ?>
  </div>
</div>

<script>
/* "Write to Us" form → support_send.php (owner, 9 Nov 2026) */
(function(){
  var f = document.getElementById('sp-form'); if (!f) return;
  var err = document.getElementById('sp-err'), ok = document.getElementById('sp-ok'), btn = document.getElementById('sp-send');
  var M = {
    required: ['Please fill in your name, email and message', 'يرجى كتابة اسمك وبريدك ورسالتك'],
    email: ['Please enter a valid email address', 'يرجى إدخال بريد إلكتروني صالح'],
    phone: ['Please check the phone number', 'يرجى التحقق من رقم الهاتف'],
    short: ['Please write a little more in your message', 'يرجى كتابة رسالة أطول قليلا'],
    rate: ['You sent several messages already. Please try again in an hour.', 'أرسلت عدة رسائل. حاول مرة أخرى بعد ساعة.'],
    csrf: ['This page was open for a long time. Please refresh it and send again.', 'بقيت الصفحة مفتوحة طويلا. حدّثها وأرسل مرة أخرى.'],
    server: ['We could not send it. Please try again, or email us.', 'تعذّر الإرسال. حاول مرة أخرى أو راسلنا بالبريد.']
  };
  function ar(){ return document.documentElement.getAttribute('dir') === 'rtl'; }
  /* the exact boxes that are wrong get the error look, and the first one gets the focus */
  var BOX = { email: ['email'], phone: ['phone'], short: ['message'] };
  function mark(boxes){
    ['name', 'email', 'phone', 'message'].forEach(function(k){ var i = f.elements[k], on = boxes.indexOf(k) >= 0;
      i.closest('.field').classList.toggle('has-error', on); if (on) i.setAttribute('aria-invalid', 'true'); else i.removeAttribute('aria-invalid'); });
    if (boxes.length) f.elements[boxes[0]].focus();
  }
  function show(code, boxes){ var m = M[code] || M.server; err.textContent = m[ar() ? 1 : 0]; err.hidden = false; mark(boxes || BOX[code] || []); }
  f.addEventListener('input', function(e){ var d = e.target.closest('.field'); if (d) { d.classList.remove('has-error'); e.target.removeAttribute('aria-invalid'); } });
  f.addEventListener('submit', function(e){
    e.preventDefault(); err.hidden = true; mark([]);
    var n = f.elements['name'].value.trim(), em = f.elements['email'].value.trim(), msg = f.elements['message'].value.trim();
    if (!n || !em || !msg) return show('required', [!n && 'name', !em && 'email', !msg && 'message'].filter(Boolean));
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) return show('email');
    var d = new FormData(f); d.append('lang', ar() ? 'ar' : 'en');
    btn.disabled = true;
    fetch('support_send.php', { method: 'POST', body: d, credentials: 'same-origin' })
      .then(function(r){ return r.json().catch(function(){ return { ok: false, error: 'server' }; }); })
      .then(function(j){ if (j && j.ok) { f.hidden = true; ok.hidden = false; } else { show(j && j.error); btn.disabled = false; } })
      .catch(function(){ show('server'); btn.disabled = false; });
  });
})();
</script>
<script>
const FAQS={
  en:[
    {q:'How do I create an account?',a:'Tap "Join Free" at the top. Add your name, email, phone and a password. Then confirm your email, and you are in.'},
    {q:'Does it cost anything to join?',a:'Joining ERTSSAM is free. When a piece sells, ERTSSAM keeps <?= erCommissionText() ?> before VAT. That covers shipping and advertising.'},
    {q:'Can I share my artwork on ERTSSAM?',a:'Yes, please do. Once our team approves your profile, add your work from your dashboard. Photograph it at 25%, 50% and 100%. Then it appears in the gallery and on your profile.'},
    {q:'How do I report a problem?',a:'Write to us at <?= e(erContactEmail()) ?>. A real person on our team will help you.'},
    {q:'Is ERTSSAM available in Arabic?',a:'Yes. ERTSSAM speaks Arabic and English. Tap the language button at the top to switch.'}
  ],
  ar:[
    {q:'كيف أنشئ حسابا؟',a:'اضغط «انضم مجانا» في الأعلى. أضف اسمك وبريدك وجوالك وكلمة مرور. ثم أكّد بريدك، وأهلا بك معنا.'},
    {q:'هل الانضمام مجاني؟',a:'الانضمام إلى ارتسام مجاني. وعند بيع عمل، يأخذ ارتسام <?= erCommissionText() ?> قبل ضريبة القيمة المضافة. وهي تغطي الشحن والإعلان.'},
    {q:'هل يمكنني مشاركة أعمالي على ارتسام؟',a:'نعم، ويسعدنا ذلك. بعد موافقة فريقنا على ملفك، أضف أعمالك من لوحة التحكم. صوّر العمل عند 25% و50% و100%. بعدها يظهر في المعرض وفي ملفك.'},
    {q:'كيف أبلّغ عن مشكلة؟',a:'راسلنا على <?= e(erContactEmail()) ?>. سيساعدك شخص حقيقي من فريقنا.'},
    {q:'هل ارتسام متاح بالعربية؟',a:'نعم. ارتسام يتحدث العربية والإنجليزية. اضغط زر اللغة في الأعلى للتبديل.'}
  ]
};
const T={
  en:{dir:'ltr',lb:'العربية',explore:'Explore',community:'Community',support:'Support',login:'Sign In',
    badge:'We Are Here for You',h1:'Help &amp; Support',desc:'Got a question? Just ask. A real person on our team will help you.',
    ctTitle:'Get in Touch',c1:'Write to Us',c1d:'Send us a message. We reply within 24 hours, usually sooner.',c3:'Join the Community',c3d:'Create your free account and meet artists who share your love of art.',c3l:'Join Free →',
    faqTitle:'Questions We Hear Often',legalTitle:'Rights & Privacy',
    l1:'Your Art Stays Yours',l1d:'Everything you share on ERTSSAM still belongs to you. Always.',
    l2:'Terms of Use',l2d:'Using ERTSSAM means you agree to our community guidelines.',
    l3:'Privacy',l3d:'We protect your personal data and your creative work. That is a promise.',
    l4:'Report Misuse of Your Art',l4d:'Someone used your art without asking? Tell us right away.'},
  ar:{dir:'rtl',lb:'English',explore:'استكشف',community:'المجتمع',support:'الدعم',login:'تسجيل الدخول',
    badge:'نحن هنا من أجلك',h1:'المساعدة والدعم',desc:'لديك سؤال؟ اسألنا فقط. سيساعدك شخص حقيقي من فريقنا.',
    ctTitle:'تواصل معنا',c1:'اكتب لنا',c1d:'أرسل لنا رسالة. نرد خلال 24 ساعة، وغالبا أسرع.',c3:'انضم للمجتمع',c3d:'أنشئ حسابك المجاني والتقِ بفنانين يشاركونك حب الفن.',c3l:'انضم مجانا →',
    faqTitle:'أسئلة تصلنا كثيرا',legalTitle:'الحقوق والخصوصية',
    l1:'فنك يبقى لك',l1d:'كل ما تشاركه على ارتسام يبقى ملكك. دائما.',
    l2:'شروط الاستخدام',l2d:'باستخدامك ارتسام توافق على إرشادات مجتمعنا.',
    l3:'الخصوصية',l3d:'نحمي بياناتك وأعمالك الإبداعية. هذا وعد منا.',
    l4:'أبلغ عن استخدام فنك دون إذن',l4d:'استخدم أحد فنك دون إذنك؟ أخبرنا فورا.'}
};
let L='en';
const NAV={
  en:{lb:'العربية',community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
    sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',
    login:'Sign In',reg:'Join Free'},
  ar:{lb:'English',community:'المجتمع',marketplace:'المعرض',explore:'الأساليب الفنية',support:'الدعم',
    sp1:'تواصل معنا',sp2:'كيف يعمل الموقع',sp3:'شروط الاستخدام',
    login:'تسجيل الدخول',reg:'انضم مجانا'}
};
function applyNav(l){
  const n=NAV[l];
  const set=(id,v)=>{const e=document.getElementById(id);if(e)e.textContent=v;};
  set('lb',n.lb);
  set('nav-community-label',n.community);
  set('nav-marketplace-label',n.marketplace);set('nav-explore-label',n.explore);set('nav-support-label',n.support);
  
  set('dd-sp1',n.sp1);set('dd-sp2',n.sp2);set('dd-sp3',n.sp3);
  set('n-login-t',n.login);set('n-reg-t',n.reg);
  const mk=document.getElementById('nav-marketplace-link');
  if(mk)mk.href=l==='en'?'marketplace.php?lang=en':'marketplace.php?lang=ar';
}
function buildFAQ(l){
  const container=document.getElementById('faqSection');
  container.innerHTML=FAQS[l].map((f,i)=>`
    <div class="faq-item" id="faq${i}" onclick="toggleFaq(${i})">
      <div class="faq-q">${f.q}<span class="faq-arrow">▼</span></div>
      <div class="faq-a"><p>${f.a}</p></div>
    </div>`).join('');
}
function toggleFaq(i){
  const el=document.getElementById('faq'+i);
  el.classList.toggle('open');
}
function apply(l){
  const t=T[l];
  document.getElementById('html').lang=l;
  document.getElementById('html').setAttribute('dir',t.dir);
  document.documentElement.setAttribute('dir',t.dir);
  document.getElementById('pg').setAttribute('dir',t.dir);
  document.getElementById('topnav').setAttribute('dir',t.dir);
  applyNav(l);
  const keys=['badge','h1','desc','c1','c1d','c3','c3d','c3l','l1','l1d','l2','l2d','l3','l3d','l4','l4d'];
  keys.forEach(k=>{const el=document.getElementById('t-'+k);if(el)el.innerHTML=t[k];});
  // section titles whose ids differ from their T keys
  const setH=(id,v)=>{const e=document.getElementById(id);if(e)e.innerHTML=v;};
  setH('t-ct-title',t.ctTitle);
  setH('t-faq-title',t.faqTitle);
  setH('t-legal-title',t.legalTitle);
  buildFAQ(l);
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
