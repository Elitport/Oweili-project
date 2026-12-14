<?php require_once 'config.php'; require_once __DIR__ . '/page_cache.php'; erPublicPage(); ?>
<!DOCTYPE html>
<html <?php require_once __DIR__ . '/lang_lib.php'; erHtmlAttrs(true); ?> id="html">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php require_once __DIR__ . '/seo_lib.php'; erSeo(['en' => 'Join ERTSSAM', 'ar' => 'انضم إلى ارتسام', 'desc_en' => 'Join free as an artist or a collector. Real art, made by real hands.', 'desc_ar' => 'انضم مجانا كفنان أو مقتن. فن أصيل بأيد حقيقية.', 'path' => 'register.php']); ?>
<?php include __DIR__ . '/theme_head.php'; ?>
<link rel="stylesheet" href="<?= erAsset('assets/css/ertssam.css') ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html,body{width:100%;min-height:100vh;background:var(--color-bg);font-family:var(--font-sans);overflow-x:hidden;}
.wrap{position:relative;z-index:10;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:100px 20px 50px;}
.head{text-align:center;margin-bottom:34px;animation:riseUp .15s ease-out both;}
.head h1{font-size:clamp(28px,4vw,40px);font-weight:700;color:var(--color-dark);margin-bottom:10px;letter-spacing:-0.02em;}
.head h1 em{font-style:normal;font-weight:700;color:var(--color-highlight);}
.head p{font-size:var(--fs-body);color:var(--color-body);}
.choices{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:22px;grid-auto-rows:1fr;width:100%;}
.wrap > .choices.choices{max-width:1180px !important;}
.wrap > .choices.choices[data-n="3"]{grid-template-columns:repeat(3,minmax(0,1fr));max-width:900px !important;}
.choice{display:flex;flex-direction:column;align-items:center;text-decoration:none;background:var(--color-surface);border:1px solid rgba(var(--rgb-ink),0.08);border-radius:var(--radius-card);padding:32px 22px;text-align:center;transition:transform 0.3s ease,box-shadow 0.3s ease,border-color 0.3s;animation:riseUp .15s ease-out both;}
.choice:hover,.choice:focus-visible{transform:translateY(-6px);box-shadow:0 24px 50px rgba(var(--rgb-shadow),0.1);border-color:rgba(var(--rgb-accent),0.3);}
.choice .icon{width:74px;height:74px;border-radius:50%;margin:0 auto 18px;display:flex;align-items:center;justify-content:center;background:rgba(var(--rgb-primary),0.12);}
.choice .icon svg{width:34px;height:34px;fill:none;stroke:var(--color-dark);stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round;}
.choice h2{font-size:var(--fs-card);font-weight:700;color:var(--color-dark);margin-bottom:8px;}
.choice p{font-size:var(--fs-body);color:var(--color-body);line-height:1.7;margin-bottom:18px;}
.choice .go{display:inline-block;margin-top:auto;padding:12px 22px;min-height:44px;border-radius:8px;font-size:13px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;white-space:nowrap;background:var(--color-accent);color:var(--color-on-accent);}
/* the card buttons look like the site's other buttons (8 px corners) and stay clearly active in dark mode: the pink main button (owner, 12 Dec 2026) */
html.dark-mode .choice .go{background:var(--color-primary);color:#2B1F1C;}
html.dark-mode .choice:hover .go,html.dark-mode .choice:focus-visible .go{background:var(--color-primary-dark);}
.foot{margin-top:26px;font-size:13px;color:var(--color-body);}
.foot a{color:var(--color-accent);text-decoration:none;font-weight:600;}
/* on the photo: the same small frosted card as the heading, so the line is easy to read */
.er-backdrop ~ .wrap > .foot{width:fit-content;max-width:100%;padding:10px 18px;border-radius:var(--radius-card);background:var(--studio-glass);-webkit-backdrop-filter:blur(14px) saturate(1.15);backdrop-filter:blur(14px) saturate(1.15);border:1px solid var(--studio-glass-edge);color:var(--color-dark);}
@keyframes riseUp {from{opacity:1}to{opacity:1}}
@media(max-width:1200px){.wrap > .choices.choices,.wrap > .choices.choices[data-n="3"]{grid-template-columns:repeat(2,minmax(0,1fr));max-width:760px !important;}}
@media(max-width:640px){.wrap > .choices.choices,.wrap > .choices.choices[data-n="3"]{grid-template-columns:1fr;max-width:460px !important;}}
</style>
</head>
<body class="er-short-hero">
<?php require_once __DIR__ . '/studio_lib.php'; echo erStudioBackdrop('pink-palette');   /* the pink palette, whole (owner, 6 Nov 2026) */ ?>
<div class="bg-wrap"></div>
<div class="overlay"></div>
<?php include __DIR__ . "/nav.php"; ?>

<div class="wrap">
  <div class="head">
    <h1 id="t-h1">Join ERTSSAM</h1>
    <p id="t-sub">Choose how you would like to join us</p>
    <div class="j-hero-btns"><a class="btn btn-primary" id="t-hb-a" href="register_artist.php">I am an Artist</a><a class="btn btn-secondary" id="t-hb-c" href="register_collector.php">I am a Collector</a></div>
    <a class="j-all" id="t-all" href="#ways">or see all the ways to join ↓</a><?php /* the hero buttons stay (owner, 11 Dec 2026); this link points to the 4 cards (owner, 15 Dec 2026) */ ?>
  </div>
  <?php /* four equal cards (owner, 11 Dec 2026): what each one gets and what it needs, one button each.
     The art institute card shows only while Art Institutes is switched on (its sign-up page answers 404 when off) */
  require_once __DIR__ . '/gallery_lib.php'; require_once __DIR__ . '/artwork_lib.php';
  $joinCards = [
    ['artist', 'register_artist.php', ['Artist', 'رسام'],
      ['Sell your handmade art with a certificate of authenticity · Needed: your ID and 3 to 5 photos of your work', 'بع فنك اليدوي بشهادة أصالة · المطلوب: هويتك و3 إلى 5 صور من أعمالك'],
      ['Join as an artist', 'انضم كرسام'],
      '<path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.7-.8 1.7-1.7 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-.9.8-1.7 1.7-1.7h2.1A4.5 4.5 0 0 0 21 10.7C21 6.4 17 3 12 3z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="10" cy="7.3" r="1.2"/><circle cx="14.5" cy="7.3" r="1.2"/>'],
    ['collector', 'register_collector.php', ['Collector', 'مقتني'],
      ['Collect original handmade art and follow the artists you love · Needed: your name, email and phone', 'اقتن فنا أصيلا صنعته اليد وتابع فنانيك · المطلوب: اسمك وبريدك وجوالك'],
      ['Join as a collector', 'انضم كمقتن'],
      '<rect x="3" y="3" width="18" height="18" rx="2"/><rect x="6.5" y="6.5" width="11" height="11" rx="1"/><path d="M6.5 15l3.2-3.2 2.6 2.6 1.7-1.7 3.5 3.5"/>'],
  ];
  if (erPartOn('courses')) $joinCards[] = ['institute', 'register_institute.php', ['Art institute', 'معهد فني'],
      ['List your art courses and receive bookings · Needed: Commercial Register or Freelance document and your training licence', 'اعرض دوراتك الفنية واستقبل الحجوزات · المطلوب: السجل التجاري أو وثيقة العمل الحر وترخيص التدريب'],
      ['Join as an art institute', 'انضم كمعهد فني'],
      '<path d="M3 9l9-5 9 5-9 5-9-5z"/><path d="M7 11.2V16c0 1.4 2.2 2.6 5 2.6s5-1.2 5-2.6v-4.8"/><path d="M21 9v5"/>'];
  $joinCards[] = ['museum', 'register_museum.php', ['Museum', 'متحف'],
      ['Show your museum on the Art Map and keep its details up to date · Needed: Commercial Register or an official letter and your National Address certificate', 'اعرض متحفك على وجهات وحدّث بياناته · المطلوب: السجل التجاري أو خطاب رسمي وشهادة العنوان الوطني'],
      ['Join as a museum', 'انضم كمتحف'],
      '<path d="M3 9.5L12 4l9 5.5"/><path d="M4 21h16"/><path d="M5 18h14"/><path d="M6.5 10v8M10 10v8M14 10v8M17.5 10v8"/>'];
  ?>
  <div class="choices" id="ways" data-n="<?= count($joinCards) ?>">
    <?php foreach ($joinCards as [$k, $href, $t, $d, $go, $svg]): ?>
    <a class="choice c-<?= $k ?>" href="<?= $href ?>">
      <div class="icon"><svg viewBox="0 0 24 24" aria-hidden="true"><?= $svg ?></svg></div>
      <h2><?= erBi($t[0], $t[1]) ?></h2>
      <p><?= erBi($d[0], $d[1]) ?></p>
      <span class="go"><?= erBi($go[0], $go[1]) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <div class="foot">
    <span id="t-have">Already one of us?</span> <a href="login.php" id="t-login">Sign In</a>
  </div>
</div>

<script>
const T={
  en:{dir:'ltr',lb:'العربية',h1:'Join ERTSSAM',sub:'Choose how you would like to join us',
    aTitle:'I am an Artist',aDesc:'Share your work and sell it to people who care. We review every artist by hand. You will need a photo and a few artworks. A short video is optional.',aGo:'Join as Artist',
    cTitle:'I am a Collector',cDesc:'Find art made by real hands and bring it home. Signing up takes a minute.',cGo:'Join as Collector',
    have:'Already one of us?',all:'or see all the ways to join ↓',login:'Sign In',
    nav:{community:'Community',marketplace:'Gallery',explore:'Art Styles',support:'Support',
      sp1:'Contact Us',sp2:'How It Works',sp3:'Terms of Use',login:'Sign In',reg:'Join Free'}},
  ar:{dir:'rtl',lb:'English',h1:'انضم إلى ارتسام',sub:'اختر كيف تحب أن تنضم إلينا',
    aTitle:'أنا فنان',aDesc:'شارك أعمالك وبِعها لمن يقدّرها. نراجع كل فنان بعناية. ستحتاج صورة وبعض أعمالك، والمقطع القصير اختياري.',aGo:'انضم كفنان',
    cTitle:'أنا مقتن',cDesc:'اعثر على فن صنعته أيد حقيقية، وخذه إلى بيتك. التسجيل يستغرق دقيقة.',cGo:'انضم كمقتن',
    have:'أنت معنا بالفعل؟',all:'أو شاهد كل طرق الانضمام ↓',login:'تسجيل الدخول',
    nav:{community:'المجتمع',marketplace:'المعرض',explore:'الأساليب الفنية',support:'الدعم',
      sp1:'تواصل معنا',sp2:'كيف يعمل الموقع',sp3:'شروط الاستخدام',login:'تسجيل الدخول',reg:'انضم مجانا'}}
};
let L='en';
function setTxt(id,v){const el=document.getElementById(id);if(el)el.textContent=v;}
function setHtml(id,v){const el=document.getElementById(id);if(el)el.innerHTML=v;}
function apply(l){
  const t=T[l];
  document.getElementById('html').lang=l;
  document.getElementById('html').setAttribute('dir',t.dir);
  document.documentElement.setAttribute('dir',t.dir);
  document.getElementById('topnav').setAttribute('dir',t.dir);
  document.getElementById('lb').textContent=t.lb;
  setHtml('t-h1',t.h1);setTxt('t-sub',t.sub);
  setTxt('t-a-title',t.aTitle);setTxt('t-hb-a',t.aTitle);setTxt('t-hb-c',t.cTitle);setTxt('t-a-desc',t.aDesc);setTxt('t-a-go',t.aGo);
  setTxt('t-c-title',t.cTitle);setTxt('t-c-desc',t.cDesc);setTxt('t-c-go',t.cGo);
  setTxt('t-have',t.have);if(t.all)setTxt('t-all',t.all);setTxt('t-login',t.login);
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
