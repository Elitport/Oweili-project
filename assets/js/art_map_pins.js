/* Art Map: the free OpenStreetMap map above the cards (owner, 14 Nov 2026). One pin per place shown in the cards
   (the same tab, region and search); tapping a pin shows its name and a link to its page. Leaflet is served from our
   own files (assets/vendor/leaflet, BSD-2-Clause); the map pictures come from tile.openstreetmap.org with its credit. */
(function () {
  function start() {
    var el = document.getElementById('m-map');
    if (!el || !window.L) return;
    var pins = [];
    try { pins = JSON.parse(el.getAttribute('data-pins') || '[]'); } catch (e) { return; }
    if (!pins.length) return;
    var ar = document.documentElement.dir === 'rtl';
    var map = L.map(el, { scrollWheelZoom: false, attributionControl: true, zoomControl: true });
    map.attributionControl.setPrefix(false);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">' + (ar ? 'المساهمون في OpenStreetMap' : 'OpenStreetMap contributors') + '</a>'
    }).addTo(map);
    var css = getComputedStyle(document.documentElement);
    var pink = (css.getPropertyValue('--color-primary') || '#DB8084').trim();
    var navy = (css.getPropertyValue('--color-accent') || '#23314A').trim();
    var bounds = [], marks = [];
    pins.forEach(function (p) {
      var m = L.circleMarker([p.lat, p.lng], { radius: 8, color: navy, weight: 2, fillColor: pink, fillOpacity: 0.95 });
      var box = document.createElement('div');
      box.className = 'm-pop';
      var b = document.createElement('strong'); b.textContent = p.name; box.appendChild(b);
      if (p.city) { var c = document.createElement('div'); c.textContent = p.city; box.appendChild(c); }
      if (p.url) { var a = document.createElement('a'); a.href = p.url; a.textContent = ar ? 'صفحة المكان' : 'See the place'; box.appendChild(a); }
      m.bindPopup(box);
      marks.push({ m: m, ll: L.latLng(p.lat, p.lng), p: p });
      bounds.push([p.lat, p.lng]);
    });
    /* Phones (owner, 11 Dec 2026): pins that sit on top of each other join into one numbered circle; a tap zooms in,
       and when they cannot be told apart any more it lists the places. Laptops and iPads keep one pin per place. */
    var phone = window.matchMedia ? matchMedia('(max-width: 768px)') : null;
    var layer = L.layerGroup().addTo(map);
    function listPopup(items, at) {
      var box = document.createElement('div'); box.className = 'm-pop m-pop-list';
      items.forEach(function (it) {
        var row = document.createElement(it.p.url ? 'a' : 'strong');
        if (it.p.url) row.href = it.p.url;
        row.textContent = it.p.name; box.appendChild(row);
      });
      L.popup().setLatLng(at).setContent(box).openOn(map);
    }
    function draw() {
      layer.clearLayers();
      if (!phone || !phone.matches) { marks.forEach(function (k) { layer.addLayer(k.m); }); return; }
      var groups = [];
      marks.forEach(function (k) {
        var pt = map.latLngToLayerPoint(k.ll), g = null;
        for (var i = 0; i < groups.length; i++) { if (groups[i].pt.distanceTo(pt) < 28) { g = groups[i]; break; } }
        if (g) g.items.push(k); else groups.push({ pt: pt, items: [k] });
      });
      groups.forEach(function (g) {
        if (g.items.length === 1) { layer.addLayer(g.items[0].m); return; }
        var lls = g.items.map(function (k) { return k.ll; }), gb = L.latLngBounds(lls), at = gb.getCenter(), n = g.items.length;
        var cm = L.marker(at, {
          icon: L.divIcon({ className: 'm-cluster', html: '<span>' + n + '</span>', iconSize: [44, 44] }),
          title: ar ? (n + ' أماكن') : (n + ' places'), keyboard: true
        });
        cm.on('click', function () {
          var z = map.getZoom(), nz = map.getBoundsZoom(gb, false, L.point(48, 48));
          if (z >= 17 || nz <= z || gb.getNorthEast().equals(gb.getSouthWest())) listPopup(g.items, at);
          else map.fitBounds(gb, { padding: [48, 48], maxZoom: 18 });
        });
        layer.addLayer(cm);
      });
    }
    if (bounds.length === 1) map.setView(bounds[0], 13);
    else map.fitBounds(bounds, { padding: [28, 28], maxZoom: 13 });
    draw();
    map.on('zoomend', draw);
    if (phone && phone.addEventListener) phone.addEventListener('change', draw);
    el.addEventListener('click', function () { map.scrollWheelZoom.enable(); }, { once: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
