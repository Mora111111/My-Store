window.formatMoneyNumber = function formatMoneyNumber(value, maxDecimals = 2) {
    const number = String(value ?? '').trim();
    if (!number) return '';

    const parts = /^([+-]?)([0-9]*)(?:\.([0-9]*))?(?:e([+-]?[0-9]+))?$/i.exec(number);
    if (!parts || !(parts[2] || parts[3])) return '0';

    const digits = parts[2] + (parts[3] ?? '');
    const point = parts[2].length + Number(parts[4] ?? 0);
    const decimals = Math.max(0, Math.trunc(maxDecimals));
    if (point < -decimals || point > digits.length + 308) return '0';

    const scale = Math.min(decimals, Math.max(0, digits.length - point));
    const end = point + scale;
    const kept = end > 0 ? digits.slice(0, end).padEnd(end, '0') : '0';
    const rounded = BigInt(kept) + (Number(digits[end]) >= 5 ? 1n : 0n);
    if (rounded === 0n) return '0';

    const sign = parts[1] === '-' ? '-' : '';
    if (!scale) return sign + rounded;

    const scaled = rounded.toString().padStart(scale + 1, '0');
    const fraction = scaled.slice(-scale).replace(/0+$/, '');
    return sign + scaled.slice(0, -scale) + (fraction ? '.' + fraction : '');
};
