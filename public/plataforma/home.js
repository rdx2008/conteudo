(function () {
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var header = document.querySelector('[data-header]');
    var burger = document.querySelector('[data-burger]');
    var nav = document.getElementById('menu');
    var sticky = document.querySelector('[data-sticky]');
    var hero = document.querySelector('.pg-hero');

    // Barra de progresso de leitura.
    var bar = document.createElement('div');
    bar.className = 'pg-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);

    var parallax = [].slice.call(document.querySelectorAll('[data-parallax]'));
    var ticking = false;

    function frame() {
        ticking = false;
        var y = window.scrollY || 0;
        var max = document.documentElement.scrollHeight - window.innerHeight;
        bar.style.transform = 'scaleX(' + (max > 0 ? Math.min(1, y / max) : 0) + ')';
        if (header) header.classList.toggle('is-solid', y > 40);
        if (sticky && hero) sticky.classList.toggle('is-on', y > hero.offsetHeight * 0.7);

        // Parallax suave nas fotos da colagem.
        if (!reduce) {
            parallax.forEach(function (el) {
                var r = el.getBoundingClientRect();
                if (r.bottom < 0 || r.top > window.innerHeight) return;
                var p = (r.top + r.height / 2 - window.innerHeight / 2) / window.innerHeight;
                var img = el.querySelector('img');
                if (img) img.style.setProperty('--py', (p * parseFloat(el.dataset.parallax)).toFixed(1) + 'px');
            });
        }
    }
    function onScroll() {
        if (!ticking) { ticking = true; requestAnimationFrame(frame); }
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    frame();

    // Menu do celular.
    function setMenu(open) {
        if (!burger || !nav) return;
        burger.setAttribute('aria-expanded', String(open));
        nav.classList.toggle('is-open', open);
        document.body.style.overflow = open ? 'hidden' : '';
    }
    if (burger) {
        burger.addEventListener('click', function () { setMenu(burger.getAttribute('aria-expanded') !== 'true'); });
        nav.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { setMenu(false); }); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });
    }

    // Abas dos níveis de acesso.
    document.querySelectorAll('[data-tabs]').forEach(function (box) {
        var tabs = [].slice.call(box.querySelectorAll('[data-tab]'));
        var panels = [].slice.call(box.querySelectorAll('[data-panel]'));
        function show(i) {
            tabs.forEach(function (t, k) { t.setAttribute('aria-selected', String(k === i)); });
            panels.forEach(function (p, k) { p.classList.toggle('is-on', k === i); });
        }
        tabs.forEach(function (t, i) { t.addEventListener('click', function () { show(i); }); });
        show(0);
    });

    // Antes e depois.
    document.querySelectorAll('[data-switch]').forEach(function (box) {
        var btns = [].slice.call(box.querySelectorAll('[data-set]'));
        var touched = false;
        function set(state) {
            box.dataset.state = state;
            btns.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.set === state)); });
        }
        btns.forEach(function (b) { b.addEventListener('click', function () { touched = true; set(b.dataset.set); }); });
        // Ao chegar na seção, mostra o "antes" e vira para o "depois" sozinho.
        if ('IntersectionObserver' in window && !reduce) {
            set('before');
            var seen = new IntersectionObserver(function (es) {
                if (es[0].isIntersecting) {
                    seen.disconnect();
                    setTimeout(function () { if (!touched) set('after'); }, 1600);
                }
            }, { threshold: 0.5 });
            seen.observe(box);
        } else {
            set('after');
        }
    });

    // Contagem regressiva do link no celular de exemplo.
    var cd = document.querySelector('[data-countdown]');
    if (cd && !reduce) {
        var left = parseInt(cd.dataset.countdown, 10) || 1800;
        setInterval(function () {
            left = left <= 0 ? 1800 : left - 1;
            cd.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
        }, 1000);
    }

    // Revelar ao rolar (sem JS ou sem IntersectionObserver, tudo já aparece).
    var items = document.querySelectorAll('[data-reveal]');
    if (!('IntersectionObserver' in window)) {
        items.forEach(function (el) { el.classList.add('is-in'); });
        return;
    }
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-in');
                io.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    items.forEach(function (el, i) {
        el.style.transitionDelay = (i % 3) * 80 + 'ms';
        io.observe(el);
    });
})();
