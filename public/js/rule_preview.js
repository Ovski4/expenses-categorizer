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

        const { signal } = controller;
        const fields = new URLSearchParams(new FormData(form));
        // Nothing is saved: no need for the token, that would end up in the logs of the server
        fields.delete('sub_category_transaction_rule[_token]');
        fields.delete('referer');

        const html = await fetch(`${form.dataset.previewUrl}?${fields}`, { signal })
            .then((response) => (response.ok ? response.text() : ''))
            .catch(() => '');

        // Replaced by a more recent request
        if (signal.aborted) {
            return;
        }

        preview.innerHTML = html;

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
