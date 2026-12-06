(() => {
    function loadTag(url) {
        const tag = document.createElement('script');
        tag.async = true;
        tag.src = url;
        document.head.append(tag);
    }

    const pixelConfig = document.getElementById('storefront-pixels');
    if (pixelConfig) {
        const {meta_pixel_id: meta, tiktok_pixel_id: tiktok, ga_measurement_id: google} = JSON.parse(pixelConfig.textContent);
        if (meta) {
            if (!window.fbq) {
                const fbq = function (...args) {
                    if (fbq.callMethod) fbq.callMethod(...args);
                    else fbq.queue.push(args);
                };
                Object.assign(fbq, {push: fbq, loaded: true, version: '2.0', queue: []});
                window.fbq = window._fbq = fbq;
                loadTag('https://connect.facebook.net/en_US/fbevents.js');
            }
            window.fbq('init', meta);
            window.fbq('track', 'PageView');
        }
        if (tiktok) {
            const queueName = 'ttq';
            window.TiktokAnalyticsObject = queueName;
            const tracker = window[queueName] = window[queueName] || [];
            const endpoint = 'https://analytics.tiktok.com/i18n/pixel/events.js';
            tracker.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent'];
            tracker.setAndDefer = (queue, name) => {
                queue[name] = (...args) => queue.push([name, ...args]);
            };
            tracker.methods.forEach(name => tracker.setAndDefer(tracker, name));
            tracker.instance = id => {
                const queue = tracker._i?.[id] || [];
                tracker.methods.forEach(name => tracker.setAndDefer(queue, name));
                return queue;
            };
            tracker._i ??= {};
            tracker._i[tiktok] = Object.assign([], {_u: endpoint});
            tracker._t = {...tracker._t, [tiktok]: Date.now()};
            tracker._o = {...tracker._o, [tiktok]: {}};
            loadTag(endpoint + '?sdkid=' + encodeURIComponent(tiktok) + '&lib=' + queueName);
            tracker.page();
        }
        if (google) {
            window.dataLayer ??= [];
            window.gtag ??= function () { window.dataLayer.push(arguments); };
            window.gtag('js', new Date());
            window.gtag('config', google);
            loadTag('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(google));
        }
    }

    const form = document.querySelector('.store-chat-form');
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        const status = form.querySelector('[role="status"]');
        button.disabled = true;
        try {
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form)});
            const result = await response.json();
            status.textContent = (response.ok ? result.reply : result.error) || form.dataset.unavailable;
        } catch {
            status.textContent = form.dataset.unavailable;
        } finally {
            button.disabled = false;
        }
    });
})();
