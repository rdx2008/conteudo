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
})();
