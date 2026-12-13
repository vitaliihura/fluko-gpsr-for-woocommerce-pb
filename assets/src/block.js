/**
 * Editor side of the Product safety block. The block renders on the server
 * from the product of the page, so the editor shows a placeholder with the
 * parts the visitor will see.
 *
 * WordPress packages come from the wp global the editor already loads, which
 * keeps them out of the bundle and out of package.json.
 */
const { registerBlockType } = window.wp.blocks;
const { useBlockProps, InspectorControls } = window.wp.blockEditor;
const { PanelBody, ToggleControl } = window.wp.components;
const { createElement: el, Fragment } = window.wp.element;
const { __ } = window.wp.i18n;

const parts = () => [
    __('Manufacturer', 'fluko-gpsr-for-woocommerce'),
    __('EU responsible person', 'fluko-gpsr-for-woocommerce'),
    __('Type or model, GTIN', 'fluko-gpsr-for-woocommerce'),
    __('Warnings and safety information', 'fluko-gpsr-for-woocommerce'),
];

const Edit = ({ attributes, setAttributes }) => {
    const blockProps = useBlockProps({
        className: 'fluko-gpsr-block-placeholder',
    });

    return el(
        Fragment,
        null,
        el(
            InspectorControls,
            null,
            el(
                PanelBody,
                { title: __('Display', 'fluko-gpsr-for-woocommerce') },
                el(ToggleControl, {
                    label: __('Show the heading', 'fluko-gpsr-for-woocommerce'),
                    checked: attributes.showTitle,
                    onChange: (value) => setAttributes({ showTitle: value }),
                    __nextHasNoMarginBottom: true,
                })
            )
        ),
        el(
            'section',
            blockProps,
            attributes.showTitle
                ? el(
                      'h2',
                      null,
                      __('Product safety', 'fluko-gpsr-for-woocommerce')
                  )
                : null,
            el(
                'p',
                null,
                __(
                    'The product page shows the data of its product here.',
                    'fluko-gpsr-for-woocommerce'
                )
            ),
            el(
                'ul',
                null,
                parts().map((part) => el('li', { key: part }, part))
            )
        )
    );
};

registerBlockType('fluko-gpsr/product-safety', {
    edit: Edit,
    save: () => null,
});
