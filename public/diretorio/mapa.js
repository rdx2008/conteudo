// Perto de mim. Tudo roda no navegador: a localização do cliente é usada
// só aqui (centralizar o mapa e calcular distâncias aproximadas até o
// CENTRO do bairro). Nada disso é enviado ao servidor.
//
// Para cidades grandes: a lista mostra só o que está na área do mapa,
// tem filtros e carrega de 20 em 20. Com o mapa afastado, os bairros de
// uma cidade viram um ponto só.
(function () {
    var tr = function (s) { return (window.I18N && window.I18N[s]) || s; };
    var el = document.querySelector('[data-map]');
    var raw = document.getElementById('mapa-dados');
    if (!el || !raw || !window.L) return;

    var PAGE = 20;
    var CITY_ZOOM = 10; // abaixo disso, agrupa por cidade
    var places = JSON.parse(raw.textContent || '[]');
    var form = document.querySelector('[data-filters]');
    var list = document.querySelector('[data-list]');
    var count = document.querySelector('[data-count]');
    var msg = document.querySelector('[data-msg]');
    var more = document.querySelector('[data-showmore]');
    var panel = document.querySelector('[data-panel]');
    var moreBtn = document.querySelector('[data-more]');
    var badge = document.querySelector('[data-badge]');
    var radius = document.querySelector('[data-radius]');
    var me = null, meMarker = null, shown = PAGE, layer = L.layerGroup();
    var light = document.documentElement.getAttribute('data-theme') === 'light';

    var map = L.map(el, { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 15, // sem zoom de rua: o ponto é só do bairro
        className: light ? 'mp-tiles' : 'mp-tiles mp-tiles--dark',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(map);
    layer.addTo(map);
    el.addEventListener('click', function () { map.scrollWheelZoom.enable(); }, { once: true });

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function norm(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function km(a, b) {
        var r = Math.PI / 180, dLat = (b.lat - a.lat) * r, dLng = (b.lng - a.lng) * r;
        var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return 6371 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
    }
    // Faixas arredondadas: distância exata ajudaria a descobrir endereço.
    function band(d) {
        if (d < 2) return tr('até 2 km');
        if (d < 5) return tr('até 5 km');
        if (d < 10) return tr('até 10 km');
        if (d < 50) return '~' + Math.round(d / 5) * 5 + ' km';
        return '+50 km';
    }

    function val(name) { var f = form.elements[name]; return f.type === 'checkbox' ? f.checked : f.value; }

    // Filtros que não dependem da área do mapa.
    function matches(p, x, d) {
        var q = norm(val('q').trim());
        if (q && norm(x.title + ' ' + p.name + ' ' + p.city + ' ' + x.types).indexOf(q) === -1) return false;
        if (val('now') && !x.available) return false;
        if (val('verified') && !x.verified) return false;
        if (val('rated') && !(x.ratingValue >= 4.5)) return false;
        if (val('type') && x.typeIds.indexOf(Number(val('type'))) === -1) return false;
        if (val('where') && x.locations.indexOf(val('where')) === -1) return false;
        if (val('price')) {
            var r = val('price').split('-'), min = Number(r[0]), max = r[1] === '' ? Infinity : Number(r[1]);
            if (x.priceCents == null || x.priceCents < min || x.priceCents > max) return false;
        }
        if (val('radius') && d !== null && d > Number(val('radius'))) return false;
        return true;
    }

    function rows() {
        var out = [];
        places.forEach(function (p, i) {
            var d = me ? km(me, p) : null;
            p.items.forEach(function (x) { if (matches(p, x, d)) out.push({ p: p, i: i, x: x, d: d }); });
        });
        return out;
    }

    function sortRows(rs) {
        var by = val('sort');
        var rel = function (a, b) { return (b.x.boosted - a.x.boosted) || (b.x.available - a.x.available) || (b.x.ratingValue - a.x.ratingValue); };
        rs.sort(function (a, b) {
            if (by === 'distance' && a.d !== null) return (a.d - b.d) || rel(a, b);
            if (by === 'price') return ((a.x.priceCents == null ? 1e12 : a.x.priceCents) - (b.x.priceCents == null ? 1e12 : b.x.priceCents)) || rel(a, b);
            if (by === 'rating') return (b.x.ratingValue - a.x.ratingValue) || (b.x.ratingCount - a.x.ratingCount);
            return rel(a, b);
        });
        return rs;
    }

    // Marcadores: por bairro, ou por cidade com o mapa afastado.
    function drawMarkers(all) {
        layer.clearLayers();
        var byCity = map.getZoom() < CITY_ZOOM, groups = {};
        all.forEach(function (r) {
            var k = byCity ? 'c' + r.p.cityId : 'p' + r.i;
            groups[k] = groups[k] || { lat: byCity ? r.p.cityLat : r.p.lat, lng: byCity ? r.p.cityLng : r.p.lng, name: byCity ? r.p.city : r.p.name + ' · ' + r.p.city, n: 0, now: false, city: byCity, i: r.i };
            groups[k].n++;
            groups[k].now = groups[k].now || r.x.available;
        });
        Object.keys(groups).forEach(function (k) {
            var g = groups[k];
            var size = g.n >= 100 ? 58 : g.n >= 10 ? 50 : 44;
            var icon = L.divIcon({ className: '', html: '<span class="mp-pin' + (g.now ? ' is-now' : '') + (g.city ? ' is-city' : '') + '" data-pin="' + (g.city ? '' : g.i) + '" style="width:' + size + 'px;height:' + size + 'px">' + g.n + '</span>', iconSize: [size, size], iconAnchor: [size / 2, size / 2] });
            var m = L.marker([g.lat, g.lng], { icon: icon, title: g.name + ': ' + g.n + ' ' + (g.n === 1 ? tr('profissional') : tr('profissionais')), keyboard: true });
            m.on('click', function () {
                // Cidade: aproxima. Bairro: aproxima nele e a lista mostra só quem está ali.
                map.flyTo([g.lat, g.lng], g.city ? 12 : 14, { duration: 0.6 });
            });
            layer.addLayer(m);
        });
    }

    function card(r) {
        var x = r.x;
        return '<li class="mp-item" data-place="' + r.i + '"><a href="' + esc(x.url) + '">' +
            (x.cover ? '<img src="' + esc(x.cover) + '" alt="" loading="lazy">' : '<span class="ph"></span>') +
            '<div><h3>' + esc(x.title) + (x.verified ? '<svg class="mp-ok" viewBox="0 0 20 20" width="15" height="15" aria-label="' + tr('Verificada') + '" role="img"><path d="M10 1l2.4 1.8 3-.2.9 2.9 2.4 1.8-1 2.8 1 2.8-2.4 1.8-.9 2.9-3-.2L10 19l-2.4-1.8-3 .2-.9-2.9L1.3 12.7l1-2.8-1-2.8 2.4-1.8.9-2.9 3 .2z" fill="currentColor"/></svg>' : '') + '</h3>' +
            '<p class="mp-place">' + esc(r.p.name) + ' · ' + esc(r.p.city) + '</p>' +
            (x.types ? '<p class="mp-types">' + esc(x.types) + '</p>' : '') +
            '<div class="mp-foot">' +
            (r.d !== null ? '<span class="mp-dist">' + band(r.d) + '</span>' : '') +
            (x.available ? '<span class="mp-now-tag">' + tr('Disponível agora') + '</span>' : '') +
            (x.rating ? '<span>★ ' + esc(x.rating) + '</span>' : '') +
            (x.price ? '<span class="mp-price"><small>' + tr('a partir de') + '</small>' + esc(x.price) + '</span>' : '') +
            '</div></div></a></li>';
    }

    function render(resetPage) {
        if (resetPage) shown = PAGE;
        var all = rows();
        drawMarkers(all);

        var bounds = map.getBounds();
        var inArea = val('area') ? all.filter(function (r) { return bounds.contains([r.p.lat, r.p.lng]); }) : all;
        var sorted = sortRows(inArea);
        var page = sorted.slice(0, shown);

        count.innerHTML = '<b>' + sorted.length + '</b> ' + (sorted.length === 1 ? tr('profissional') : tr('profissionais')) +
            (val('area') ? ' ' + tr('nesta área do mapa') : '') + (all.length !== sorted.length ? ' · ' + all.length + ' ' + tr('com estes filtros') : '');
        list.innerHTML = page.map(card).join('') || '<li class="mp-msg">' + (val('area') ? tr('Ninguém com estes filtros nesta área. Afaste o mapa ou desmarque “Só o que aparece no mapa”.') : tr('Ninguém com estes filtros. Tente limpar alguns filtros.')) + '</li>';
        more.hidden = sorted.length <= shown;
        more.textContent = tr('Mostrar mais') + ' (' + (sorted.length - shown) + ')';

        list.querySelectorAll('.mp-item').forEach(function (li) {
            var i = li.getAttribute('data-place');
            var hl = function (on) { var pin = el.querySelector('.mp-pin[data-pin="' + i + '"]'); if (pin) pin.classList.toggle('is-hl', on); };
            li.addEventListener('mouseenter', function () { hl(true); });
            li.addEventListener('mouseleave', function () { hl(false); });
            li.addEventListener('focusin', function () { hl(true); });
            li.addEventListener('focusout', function () { hl(false); });
        });

        var active = ['type', 'price', 'where', 'radius'].filter(function (n) { return val(n); }).length;
        badge.hidden = active === 0;
        badge.textContent = active;
    }

    function say(text) { msg.textContent = text; msg.hidden = !text; }

    map.fitBounds(L.latLngBounds(places.map(function (p) { return [p.lat, p.lng]; })).pad(0.3), { maxZoom: 13 });

    var t = null;
    map.on('moveend zoomend', function () { clearTimeout(t); t = setTimeout(function () { render(true); }, 120); });
    form.addEventListener('input', function () { render(true); });
    form.addEventListener('change', function () { render(true); });
    more.addEventListener('click', function () { shown += PAGE; render(false); });
    moreBtn.addEventListener('click', function () {
        var open = panel.hidden;
        panel.hidden = !open;
        moreBtn.setAttribute('aria-expanded', String(open));
    });
    document.querySelector('[data-clear]').addEventListener('click', function () {
        ['type', 'price', 'where', 'radius'].forEach(function (n) { form.elements[n].value = ''; });
        ['now', 'verified', 'rated'].forEach(function (n) { form.elements[n].checked = false; });
        form.elements.q.value = '';
        render(true);
    });

    // Distância e "Mais perto" só fazem sentido com a localização.
    radius.disabled = true;
    radius.title = tr('Use a sua localização para filtrar por distância');
    form.elements.sort.querySelector('[value="distance"]').disabled = true;

    var btn = document.querySelector('[data-locate]');
    btn.addEventListener('click', function () {
        if (!navigator.geolocation) { say(tr('Seu navegador não informa a localização. Navegue pelo mapa ou use a busca.')); return; }
        btn.setAttribute('aria-busy', 'true');
        navigator.geolocation.getCurrentPosition(function (pos) {
            btn.removeAttribute('aria-busy');
            me = { lat: pos.coords.latitude, lng: pos.coords.longitude };
            if (meMarker) meMarker.remove();
            meMarker = L.marker([me.lat, me.lng], { icon: L.divIcon({ className: '', html: '<span class="mp-me"></span>', iconSize: [18, 18], iconAnchor: [9, 9] }), title: tr('Você está aqui'), interactive: false }).addTo(map);
            radius.disabled = false;
            radius.title = '';
            form.elements.sort.querySelector('[value="distance"]').disabled = false;
            form.elements.sort.value = 'distance';
            say('');
            map.setView([me.lat, me.lng], 12);
            render(true);
        }, function () {
            btn.removeAttribute('aria-busy');
            say(tr('Não foi possível usar a sua localização. Você pode permitir nas configurações do navegador, navegar pelo mapa ou buscar pelo bairro.'));
        }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 });
    });

    render(true);
})();
