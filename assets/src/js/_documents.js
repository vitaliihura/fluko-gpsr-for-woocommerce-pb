/**
 * Safety documents picker: attachment IDs in a hidden input, a list of
 * links and the media library to add more. Variations load later through
 * AJAX, so the clicks are handled on the document.
 */
const i18n = window.flukoGpsrProduct || window.flukoGpsrSeller || {};

function ids(box) {
    const input = box.querySelector('[data-fluko-gpsr-documents-value]');

    return input.value ? input.value.split(',').filter(Boolean) : [];
}

function store(box, list) {
    const input = box.querySelector('[data-fluko-gpsr-documents-value]');

    input.value = list.join(',');
    // WooCommerce marks a variation as changed on input events of its fields.
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

function addItem(box, attachment) {
    const item = document.createElement('li');
    const link = document.createElement('a');
    const remove = document.createElement('button');

    item.dataset.id = String(attachment.id);
    link.href = attachment.url;
    link.target = '_blank';
    link.textContent = attachment.title || attachment.filename;
    remove.type = 'button';
    remove.className = 'button-link fluko-gpsr-documents__remove';
    remove.setAttribute('data-fluko-gpsr-documents-remove', '');
    remove.textContent = i18n.remove || 'Remove';
    item.append(link, ' ', remove);
    box.querySelector('[data-fluko-gpsr-documents-list]').append(item);
}

function open(box) {
    if (!window.wp || !window.wp.media) {
        return;
    }

    const frame = window.wp.media({
        title: i18n.title,
        button: { text: i18n.button },
        multiple: true,
    });

    frame.on('select', () => {
        const list = ids(box);

        frame
            .state()
            .get('selection')
            .toJSON()
            .forEach((attachment) => {
                if (!list.includes(String(attachment.id))) {
                    list.push(String(attachment.id));
                    addItem(box, attachment);
                }
            });

        store(box, list);
    });

    frame.open();
}

document.addEventListener('click', (event) => {
    const add = event.target.closest('[data-fluko-gpsr-documents-add]');

    if (add) {
        event.preventDefault();
        open(add.closest('[data-fluko-gpsr-documents]'));

        return;
    }

    const remove = event.target.closest('[data-fluko-gpsr-documents-remove]');

    if (remove) {
        event.preventDefault();

        const box = remove.closest('[data-fluko-gpsr-documents]');
        const item = remove.closest('li');

        store(
            box,
            ids(box).filter((id) => id !== item.dataset.id)
        );
        item.remove();
    }
});
