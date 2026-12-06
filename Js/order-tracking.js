document.addEventListener('click', async event => {
    const button = event.target.closest('[data-order-copy]');
    if (!button) return;

    const value = button.dataset.orderCopy;
    try {
        await navigator.clipboard.writeText(value);
    } catch {
        const field = document.createElement('textarea');
        field.value = value;
        field.readOnly = true;
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.append(field);
        field.select();
        const copied = document.execCommand('copy');
        field.remove();
        button.focus();
        if (!copied) {
            window.prompt(button.textContent.trim(), value);
            return;
        }
    }
    if (button.textContent.trim() === button.dataset.copied) return;
    const label = button.textContent.trim();
    button.textContent = button.dataset.copied;
    window.setTimeout(() => { button.textContent = label; }, 1800);
});
