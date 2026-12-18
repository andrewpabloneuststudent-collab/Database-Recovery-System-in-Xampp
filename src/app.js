const recoveryForm = document.querySelector('#recovery-form');

if (recoveryForm) {
    const confirmation = recoveryForm.querySelector('input[name="confirm_stopped"]');
    const submitButton = recoveryForm.querySelector('button[type="submit"]');

    confirmation.addEventListener('change', () => {
        submitButton.disabled = !confirmation.checked;
    });

    recoveryForm.addEventListener('submit', (event) => {
        if (!confirmation.checked || !window.confirm('Start recovery now? The current data folder will be preserved under a new name.')) {
            event.preventDefault();
        }
    });
}