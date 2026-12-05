document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const button = event.submitter instanceof HTMLButtonElement
        ? event.submitter
        : form.querySelector('button.submit[type="submit"]');

    if (!(button instanceof HTMLButtonElement) || !button.matches('.submit[type="submit"]') || button.disabled) {
        return;
    }

    button.dataset.originalHtml = button.innerHTML;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.innerHTML = `<span class="submit-spinner" aria-hidden="true"></span> ${button.dataset.loadingText || 'Loading...'}`;
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('button.submit[data-original-html]').forEach((button) => {
        button.innerHTML = button.dataset.originalHtml;
        button.disabled = false;
        button.removeAttribute('aria-busy');
        delete button.dataset.originalHtml;
    });
});

document.querySelectorAll('[data-auto-dismiss]').forEach((alert) => {
    const delay = Number(alert.dataset.autoDismiss);
    if (!Number.isFinite(delay) || delay <= 0) {
        return;
    }

    window.setTimeout(() => {
        alert.classList.add('is-dismissing');
        window.setTimeout(() => alert.remove(), 250);
    }, delay);
});
