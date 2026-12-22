/**
 * Forms whose submission takes a few seconds: the button is disabled and shows
 * the label from the data-loading-label attribute until the next page is loaded.
 */
const init = () => {
    document.querySelectorAll('form[data-loading-label]').forEach((form) => {
        const button = form.querySelector('button');
        const label = button.textContent;

        form.addEventListener('submit', () => {
            button.disabled = true;
            button.textContent = form.dataset.loadingLabel;
        });

        // The browser may restore the page as it was left when going back to it
        window.addEventListener('pageshow', () => {
            button.disabled = false;
            button.textContent = label;
        });
    });
};

export default { init };
