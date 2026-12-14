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
