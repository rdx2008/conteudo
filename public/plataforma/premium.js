// Site da profissional (modelo premium): progresso de leitura, parallax
// leve na foto do "Sobre" e brilho que segue o mouse nos cartões.
(function () {
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var bar = document.createElement('div');
    bar.className = 'px-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);

    var arches = [].slice.call(document.querySelectorAll('[data-px-parallax]'));
    var ticking = false;

    function frame() {
        ticking = false;
        var max = document.documentElement.scrollHeight - window.innerHeight;
        bar.style.transform = 'scaleX(' + (max > 0 ? Math.min(1, window.scrollY / max) : 0) + ')';
        if (reduce) return;
        arches.forEach(function (el) {
            var r = el.getBoundingClientRect();
            if (r.bottom < 0 || r.top > window.innerHeight) return;
            var p = (r.top + r.height / 2 - window.innerHeight / 2) / window.innerHeight;
            el.style.setProperty('--py', (p * -26).toFixed(1) + 'px');
        });
    }
    window.addEventListener('scroll', function () {
        if (!ticking) { ticking = true; requestAnimationFrame(frame); }
    }, { passive: true });
    frame();

    document.querySelectorAll('.px-svc, .px-pack').forEach(function (card) {
        card.addEventListener('pointermove', function (e) {
            var r = card.getBoundingClientRect();
            card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
            card.style.setProperty('--my', (e.clientY - r.top) + 'px');
        });
    });

    // Galeria: carrossel 3D (troca sozinho, pausa no mouse, arrasta no
    // celular) e tela cheia com setas, deslizar e Esc.
    var gal = document.querySelector('[data-px-gal]');
    if (gal) {
        var items = [].slice.call(gal.querySelectorAll('[data-gal-item]'));
        var N = items.length, cur = 0, timer = null;
        var pad = function (n) { return String(n).padStart(2, '0'); };
        var fill = gal.querySelector('[data-gal-fill]');
        var lb = document.querySelector('[data-gal-lb]');
        var lbImg = lb && lb.querySelector('[data-gal-lb-img]');
        var lbI = 0, lastFocus = null;

        var go = function (i) {
            cur = (i + N) % N;
            items.forEach(function (el, k) {
                var o = k - cur;
                if (o > N / 2) o -= N;
                if (o < -N / 2) o += N;
                var a = Math.abs(o);
                el.style.setProperty('--o', Math.max(-2, Math.min(2, o)));
                el.style.setProperty('--a', Math.min(a, 2));
                el.classList.toggle('is-off', a > 2);
                el.classList.toggle('is-on', a === 0);
                el.setAttribute('aria-hidden', String(a !== 0));
                el.tabIndex = a === 0 ? 0 : -1;
            });
            gal.querySelector('[data-gal-i]').textContent = pad(cur + 1);
            fill.style.width = ((cur + 1) / N * 100) + '%';
        };
        var auto = function () {
            clearInterval(timer);
            if (!reduce) timer = setInterval(function () { go(cur + 1); }, 4000);
        };

        var lbShow = function (i) {
            lbI = (i + N) % N;
            lbImg.src = items[lbI].querySelector('img').src;
            lb.querySelector('[data-gal-lb-i]').textContent = lbI + 1;
        };
        var lbOpen = function (i) {
            lastFocus = document.activeElement;
            clearInterval(timer);
            lb.hidden = false;
            lbShow(i);
            requestAnimationFrame(function () { lb.classList.add('is-open'); });
            document.body.style.overflow = 'hidden';
            lb.querySelector('[data-gal-lb-x]').focus();
        };
        var lbClose = function () {
            lb.classList.remove('is-open');
            document.body.style.overflow = '';
            setTimeout(function () { lb.hidden = true; }, 300);
            if (lastFocus) lastFocus.focus();
            auto();
        };

        items.forEach(function (el, i) {
            el.addEventListener('click', function () { i === cur ? lbOpen(i) : (go(i), auto()); });
            el.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); lbOpen(i); }
            });
        });
        gal.querySelector('[data-gal-prev]').addEventListener('click', function () { go(cur - 1); auto(); });
        gal.querySelector('[data-gal-next]').addEventListener('click', function () { go(cur + 1); auto(); });
        var stage = gal.querySelector('[data-gal-stage]');
        stage.addEventListener('mouseenter', function () { clearInterval(timer); });
        stage.addEventListener('mouseleave', auto);
        var x0 = null;
        stage.addEventListener('pointerdown', function (e) { x0 = e.clientX; });
        window.addEventListener('pointerup', function (e) {
            if (x0 === null) return;
            var d = e.clientX - x0;
            x0 = null;
            if (Math.abs(d) > 40) { go(cur + (d < 0 ? 1 : -1)); auto(); }
        });

        lb.querySelector('[data-gal-lb-prev]').addEventListener('click', function () { lbShow(lbI - 1); });
        lb.querySelector('[data-gal-lb-next]').addEventListener('click', function () { lbShow(lbI + 1); });
        lb.querySelector('[data-gal-lb-x]').addEventListener('click', lbClose);
        lb.addEventListener('click', function (e) { if (e.target === lb) lbClose(); });
        document.addEventListener('keydown', function (e) {
            if (lb.hidden) return;
            if (e.key === 'Escape') lbClose();
            if (e.key === 'ArrowLeft') lbShow(lbI - 1);
            if (e.key === 'ArrowRight') lbShow(lbI + 1);
        });
        var sx = 0;
        lb.addEventListener('touchstart', function (e) { sx = e.touches[0].clientX; }, { passive: true });
        lb.addEventListener('touchend', function (e) {
            var d = e.changedTouches[0].clientX - sx;
            if (Math.abs(d) > 50) lbShow(lbI + (d < 0 ? 1 : -1));
        });

        // Só gira enquanto a seção está na tela.
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (es) {
                es[0].isIntersecting ? auto() : clearInterval(timer);
            }, { threshold: 0.2 }).observe(gal);
        } else {
            auto();
        }
        go(0);
    }
})();
