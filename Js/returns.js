document.querySelectorAll('[data-return-open]').forEach(button => {
    button.addEventListener('click', () => document.getElementById(button.dataset.returnOpen).showModal());
});

document.querySelectorAll('[data-return-close]').forEach(button => {
    button.addEventListener('click', () => button.closest('dialog').close());
});

document.querySelectorAll('[data-return-form]').forEach(form => {
    form.addEventListener('submit', event => {
        const quantities = [...form.querySelectorAll('[data-return-quantity]')];
        if (!quantities.some(input => Number(input.value) > 0)) {
            event.preventDefault();
            const first = quantities[0];
            first.setCustomValidity(form.dataset.quantityError);
            first.reportValidity();
            first.setCustomValidity('');
        }
    });
    form.addEventListener('formdata', event => {
        form.querySelectorAll('[data-return-quantity]').forEach(input => {
            if (Number(input.value) === 0) {
                event.formData.delete(input.name);
            }
        });
    });
});

const returnLookup = document.querySelector('[data-return-lookup]');
if (returnLookup) {
    const form = document.querySelector('[data-return-direct]');
    const feedback = document.querySelector('[data-return-feedback]');
    const lines = form.querySelector('[data-return-items]');
    const template = form.querySelector('[data-return-line]');
    const find = returnLookup.querySelector('button[type="submit"]');
    returnLookup.addEventListener('submit', async event => {
        event.preventDefault();
        form.hidden = true;
        form.reset();
        lines.replaceChildren();
        feedback.textContent = '';
        find.disabled = true;
        try {
            const url = new URL(returnLookup.action);
            url.searchParams.set('order_id', returnLookup.elements.order_id.value);
            const response = await fetch(url, {headers: {Accept: 'application/json'}});
            const data = await response.json();
            if (!response.ok) {
                feedback.textContent = data.message || data.error || feedback.dataset.error;
                return;
            }
            if (data.items.length === 0) {
                feedback.textContent = feedback.dataset.empty;
                return;
            }
            form.elements.order_id.value = data.order_id;
            feedback.textContent = data.order_code;
            for (const item of data.items) {
                const line = template.content.cloneNode(true);
                line.querySelector('[data-return-label]').textContent = item.label;
                const quantity = line.querySelector('[data-return-quantity]');
                quantity.name = 'quantities[' + item.id + ']';
                quantity.max = item.remaining_qty;
                lines.append(line);
            }
            form.hidden = false;
            lines.querySelector('input').focus();
        } catch {
            feedback.textContent = feedback.dataset.error;
        } finally {
            find.disabled = false;
        }
    });
}
