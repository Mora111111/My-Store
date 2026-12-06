(() => {
    const input = document.getElementById('password-reset-code');
    const token = window.location.hash.slice(1);
    if (/^[0-9a-f]{64}$/.test(token)) {
        input.value = token;
        history.replaceState(null, '', window.location.pathname + window.location.search);
    }
    if (input.value) {
        input.type = 'hidden';
        document.getElementById('password-reset-code-row').hidden = true;
    }
})();
