// Comportamentos dos sites públicos "Luxe": cabeçalho que muda ao rolar,
// menu no celular e revelação das seções.
const header = document.querySelector('[data-lx-header]');
const onScroll = () => header?.classList.toggle('is-scrolled', window.scrollY > 60);
window.addEventListener('scroll', onScroll, { passive: true });
onScroll();

document.querySelector('[data-lx-burger]')?.addEventListener('click', () => {
    document.querySelector('[data-lx-nav]')?.classList.toggle('is-open');
});

const io = new IntersectionObserver(
    (entries) => {
        entries.forEach((e) => {
            if (e.isIntersecting) {
                e.target.classList.add('is-in');
                io.unobserve(e.target);
            }
        });
    },
    { threshold: 0.15, rootMargin: '0px 0px -40px 0px' },
);
document.querySelectorAll('.lx-reveal').forEach((el) => io.observe(el));
