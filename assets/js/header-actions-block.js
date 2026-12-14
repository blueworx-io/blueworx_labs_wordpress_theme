/**
 * The header buttons block in the block editor.
 *
 * The block is drawn on the server (Sign in or My account, from the shop), so
 * the editor only needs to know it exists and show a placeholder where it sits.
 * Registered here so every WordPress version the theme supports lists it as a
 * known block, rather than an unsupported one that might be removed by mistake.
 */
(function (wp) {
  if (!wp || !wp.blocks || !wp.element) {
    return;
  }

  var el = wp.element.createElement;
  var __ = wp.i18n.__;

  wp.blocks.registerBlockType('blueworx/header-actions', {
    apiVersion: 3,
    title: __('Header buttons', 'blueworx-labs-wordpress'),
    description: __('Sign in or My account, from the shop.', 'blueworx-labs-wordpress'),
    category: 'widgets',
    supports: { html: false },
    edit: function () {
      var props = wp.blockEditor && wp.blockEditor.useBlockProps ? wp.blockEditor.useBlockProps() : {};
      return el(
        'div',
        props,
        __('Header buttons: Sign in or My account, shown on a site with a shop.', 'blueworx-labs-wordpress')
      );
    },
    save: function () {
      return null;
    },
  });
})(window.wp);
