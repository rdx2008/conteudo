(function () {
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function all(root, q) { return [].slice.call(root.querySelectorAll(q)); }

    // Troca automática (abertura e situações). Para quando a pessoa pausa, passa o
    // mouse, foca algo dentro, sai da tela ou pediu menos movimento no aparelho.
    all(document, '[data-rotate]').forEach(function (box) {
        var buttons = all(box, '[data-go]');
        var pause = box.querySelector('[data-pause]');
        var n = buttons.length;
        var groups = [];
        all(box, '[data-item]').forEach(function (el) {
            var g = groups.filter(function (x) { return x.parent === el.parentNode; })[0];
            if (!g) { g = { parent: el.parentNode, items: [] }; groups.push(g); }
            g.items.push(el);
        });
        var now = 0, paused = reduce, hover = false, focus = false, seen = false;

        function place(items) {
            var step = Math.min(window.innerWidth * 0.14, 165);
            items.forEach(function (el, k) {
                var o = (k - now + n) % n;
                if (o > n / 2) o -= n;
                var a = Math.abs(o), s = o < 0 ? -1 : 1;
                el.style.transform = o ? 'translateX(' + s * (step * 1.05 + a * step) + 'px) translateZ(' + -a * 140 + 'px) rotateY(' + -s * 44 + 'deg)' : 'none';
                el.style.zIndex = 10 - a;
                el.style.opacity = a > 2 ? 0 : 1;
                el.style.pointerEvents = a > 2 ? 'none' : '';
                el.style.filter = a ? 'brightness(' + (1 - a * 0.02) + ')' : '';
            });
        }
        function show(i) {
            now = (i + n) % n;
            groups.forEach(function (g) {
                g.items.forEach(function (el, k) { el.classList.toggle('is-on', k === now); });
            });
            buttons.forEach(function (b, k) {
                if (k === now) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
            });
            if (box.hasAttribute('data-stage')) place(groups[0].items);
            var d = groups[0].items[now].dataset;
            if (d.sky) { box.style.setProperty('--sky', d.sky); box.style.setProperty('--t', d.min); }
        }
        function setPaused(v) {
            paused = v;
            pause.setAttribute('aria-pressed', String(v));
            pause.setAttribute('aria-label', v ? 'Retomar a troca automática' : 'Pausar a troca automática');
        }

        buttons.forEach(function (b, i) { b.addEventListener('click', function () { setPaused(true); show(i); }); });
        pause.addEventListener('click', function () { setPaused(!paused); });

        var stage = box.querySelector('.ps-stage, .hs-art');
        stage.addEventListener('pointerenter', function (e) { hover = e.pointerType === 'mouse'; });
        stage.addEventListener('pointerleave', function () { hover = false; });
        box.addEventListener('focusin', function (e) { focus = e.target !== pause && e.target.matches(':focus-visible'); });
        box.addEventListener('focusout', function () { focus = false; });

        if (box.hasAttribute('data-stage')) {
            groups[0].items.forEach(function (el, i) { el.addEventListener('click', function () { if (i !== now) { setPaused(true); show(i); } }); });
            window.addEventListener('resize', function () { place(groups[0].items); });
        }
        // Arrastar para o lado no celular.
        var x0 = null;
        stage.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
        stage.addEventListener('touchend', function (e) {
            var dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 45) { setPaused(true); show(now + (dx < 0 ? 1 : -1)); }
        }, { passive: true });

        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (es) { seen = es[es.length - 1].isIntersecting; }, { threshold: 0.15 }).observe(stage);
        }
        setPaused(paused);
        show(0);
        setInterval(function () {
            if (!paused && !hover && !focus && seen && !document.hidden) show(now + 1);
        }, parseInt(box.dataset.rotate, 10));
    });

    // Cortinas das soluções: abre ao passar o mouse (desktop), tocar ou usar o teclado.
    all(document, '[data-curtains]').forEach(function (box) {
        var panels = all(box, '.cx-p');
        var wide = window.matchMedia('(min-width: 901px)');
        function open(p) {
            panels.forEach(function (el) {
                var on = el === p;
                el.classList.toggle('is-on', on);
                el.querySelector('button').setAttribute('aria-expanded', String(on));
            });
        }
        panels.forEach(function (p) {
            var timer;
            p.querySelector('button').addEventListener('click', function () {
                open(!wide.matches && p.classList.contains('is-on') ? null : p);
            });
            p.addEventListener('pointerenter', function (e) {
                if (e.pointerType === 'mouse' && wide.matches) timer = setTimeout(function () { open(p); }, 120);
            });
            p.addEventListener('pointerleave', function () { clearTimeout(timer); });
        });
    });

    // Constelação: acende a linha do cartão sob o mouse.
    all(document, '[data-why]').forEach(function (box) {
        var lines = all(box, '.ws-lines path');
        all(box, '.ws-it').forEach(function (it, i) {
            it.addEventListener('pointerenter', function () { lines[i].classList.add('is-on'); });
            it.addEventListener('pointerleave', function () { lines[i].classList.remove('is-on'); });
        });
    });
})();
