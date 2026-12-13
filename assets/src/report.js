/**
 * The print button of the product safety report. The page itself is plain
 * HTML; the browser prints it or saves it as PDF.
 */
import './report.scss';

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-fluko-gpsr-print]')) {
        window.print();
    }
});
