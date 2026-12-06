(() => {
    const key = 'geo_refined';
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token || !navigator.permissions?.query || !navigator.geolocation) return;

    async function submitRegion(position) {
        const latitude = position.coords.latitude.toFixed(2);
        const longitude = position.coords.longitude.toFixed(2);
        const url = new URL('https://api.bigdatacloud.net/data/reverse-geocode-client');
        url.search = new URLSearchParams({latitude, longitude, localityLanguage: 'ar'});
        const response = await fetch(url, {referrerPolicy: 'no-referrer'});
        if (!response.ok) return;
        const data = await response.json();
        const saved = await fetch('/api/visitor-geo', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token},
            body: JSON.stringify({
                country: data.countryName || '',
                country_code: data.countryCode || '',
                region: data.principalSubdivision || '',
                city: data.city || data.locality || ''
            })
        });
        if (saved.ok) sessionStorage.setItem(key, '1');
    }

    try {
        if (sessionStorage.getItem(key)) return;
    } catch {
        return;
    }
    navigator.permissions.query({name: 'geolocation'}).then(permission => {
        if (permission.state === 'granted') {
            navigator.geolocation.getCurrentPosition(position => submitRegion(position).catch(() => {}),
                () => {}, {timeout: 6000, maximumAge: 600000});
        }
    }).catch(() => {});
})();
