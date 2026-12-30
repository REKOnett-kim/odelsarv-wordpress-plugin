/* Odelsarv-blokken. Ingen byggesteg: bruker WordPress sine egne skript. */
(function (wp) {
  var el = wp.element.createElement;
  var __ = wp.i18n.__;
  var InspectorControls = wp.blockEditor.InspectorControls;
  var useBlockProps = wp.blockEditor.useBlockProps;
  var PanelBody = wp.components.PanelBody;
  var TextControl = wp.components.TextControl;
  var RangeControl = wp.components.RangeControl;
  var ServerSideRender = wp.serverSideRender;

  wp.blocks.registerBlockType('odelsarv/varer', {
    edit: function (props) {
      var a = props.attributes;
      var set = function (key) { return function (v) { var o = {}; o[key] = v; props.setAttributes(o); }; };
      return el('div', useBlockProps(),
        el(InspectorControls, null,
          el(PanelBody, { title: __('Odelsarv', 'odelsarv'), initialOpen: true },
            el(TextControl, { label: __('Lenke til utsalget', 'odelsarv'), help: __('Fra Odelsarv-appen: Kopier til nettsiden. Tomt bruker utsalget i innstillingene.', 'odelsarv'), value: a.outlet, onChange: set('outlet') }),
            el(TextControl, { label: __('Eller lenke til én vare', 'odelsarv'), value: a.product, onChange: set('product') }),
            el(TextControl, { label: __('Bare én kategori (valgfritt)', 'odelsarv'), help: __('For eksempel gronnsaker', 'odelsarv'), value: a.category, onChange: set('category') }),
            el(RangeControl, { label: __('Antall varer', 'odelsarv'), min: 1, max: 100, value: a.limit, onChange: set('limit') }),
            el(TextControl, { label: __('Tekst på knappen (valgfritt)', 'odelsarv'), value: a.button, onChange: set('button') })
          )
        ),
        el(ServerSideRender, { block: 'odelsarv/varer', attributes: a })
      );
    },
    save: function () { return null; }
  });
})(window.wp);
