/**
 * Swaps the product safety block when a customer picks a variation. The
 * server sends the block of each variation that differs from the product in
 * the variation data; picking none brings the product block back.
 */
import './storefront.scss';

const originals = new WeakMap();

const blocksOf = (form) => {
    const id = form?.dataset?.product_id;

    return id
        ? document.querySelectorAll(`[data-fluko-gpsr][data-product="${id}"]`)
        : [];
};

const restore = (block) => {
    if (!originals.has(block)) {
        return;
    }

    const original = originals.get(block);
    block.innerHTML = original.html;
    block.hidden = original.hidden;
};

const apply = (block, html) => {
    if (!originals.has(block)) {
        originals.set(block, {
            html: block.innerHTML,
            hidden: block.hidden,
        });
    }

    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const fresh = template.content.querySelector('[data-fluko-gpsr]');

    if (!fresh) {
        return;
    }

    block.innerHTML = fresh.innerHTML;
    block.hidden = fresh.hidden;
};

const onFound = (event, variation) => {
    blocksOf(event.currentTarget).forEach((block) => {
        if (variation && typeof variation.fluko_gpsr === 'string') {
            apply(block, variation.fluko_gpsr);
        } else {
            restore(block);
        }
    });
};

const onReset = (event) => {
    blocksOf(event.currentTarget).forEach(restore);
};

const $ = window.jQuery;

if ($) {
    $(document.body)
        .on('found_variation', '.variations_form', onFound)
        .on('reset_data', '.variations_form', onReset);
}
