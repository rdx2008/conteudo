var tr = function (s) { return (window.I18N && window.I18N[s]) || s; };

(function () {
    // Tema claro/escuro: lembra a escolha neste aparelho.
    var botao = document.querySelector('[data-theme-toggle]');
    if (!botao) return;
    botao.addEventListener('click', function () {
        var root = document.documentElement;
        var claro = root.getAttribute('data-theme') !== 'light';
        if (claro) root.setAttribute('data-theme', 'light'); else root.removeAttribute('data-theme');
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.setAttribute('content', claro ? '#ffffff' : '#0a0a0a');
        try { localStorage.setItem('diretorio_tema', claro ? 'light' : 'dark'); } catch (e) {}
    });
})();

(function () {
    // Menu mobile
    var menuBtn = document.querySelector('.menu-btn');
    var menu = document.getElementById('menu-mobile');
    if (menuBtn && menu) {
        menuBtn.addEventListener('click', function () {
            var open = menuBtn.getAttribute('aria-expanded') === 'true';
            menuBtn.setAttribute('aria-expanded', String(!open));
            menu.hidden = open;
        });
    }

    // Abas (com navegação por setas)
    var tabs = Array.prototype.slice.call(document.querySelectorAll('[role="tab"]'));
    function selectTab(tab, focus) {
        tabs.forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', String(on));
            t.tabIndex = on ? 0 : -1;
            document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
        });
        if (focus) tab.focus();
    }
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { selectTab(tab); });
        tab.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight') selectTab(tabs[(i + 1) % tabs.length], true);
            if (e.key === 'ArrowLeft') selectTab(tabs[(i - 1 + tabs.length) % tabs.length], true);
        });
    });
    // Link "avaliações" abre a aba correspondente
    var rating = document.querySelector('.rating');
    var tabAval = document.getElementById('tab-aval');
    if (rating && tabAval) {
        rating.addEventListener('click', function (e) {
            e.preventDefault();
            selectTab(tabAval);
            tabAval.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    // Lightbox com as fotos reais (window.DIR_FOTOS)
    var lb = document.querySelector('.lightbox');
    var fotos = window.DIR_FOTOS || [];
    var total = Math.max(1, fotos.length);
    var atual = 1;
    var ultimoFoco = null;
    function mostrar(n) {
        atual = ((n - 1 + total) % total) + 1;
        lb.querySelector('.lightbox__count').textContent = atual + ' / ' + total;
        var stage = lb.querySelector('.lightbox__stage');
        var img = stage.querySelector('img');
        if (fotos.length) {
            if (!img) { img = document.createElement('img'); img.alt = ''; stage.insertBefore(img, stage.firstChild); }
            img.src = fotos[atual - 1];
        }
    }
    function abrir(n) {
        ultimoFoco = document.activeElement;
        mostrar(n);
        lb.hidden = false;
        document.body.style.overflow = 'hidden';
        lb.querySelector('.lightbox__close').focus();
    }
    function fechar() {
        lb.hidden = true;
        document.body.style.overflow = '';
        if (ultimoFoco) ultimoFoco.focus();
    }
    if (lb && fotos.length) {
        document.querySelectorAll('.ph[data-index]').forEach(function (el) {
            el.addEventListener('click', function () { abrir(parseInt(el.dataset.index, 10)); });
        });
        lb.querySelector('.lightbox__close').addEventListener('click', fechar);
        lb.querySelector('.lightbox__prev').addEventListener('click', function () { mostrar(atual - 1); });
        lb.querySelector('.lightbox__next').addEventListener('click', function () { mostrar(atual + 1); });
        lb.addEventListener('click', function (e) { if (e.target === lb) fechar(); });
        document.addEventListener('keydown', function (e) {
            if (lb.hidden) return;
            if (e.key === 'Escape') fechar();
            if (e.key === 'ArrowRight') mostrar(atual + 1);
            if (e.key === 'ArrowLeft') mostrar(atual - 1);
        });
    }

    // Salvos: ficam no próprio aparelho (sem conta no diretório).
    var KEY = 'diretorio_salvos';
    function salvos() {
        try { return JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { return []; }
    }
    function alternar(slug) {
        var lista = salvos();
        var i = lista.indexOf(slug);
        if (i === -1) lista.push(slug); else lista.splice(i, 1);
        try { localStorage.setItem(KEY, JSON.stringify(lista)); } catch (e) {}
        return i === -1;
    }
    var inicial = salvos();
    document.querySelectorAll('[data-fav]').forEach(function (b) {
        var slug = b.getAttribute('data-fav');
        var on = inicial.indexOf(slug) !== -1;
        b.setAttribute('aria-pressed', String(on));
        if (b.hasAttribute('data-fav-label')) b.textContent = on ? tr('Salvo') : tr('Salvar');
        b.addEventListener('click', function (e) {
            e.preventDefault();
            var agora = alternar(slug);
            b.setAttribute('aria-pressed', String(agora));
            if (b.hasAttribute('data-fav-label')) b.textContent = agora ? tr('Salvo') : tr('Salvar');
        });
    });

    // Compartilhar
    var share = document.querySelector('[data-share]');
    if (share) {
        share.addEventListener('click', function () {
            if (navigator.share) {
                navigator.share({ title: document.title, url: location.href }).catch(function () {});
            } else if (navigator.clipboard) {
                navigator.clipboard.writeText(location.href).then(function () {
                    share.textContent = tr('Link copiado');
                    setTimeout(function () { share.textContent = tr('Compartilhar'); }, 2000);
                });
            }
        });
    }
})();

// ===== Listagem =====
(function () {
    var form = document.getElementById('filtros');
    if (!form) return;

    // Ordenar aplica na hora, mantendo os filtros escolhidos.
    var ordem = document.querySelector('[data-sort]');
    if (ordem) {
        ordem.addEventListener('change', function () {
            form.querySelector('input[name="ordem"]').value = ordem.value;
            form.submit();
        });
    }

    // Gaveta de filtros (em todas as telas)
    var abrir = document.querySelector('.filter-open');
    var fundo = document.querySelector('.filters-backdrop');
    if (!abrir) return;
    function set(open) {
        form.classList.toggle('is-open', open);
        form.setAttribute('aria-hidden', String(!open));
        abrir.setAttribute('aria-expanded', String(open));
        fundo.hidden = !open;
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) form.querySelector('.filters__close').focus(); else abrir.focus();
    }
    abrir.addEventListener('click', function () { set(true); });
    form.querySelector('.filters__close').addEventListener('click', function () { set(false); });
    fundo.addEventListener('click', function () { set(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && form.classList.contains('is-open')) set(false); });
})();

/* Busca de cidade com sugestões enquanto digita (topo, menu e home). Enter
   sem escolher segue para /buscar, que acha a cidade mais próxima. */
(function () {
    var inputs = document.querySelectorAll('[data-city-suggest]');
    if (!inputs.length) return;
    var endpoint = '/cidades';
    var seq = 0;

    inputs.forEach(function (input, n) {
        var form = input.form;
        var list = document.createElement('ul');
        var id = 'cidades-' + n;
        var items = [];
        var active = -1;
        var timer;

        list.id = id;
        list.className = 'suggest';
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        form.appendChild(list);
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', id);
        input.setAttribute('aria-expanded', 'false');

        function close() {
            list.hidden = true;
            active = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }

        function highlight(i) {
            active = i;
            list.querySelectorAll('[role="option"]').forEach(function (li, k) {
                li.setAttribute('aria-selected', k === i ? 'true' : 'false');
            });
            if (i >= 0) input.setAttribute('aria-activedescendant', id + '-' + i);
        }

        function render(data) {
            items = data;
            list.innerHTML = '';
            if (!data.length) {
                var empty = document.createElement('li');
                empty.className = 'suggest__empty';
                empty.textContent = tr('Nenhuma cidade com anúncios');
                list.appendChild(empty);
            }
            data.forEach(function (c, i) {
                var li = document.createElement('li');
                li.id = id + '-' + i;
                li.setAttribute('role', 'option');
                li.setAttribute('aria-selected', 'false');
                var name = document.createElement('span');
                name.textContent = c.name + ' · ' + c.state;
                var total = document.createElement('small');
                total.textContent = c.total + ' ' + (c.total === 1 ? tr('anúncio') : tr('anúncios'));
                li.appendChild(name);
                li.appendChild(total);
                li.addEventListener('mousedown', function (e) { e.preventDefault(); window.location.href = c.url; });
                list.appendChild(li);
            });
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            active = -1;
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            var q = input.value.trim();
            if (q.length < 2) { close(); return; }
            timer = setTimeout(function () {
                var mine = ++seq;
                fetch(endpoint + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : []; })
                    .then(function (data) { if (mine === seq && input.value.trim().length >= 2) render(data); })
                    .catch(function () {});
            }, 180);
        });

        input.addEventListener('keydown', function (e) {
            if (list.hidden || !items.length) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); highlight((active + 1) % items.length); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(active <= 0 ? items.length - 1 : active - 1); }
            else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); window.location.href = items[active].url; }
            else if (e.key === 'Escape') { close(); }
        });

        input.addEventListener('blur', function () { setTimeout(close, 120); });
    });
})();
