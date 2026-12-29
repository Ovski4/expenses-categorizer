# Guidelines

What the linters cannot check. For the setup, the tests and the linters, see the [development guide](development.md).

## Behaviour

- **No hidden rules.** When the app decides something for the user, the page says so. For example, an account is closed when it has a closing date, not when it looks unused.
- **Show information rather than hide it.** What is ticked, counted and displayed must match.
- **Simplify rather than patch.** When a feature needs one fix after another, look for a simpler design.
- **No code for cases that do not really happen.**

## Code

- Method names contain a verb: `getUrl()`, not `url()`. This goes for the helpers of the tests too.
- Every text shown to the user is in English and in French.

## Tests and commits

- A bug fix comes with a test that fails without it.
- One change per commit. The message says why when the title is not enough.
