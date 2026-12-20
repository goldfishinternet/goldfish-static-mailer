'use strict';

document.addEventListener('DOMContentLoaded', () => {

    const form = document.getElementById('contact-form');
    const response = document.getElementById('contact-response');

    if (!form || !response) {
        return;
    }

    const button = form.querySelector('button[type="submit"]');

    let submitting = false;

    form.addEventListener('submit', async (event) => {

        event.preventDefault();

        if (submitting) {
            return;
        }

        submitting = true;

        const originalText = button.textContent;

        button.disabled = true;
        button.textContent = 'Sending...';

        response.textContent = '';
        response.className = '';

        try {

            const result = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    'Accept': 'application/json'
                }
            });

            const data = await result.json();

            if (result.ok && data.success === true) {

                response.textContent = data.message;
                response.className = 'success';

                form.reset();

            } else {

                response.textContent = data.message
                    || 'Unable to send your enquiry.';

                response.className = 'error';
            }

        } catch (error) {

            response.textContent =
                'Unable to send your enquiry. Please try again later.';

            response.className = 'error';

        } finally {

            button.disabled = false;
            button.textContent = originalText;

            submitting = false;

            if (window.turnstile) {
                window.turnstile.reset();
            }
        }
    });
});