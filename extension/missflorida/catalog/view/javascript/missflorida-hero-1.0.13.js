(() => {
  function init() {
    const hero = document.querySelector('.mf-hero');
    if (!hero) return;
    const copy = hero.querySelector('.mf-hero-copy');
    let frame;
    function measure() {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        const top = hero.getBoundingClientRect().top + window.scrollY;
        const viewport = window.visualViewport ? window.visualViewport.height : window.innerHeight;
        const mobile = window.matchMedia('(max-width: 767px)').matches;
        const minimum = copy ? Math.ceil(copy.scrollHeight) + (mobile ? 120 : 0) : 240;
        hero.style.setProperty('--mf-hero-height', Math.max(minimum, Math.floor(viewport - top)) + 'px');
      });
    }
    window.addEventListener('resize', measure);
    if (window.visualViewport) window.visualViewport.addEventListener('resize', measure);
    if (window.ResizeObserver) {
      const observer = new ResizeObserver(measure);
      document.querySelectorAll('.mf-topbar, .mf-header, .mf-nav').forEach(el => observer.observe(el));
      if (copy) observer.observe(copy);
    }
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(measure);
    measure();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
