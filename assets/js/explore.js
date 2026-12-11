/* =====================================================================
 *  explore.js — Art Styles (explore.php)
 *  - draws the grid of style cards from art_styles.js (the one data source)
 *  - the filter bar (All + 6 categories, each with its count)
 *  - the style window (a <dialog>) with 10 parts: name, essence, story,
 *    techniques, signs of a real hand, tools, difficulty and time, famous
 *    artists, the collector's guide, and the latest artwork of this type
 *    from the Gallery (window.OW_LIVE, filled by explore.php from the database)
 *  - every text is printed in both languages (bi-en / bi-ar); the page
 *    direction decides which one shows, so the language button needs no redraw
 *  - cover pictures come from art_covers.js (SVG in the brand colors, rule 31),
 *    so they follow light and dark mode. Real artworks can replace them later.
 *  Read only: nothing the visitor types is used. The web address (#id) is
 *  only matched against the known style list.
 * ===================================================================== */
(function () {
  'use strict';
  /* ERTSSAM is handmade art only (owner, 6 Nov 2026): the Digital and Photography styles stay in
     art_styles.js but are hidden here (not deleted). OW_HIDDEN_CATS is the one list. */
  var HIDDEN_CATS = window.OW_HIDDEN_CATS || ['digital', 'photography'];
  /* Painting and drawing only for now (owner, 8 Nov 2026): the 15 other styles (art_types.php OW_MORE_STYLES,
     sent by explore.php while the Admin switch is off) are hidden too, never deleted */
  var HIDDEN_IDS = window.OW_HIDDEN_STYLES || [];
  /* Colour painting styles first, then drawing (owner, 8 Nov 2026) */
  var DRAWING = ['pencil', 'charcoal', 'ink', 'chinese_ink'];
  var STYLES = (window.OW_ART_STYLES || []).filter(function (s) { return HIDDEN_CATS.indexOf(s.cat) < 0 && HIDDEN_IDS.indexOf(s.id) < 0; });
  /* While the 15 are hidden (owner, 8 Nov 2026): Al-Qatt Al-Asiri sits under Traditional and the
     Islamic & Arab Heritage filter is hidden; with the switch on, both go back */
  var MORE_OFF = HIDDEN_IDS.length > 0;
  if (MORE_OFF) STYLES = STYLES.map(function (s) {
    if (s.cat !== 'heritage') return s;
    var c = {}; for (var k in s) c[k] = s[k]; c.cat = 'traditional'; return c;
  });
  /* painting first, then drawing, then Sculpture and Handmade jewellery (21 Nov 2026) */
  var LATER = function (s) { return s.cat === 'sculpture' || s.cat === 'jewellery' || s.cat === 'pottery' || s.cat === 'textiles'; };
  STYLES = STYLES.filter(function (s) { return DRAWING.indexOf(s.id) < 0 && !LATER(s); })
    .concat(DRAWING.map(function (id) { return STYLES.filter(function (s) { return s.id === id; })[0]; }).filter(Boolean))
    .concat(STYLES.filter(LATER));
  var BY_ID = {};
  STYLES.forEach(function (s) { BY_ID[s.id] = s; });

  var LIVE = window.OW_LIVE || {};
  var CATS = [
    ['all', 'All', 'الكل'],
    ['traditional', 'Traditional', 'تقليدي'],
    ['heritage', 'Islamic & Arab Heritage', 'تراث إسلامي وعربي'],
    ['contemporary', 'Contemporary', 'معاصر'],
    ['nature', 'Nature & Portrait', 'طبيعة وبورتريه'],
    ['sculpture', 'Sculpture', 'النحت'],
    ['jewellery', 'Handmade Jewellery', 'المجوهرات اليدوية'],
    ['pottery', 'Pottery & Ceramics', 'الفخار والخزف'],
    ['textiles', 'Textiles', 'النسيج والخياطة']
  ];
  /* Sculpture and Handmade jewellery (owner, 21 Nov 2026): on Art Styles only, never sold in the Gallery,
     so their window has no "From Our Gallery" part */
  var NOT_IN_GALLERY = ['sculpture', 'jewellery', 'pottery', 'textiles'];
  /* + Pottery & ceramics and Textiles, and six painting styles that are on Art Styles only (owner, 21 and 22 Nov 2026; art_types.php OW_STYLES_ONLY) */
  var STYLES_ONLY = ['glass_painting', 'fabric_painting', 'murals', 'miniature_painting', 'coffee_painting', 'gold_illumination'];
  /* Arabic Calligraphy, Islamic Geometric Art and Islamic Ornamental Art are shown while the other hidden styles stay hidden
     (owner, 22 Nov 2026); they are not Gallery types then, so no "From Our Gallery" part (explore.php OW_MORE_SHOWN) */
  STYLES_ONLY = STYLES_ONLY.concat(window.OW_MORE_SHOWN || []);
  if (MORE_OFF) CATS = CATS.filter(function (c) { return c[0] !== 'heritage'; });
  var LEVELS = {
    beginner: ['Beginner', 'مبتدئ', 1],
    intermediate: ['Intermediate', 'متوسط', 2],
    advanced: ['Advanced', 'متقدم', 3]
  };

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function bi(en, ar) {
    return '<span class="bi-en" lang="en">' + esc(en) + '</span><span class="bi-ar" lang="ar">' + esc(ar) + '</span>';
  }

  /* ---------- cover pictures: drawn in art_covers.js (shared with the upload form) ---------- */
  function cover(s, fit) {
    return window.OW_ART_COVER ? window.OW_ART_COVER(s.id, s.en.name + ' · ' + s.ar.name, fit) : '';
  }

  /* ---------- real artworks (art_photos.js): one free, credited artwork per style; the drawing stays where there is none ---------- */
  var LIC_AR = { 'Public domain': 'ملكية عامة', 'CC0': 'CC0 (ملكية عامة)' };
  function photo(s, big) {
    var p = window.OW_ART_PHOTO && window.OW_ART_PHOTO[s.id];
    if (!p) return '';
    var b = window.OW_STYLE_IMG || '/assets/img/styles/';
    var f = b + s.id + (big ? '' : '-s');   // cards get the small copy, the window the larger one
    var q = p.v ? '?v=' + encodeURIComponent(p.v) : '';   // a replaced picture carries a version, so cached copies are not reused
    return '<picture><source type="image/webp" srcset="' + f + '.webp' + q + '"><img class="' + (big ? 'm-photo' : 'sc-photo') + '" src="' + f + '.jpg' + q + '" width="' + p.w + '" height="' + p.h +
      '" alt="' + esc(p.en + ' · ' + p.ar) + '" loading="lazy" decoding="async"></picture>';
  }
  function credit(s) {
    var p = window.OW_ART_PHOTO && window.OW_ART_PHOTO[s.id];
    if (!p) return '';
    var lic = p.licUrl ? '<a href="' + esc(p.licUrl) + '" target="_blank" rel="noopener license">' + esc(p.lic) + '</a>' : esc(p.lic);
    var src = '<a href="' + esc(p.page) + '" target="_blank" rel="noopener">Wikimedia Commons</a>';
    return '<p class="m-credit"><span class="bi-en" lang="en">' + esc(p.en) + (p.by ? ' · Photo: ' + esc(p.by) : '') + ' · Source: ' + src + ' · ' + lic + '</span>' +
      '<span class="bi-ar" lang="ar">' + esc(p.ar) + (p.by ? ' · تصوير: ' + esc(p.by) : '') + ' · المصدر: ' + src + ' · ' + (LIC_AR[p.lic] ? esc(LIC_AR[p.lic]) : lic) + '</span></p>';
  }

  /* ---------- grid + filter ---------- */
  var grid, filterBar, curCat = 'all';
  function drawGrid() {
    grid.innerHTML = STYLES.map(function (s) {
      NAMES[s.id] = norm(s.en.name + ' ' + s.ar.name);
      return '<li class="sc-item" data-cat="' + esc(s.cat) + '" data-id="' + esc(s.id) + '"><button type="button" class="sc" data-id="' + esc(s.id) + '" aria-haspopup="dialog">' +
        '<span class="sc-img">' + (photo(s) || cover(s)) + '</span>' +
        '<span class="sc-body"><span class="sc-name">' + bi(s.en.name, s.ar.name) + '</span>' +
        '<span class="sc-feel">' + bi(s.en.feel, s.ar.feel) + '</span></span></button></li>';
    }).join('');
  }
  function drawFilters() {
    filterBar.innerHTML = CATS.map(function (c) {
      var n = c[0] === 'all' ? STYLES.length : STYLES.filter(function (s) { return s.cat === c[0]; }).length;
      return '<button type="button" class="pill-f' + (c[0] === curCat ? ' on' : '') + '" data-cat="' + c[0] + '" aria-pressed="' + (c[0] === curCat) + '">' +
        bi(c[1], c[2]) + '<span class="pill-n">' + n + '</span></button>';
    }).join('') +
    /* "Search a style" (owner, 29 Nov 2026): English and Arabic names; Arabic letters forgiving like the Art Map search */
    '<label class="sc-search"><span class="sc-vh">' + bi('Search a style', 'ابحث عن أسلوب') + '</span>' +
    '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>' +
    '<input type="search" id="sc-q" autocomplete="off" enterkeyhint="search" placeholder="' + (document.documentElement.dir === 'rtl' ? 'ابحث عن أسلوب' : 'Search a style') + '"></label>';
  }
  var curQ = '';
  function norm(t) {
    return String(t || '').toLowerCase().replace(/[\u064B-\u065F\u0670\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
      .replace(/[^a-z0-9\u0600-\u06FF]+/g, ' ').trim();
  }
  var NAMES = {};
  function setCat(cat) {
    curCat = cat;
    filterBar.querySelectorAll('.pill-f').forEach(function (b) {
      var on = b.dataset.cat === cat; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    var n = 0;
    var q = norm(curQ);
    grid.querySelectorAll('.sc-item').forEach(function (li) {
      var show = (cat === 'all' || li.dataset.cat === cat) && (!q || (NAMES[li.dataset.id] || '').indexOf(q) >= 0); li.hidden = !show; if (show) n++;
    });
    var cnt = document.getElementById('sc-count');
    if (cnt) cnt.innerHTML = n === 0 && q ? bi('No style matches your search', 'لا يوجد أسلوب يطابق بحثك') : bi(n === 1 ? '1 style' : n + ' styles', n === 1 ? 'أسلوب واحد' : n + ' أساليب');
  }

  /* ---------- the style window ---------- */
  var dlg, body, lastFocus = null;
  function section(titleEn, titleAr, inner, cls) {
    return '<section class="m-sec' + (cls ? ' ' + cls : '') + '"><h3 class="m-h">' + bi(titleEn, titleAr) + '</h3>' + inner + '</section>';
  }
  function list(items, tag) { return '<' + tag + ' class="m-list">' + items + '</' + tag + '>'; }
  /* only show a picture from our own uploads folder (or a full https address) */
  /* pictures only from our own site (uploads/ or the img.php resizer) or a full https address */
  function safeImg(u) { u = String(u || ''); return /^(https:\/\/|\/(?!\/)|uploads\/)[^"'<>\s]*$/.test(u) && u.indexOf('..') === -1 ? u : ''; }
  function liveHtml(s) {
    var en = s.en, ar = s.ar;
    var href = s.type ? 'marketplace.php?type=' + encodeURIComponent(s.type) : 'marketplace.php';
    var btn = s.type ? bi('See ' + en.name + ' in Gallery', 'شاهد ' + ar.name + ' في المعرض') : bi('Explore our Gallery', 'استكشف معرضنا');
    var a = s.type ? LIVE[s.type] : null, img = a ? safeImg(a.image) : '';
    var inner;
    if (a && img) {
      inner = '<a class="live-card" href="' + esc(href) + '"><span class="live-img"><img src="' + esc(img) + '" alt="' + esc(a.title_en + ' · ' + a.title_ar) + '" loading="lazy" data-fb="' + esc(String(a.image_fb || '').split('|').filter(safeImg).join('|')) + '" onerror="var l=(this.dataset.fb||\'\').split(\'|\').filter(Boolean);if(l.length){this.dataset.fb=l.slice(1).join(\'|\');this.src=l[0];}else{this.onerror=null;this.style.visibility=\'hidden\';}"></span>' +
        '<span class="live-txt"><span class="live-kick">' + bi('Newest in our Gallery', 'الأحدث في معرضنا') + '</span>' +
        '<span class="live-title">' + bi(a.title_en, a.title_ar) + '</span>' +
        '<span class="live-by"><span class="bi-en" lang="en">by <bdi>' + esc(a.artist_en) + '</bdi></span><span class="bi-ar" lang="ar">بواسطة <bdi>' + esc(a.artist_ar) + '</bdi></span></span></span></a>';
    } else {
      inner = '<div class="live-card live-empty"><span class="live-img">' + cover(s, true) + '</span>' +
        '<span class="live-txt"><span class="live-title">' + bi('No ' + en.name + ' work in our Gallery yet.', 'لا يوجد عمل من ' + ar.name + ' في معرضنا بعد.') + '</span>' +
        '<span class="live-by">' + bi('Are you an artist? Your piece could be the first one here.', 'هل أنت فنان؟ قد يكون عملك أول ما يُعرض هنا.') + '</span>' +
        '<a class="link" href="register_artist.php">' + bi('Join as Artist', 'انضم كفنان') + '</a></span></div>';
    }
    return section('From Our Gallery', 'من معرضنا', inner + '<div class="m-cta"><a class="btn btn-primary" href="' + esc(href) + '">' + btn + '</a></div>', 'm-live');
  }
  function windowHtml(s) {
    var en = s.en, ar = s.ar, i;
    var story = '';
    for (i = 0; i < en.story.length; i++) story += '<p>' + bi(en.story[i], ar.story[i]) + '</p>';
    var tech = '';
    for (i = 0; i < en.tech.length; i++) {
      tech += '<button type="button" class="tchip">' + bi(en.tech[i][0], ar.tech[i][0]) +
        '<span class="ttip" role="tooltip">' + bi(en.tech[i][1], ar.tech[i][1]) + '</span></button>';
    }
    var signs = '';
    for (i = 0; i < en.signs.length; i++) signs += '<li>' + bi(en.signs[i], ar.signs[i]) + '</li>';
    var tools = '';
    for (i = 0; i < (en.tools || []).length; i++) {
      tools += '<li><span class="t-name">' + bi(en.tools[i][0], ar.tools[i][0]) + '</span><span class="t-use">' + bi(en.tools[i][1], ar.tools[i][1]) + '</span></li>';
    }
    var lv = LEVELS[s.level] || LEVELS.intermediate, dots = '';
    for (i = 1; i <= 3; i++) dots += '<i class="' + (i <= lv[2] ? 'on' : '') + '"></i>';
    var facts = '<div class="facts">' +
      '<div class="fact"><span class="f-k">' + bi('Difficulty', 'مستوى الصعوبة') + '</span><span class="f-v"><span class="lvl" aria-hidden="true">' + dots + '</span>' + bi(lv[0], lv[1]) + '</span></div>' +
      '<div class="fact"><span class="f-k">' + bi('Time for one artwork', 'وقت العمل الواحد') + '</span><span class="f-v">' + bi(en.time, ar.time) + '</span></div>' +
      '<div class="fact fact-wide"><span class="f-k">' + bi('Best for', 'يناسب') + '</span><span class="f-v">' + bi(en.bestFor, ar.bestFor) + '</span></div></div>';
    var artists = '';
    for (i = 0; i < en.artists.length; i++) {
      artists += '<li><span class="a-name">' + bi(en.artists[i][0], ar.artists[i][0]) + '</span><span class="a-meta">' + bi(en.artists[i][1], ar.artists[i][1]) + '</span>' +
        (en.artists[i][2] ? '<span class="a-note">' + bi(en.artists[i][2], ar.artists[i][2]) + '</span>' : '') + '</li>';
    }
    var guide = '';
    for (i = 0; i < en.guide.length; i++) guide += '<li>' + bi(en.guide[i], ar.guide[i]) + '</li>';
    return '<div class="m-cover">' + (photo(s, true) || cover(s, true)) + '</div>' + credit(s) +
      '<div class="m-in">' +
      '<p class="m-kicker">' + bi(en.feel, ar.feel) + '</p>' +
      '<h2 class="m-title" id="m-title">' + bi(en.name, ar.name) + '</h2>' +
      '<p class="m-essence">' + bi(en.essence, ar.essence) + '</p>' +
      section('The Story Behind It', 'حكاية الأسلوب', '<div class="m-story">' + story + '</div>') +
      section('Key Techniques', 'التقنيات الأساسية', '<p class="m-hint">' + bi('Hover or tap a technique to learn more.', 'مرّر أو اضغط على التقنية لتعرف أكثر.') + '</p><div class="tchips">' + tech + '</div><p class="tdesc" aria-live="polite"></p>') +
      section('Signs of a Real Hand', 'علامات اليد الحقيقية', list(signs, 'ol'), 'm-signs') +
      section('Tools & Materials', 'الأدوات والخامات', list(tools, 'ul'), 'm-tools') +
      section('Difficulty & Time', 'الصعوبة والوقت', facts, 'm-facts') +
      (artists ? section('Famous Artists', 'فنانون صنعوا هذا الأسلوب', list(artists, 'ul'), 'm-artists') : '') +
      section('Collector’s Guide: How to recognize authentic ' + en.name + (/work$/i.test(en.name) ? '' : ' work'), 'دليل المقتني: كيف تتعرّف على عمل أصيل في ' + ar.name, list(guide, 'ol'), 'm-guide') +
      (NOT_IN_GALLERY.indexOf(s.cat) < 0 && STYLES_ONLY.indexOf(s.id) < 0 ? liveHtml(s) : (window.OW_COURSES_ON && NOT_IN_GALLERY.indexOf(s.cat) >= 0 ? '<p class="m-courses"><a class="link" href="institutes.php?art=' + encodeURIComponent(s.cat) + '">' + bi('Courses in this art', 'دورات في هذا الفن') + '</a></p>' : '')) +
      '</div>';
  }
  function openStyle(id, push) {
    var s = BY_ID[id];
    if (!s || !dlg) return;
    lastFocus = document.activeElement;
    body.innerHTML = windowHtml(s);
    body.scrollTop = 0;
    if (typeof dlg.showModal === 'function') { if (!dlg.open) dlg.showModal(); } else { dlg.setAttribute('open', ''); }
    document.documentElement.classList.add('m-open');
    if (push !== false && history.replaceState) history.replaceState(null, '', '#' + s.id);
    if (window.owStat) window.owStat('style', s.id);   // the owner dashboard's anonymous counts (ow_stat.js)
    var closeBtn = dlg.querySelector('.m-close'); if (closeBtn) closeBtn.focus();
  }
  function closeStyle() {
    if (!dlg) return;
    if (dlg.open && typeof dlg.close === 'function') dlg.close(); else dlg.removeAttribute('open');
  }
  function onClosed() {
    document.documentElement.classList.remove('m-open');
    if (history.replaceState && location.hash) history.replaceState(null, '', location.pathname + location.search);
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  document.addEventListener('DOMContentLoaded', function () {
    grid = document.getElementById('sc-grid');
    filterBar = document.getElementById('sc-filters');
    dlg = document.getElementById('style-dlg');
    body = document.getElementById('style-body');
    if (!grid || !filterBar) return;
    drawGrid(); drawFilters(); setCat('all');

    filterBar.addEventListener('click', function (e) { var b = e.target.closest('.pill-f'); if (b) setCat(b.dataset.cat); });
    filterBar.addEventListener('input', function (e) { if (e.target.id === 'sc-q') { curQ = e.target.value; setCat(curCat); } });
    grid.addEventListener('click', function (e) { var b = e.target.closest('.sc'); if (b) openStyle(b.dataset.id); });
    if (dlg) {
      /* a technique explains itself in the line under the chips (tap on phones, hover or keyboard) */
      var showTech = function (e) {
        var c = e.target.closest && e.target.closest('.tchip'); if (!c) return;
        body.querySelectorAll('.tchip.on').forEach(function (x) { x.classList.remove('on'); });
        c.classList.add('on');
        var d = body.querySelector('.tdesc'), t = c.querySelector('.ttip');
        if (d && t) d.innerHTML = t.innerHTML;
      };
      body.addEventListener('click', showTech);
      body.addEventListener('focusin', showTech);
      body.addEventListener('mouseover', showTech);
      dlg.querySelector('.m-close').addEventListener('click', closeStyle);
      dlg.addEventListener('close', onClosed);
      /* click on the dark area outside the window closes it */
      dlg.addEventListener('click', function (e) { if (e.target === dlg) closeStyle(); });
    }
    /* open a style straight from a shared link, e.g. explore.php#calligraphy */
    var h = decodeURIComponent((location.hash || '').slice(1));
    if (h && BY_ID[h]) openStyle(h, false);
  });
})();
