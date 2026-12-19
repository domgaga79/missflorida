/* Keep theme interaction labels in the selected English language. */
(function ($) {
  'use strict';
  if (!/^en(?:-|$)/i.test(document.documentElement.lang)) return;
  $(document).on('click.mfEnglish', '.mf-menu-toggle', function () {
    $(this).attr('aria-label', $(this).attr('aria-expanded') === 'true' ? 'Close menu' : 'Open menu');
  });
  $(document).on('keydown.mfEnglish', function (event) {
    if (event.key === 'Escape') $('.mf-menu-toggle').attr('aria-label', 'Open menu');
  });
})(jQuery);
