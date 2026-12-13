/**
 * Plugin page behaviour. Plain DOM, no dependencies: every part looks for
 * its own data attribute and does nothing when it is absent.
 */
import './admin.scss';

const i18n = window.flukoGpsrAdmin || {};

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('.fluko-admin__notices-toggle');

    if (toggle) {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        const panel = document.getElementById(
            toggle.getAttribute('aria-controls')
        );

        toggle.setAttribute('aria-expanded', String(open));

        if (panel) {
            panel.hidden = !open;
        }

        return;
    }

    const confirmed = event.target.closest('[data-fluko-confirm]');

    // A button names its own question; the contact trash text is the default.
    const question = confirmed?.dataset.flukoConfirm || i18n.confirmTrash;

    // eslint-disable-next-line no-alert -- a plain confirm keeps the action one click away.
    if (confirmed && !window.confirm(question)) {
        event.preventDefault();
    }
});

/**
 * Settings form: the unsaved changes counter in the save bar and the table
 * of contents that follows the scroll.
 *
 * @param {HTMLFormElement} form The settings form.
 */
function settingsForm(form) {
    const status = form.querySelector('[data-fluko-dirty]');
    const bar = form.querySelector('.fluko-admin__savebar');
    const initial = new Map();
    const fields = () =>
        Array.from(form.elements).filter(
            (el) => el.name && el.type !== 'hidden'
        );
    const value = (el) =>
        el.type === 'checkbox' || el.type === 'radio'
            ? String(el.checked)
            : el.value;

    fields().forEach((el) => initial.set(el, value(el)));

    const update = () => {
        const changed = new Set();

        fields().forEach((el) => {
            if (!initial.has(el) || initial.get(el) !== value(el)) {
                changed.add(el.type === 'radio' ? el.name : el);
            }
        });

        // A new record starts dirty and stays so until it is saved.
        if (bar && bar.dataset.flukoNew === undefined) {
            bar.dataset.flukoState = changed.size === 0 ? 'clean' : 'dirty';
        }

        if (status && bar && bar.dataset.flukoNew === undefined) {
            const count = changed.size;

            // One phrase for any number: Ukrainian and Russian plurals need more than two forms.
            status.textContent =
                count === 0
                    ? status.dataset.clean
                    : status.dataset.many.replace('%d', count);
            status.classList.toggle('fluko-status--ok', count === 0);
            status.classList.toggle('fluko-status--warning', count > 0);
        }
    };

    form.addEventListener('input', update);
    form.addEventListener('change', update);

    const links = Array.from(form.querySelectorAll('.fluko-admin__toc a'));
    const sections = links
        .map((link) => document.getElementById(link.hash.slice(1)))
        .filter(Boolean);

    if (sections.length && 'IntersectionObserver' in window) {
        const observer = new window.IntersectionObserver(
            (entries) => {
                entries
                    .filter((entry) => entry.isIntersecting)
                    .forEach((entry) => {
                        links.forEach((link) => {
                            if (link.hash === `#${entry.target.id}`) {
                                link.setAttribute('aria-current', 'true');
                            } else {
                                link.removeAttribute('aria-current');
                            }
                        });
                    });
            },
            { rootMargin: '-30% 0px -60% 0px' }
        );

        sections.forEach((section) => observer.observe(section));
    }
}

document.querySelectorAll('[data-fluko-settings]').forEach(settingsForm);

// Rules: a filter field above a long list of terms hides the ones that do
// not match. Ticked terms always stay visible.
document.addEventListener('input', (event) => {
    const field = event.target.closest('[data-fluko-gpsr-filter]');

    if (!field) {
        return;
    }

    const list = document.getElementById(field.dataset.flukoGpsrFilter);
    const query = field.value.trim().toLowerCase();

    list?.querySelectorAll('.fluko-check').forEach((item) => {
        const checked = item.querySelector('input')?.checked;
        item.hidden =
            query !== '' &&
            !checked &&
            !item.textContent.toLowerCase().includes(query);
    });
});
