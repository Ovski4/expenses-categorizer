/**
 * Shows the transactions a rule matches while it is being written.
 *
 * The number of matches replaces the help text of the "contains" field, always
 * in sight on a phone. The latest ones are listed next to the form.
 */

const TYPING_DELAY = 300;

const init = () => {
    const form = document.getElementById('rule-form');
    const preview = document.getElementById('rule-preview');
    const help = document.getElementById('sub_category_transaction_rule_contains_help');
    const initialHelp = help.textContent;
    let timer;
    let controller = new AbortController();

    const render = async () => {
        controller.abort();
        controller = new AbortController();

        try {
            const response = await fetch(
                `${form.dataset.previewUrl}?${new URLSearchParams(new FormData(form))}`,
                { signal: controller.signal }
            );
            preview.innerHTML = response.ok ? await response.text() : '';
        } catch (error) {
            // Replaced by a more recent request
            if ('AbortError' === error.name) {
                return;
            }

            preview.innerHTML = '';
        }

        const section = preview.querySelector('section');
        help.textContent = section ? section.dataset.summary : initialHelp;
        help.classList.toggle('has-matches', null !== section);
    };

    form.addEventListener('input', () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(render, TYPING_DELAY);
    });

    render();
};

export default { init };
