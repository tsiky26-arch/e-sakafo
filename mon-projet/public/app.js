document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const confirmation = form.dataset.confirmMessage;
    if (confirmation && !window.confirm(confirmation)) {
        event.preventDefault();
        return;
    }

    if (form.dataset.loading === undefined) {
        return;
    }

    const submitButton = form.querySelector('button[type="submit"]');
    if (!(submitButton instanceof HTMLButtonElement)) {
        return;
    }

    submitButton.disabled = true;
    submitButton.setAttribute('aria-busy', 'true');
    submitButton.textContent = submitButton.dataset.loadingLabel || 'Envoi en cours…';
});

document.addEventListener('input', function (event) {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'search') {
        return;
    }

    const form = input.form;
    if (!(form instanceof HTMLFormElement) || form.dataset.searchDebounce === undefined) {
        return;
    }

    window.clearTimeout(form.searchDebounceTimer);
    form.searchDebounceTimer = window.setTimeout(function () {
        form.requestSubmit();
    }, 400);
});
