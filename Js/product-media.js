function positiveProductInteger(value, fallback = 0) {
    if (typeof value !== 'number' && typeof value !== 'string') return fallback;
    const number = Number(value);
    return Number.isSafeInteger(number) && number > 0 ? number : fallback;
}

function safeProductImageUrl(source, fallback = '/images/icons/shopping-cart_head.png') {
    const hosts = window.STORE_IMAGE_HOSTS || ['i.ibb.co'];
    for (const value of [source, fallback]) {
        if (typeof value !== 'string' || value === '' || value.startsWith('//') || /[\u0000-\u0020\u007f\\]/.test(value)) continue;
        if (value.length <= 7000000 && /^data:image\/(?:png|jpeg|gif|webp|avif);base64,[a-z0-9+/]+={0,2}$/i.test(value)) return value;
        try {
            const url = new URL(value, window.location.origin + '/');
            if (url.username || url.password) continue;
            if (url.origin === window.location.origin && /^\/(?:images|uploads)\/.+\.(?:jpe?g|png|gif|webp|ico|svg|avif)$/i.test(url.pathname)) return url.href;
            if (url.protocol === 'https:' && !url.port && hosts.includes(url.hostname)) return url.href;
        } catch {
            continue;
        }
    }
    return '/images/icons/shopping-cart_head.png';
}
