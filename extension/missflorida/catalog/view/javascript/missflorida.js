/* Native OpenCart handles checkout, product options and AJAX cart requests. */
(function ($) {
  'use strict';
  var returnFocus = null;
  function cart(open) {
    var panel = document.getElementById('mf-cart-panel');
    if (!panel) return;
    if (open) returnFocus = document.activeElement;
    panel.hidden = !open;
    document.body.classList.toggle('mf-cart-open', open);
    $('.mf-cart-toggle').attr('aria-expanded', String(open));
    if (open) panel.querySelector('.mf-cart-close').focus();
    else if (returnFocus && returnFocus.isConnected) returnFocus.focus();
  }
  $(document).on('click', '.mf-cart-toggle', function () { cart(!document.body.classList.contains('mf-cart-open')); });
  $(document).on('click', '.mf-cart-close, .mf-cart-overlay', function () { cart(false); });
  $(document).on('click', '.mf-menu-toggle', function () {
    var open = $('#mf-menu').toggleClass('is-open').hasClass('is-open');
    $(this).attr('aria-expanded', String(open)).attr('aria-label', open ? 'Fechar menu' : 'Abrir menu');
  });
  $(document).on('click', '.mf-submenu-toggle', function () {
    var open = $(this).parent().toggleClass('is-open').hasClass('is-open');
    $(this).attr('aria-expanded', String(open));
  });
  $(document).on('keydown', function (event) {
    if (event.key === 'Escape') { cart(false); $('#mf-menu').removeClass('is-open'); $('.mf-menu-toggle').attr('aria-expanded', 'false'); }
    if (event.key !== 'Tab' || !document.body.classList.contains('mf-cart-open')) return;
    var items = $('#mf-cart-panel').find('a[href], button:not(:disabled), input:not([type=hidden]), select').filter(':visible').toArray();
    if (!items.length) return;
    var first = items[0], last = items[items.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  });
  var root = document.getElementById('cart');
  if (root) new MutationObserver(function () {
    if (document.body.classList.contains('mf-cart-open')) {
      var panel = document.getElementById('mf-cart-panel');
      if (panel) { panel.hidden = false; $('.mf-cart-toggle').attr('aria-expanded', 'true'); }
    }
  }).observe(root, {childList:true});
  $(document).ajaxSuccess(function (event, xhr, settings, data) {
    if (data && typeof data === 'object' && data.success && settings.url && (settings.url.indexOf('checkout/cart.add') !== -1 || settings.url.indexOf('checkout%2Fcart.add') !== -1)) cart(true);
  });
  document.querySelectorAll('.mf-video-grid video').forEach(function (video) {
    video.addEventListener('play', function () {
      document.querySelectorAll('.mf-video-grid video').forEach(function (other) { if (video !== other) other.pause(); });
    });
  });
})(jQuery);
