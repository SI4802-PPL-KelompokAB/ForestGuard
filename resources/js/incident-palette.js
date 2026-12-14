export function incidentPalette(name) {
    const type = String(name ?? '').toLowerCase();
    if (type.includes('kebakaran')) return { token: '--t-fire', initials: 'KH' };
    if (type.includes('logging') || type.includes('penebangan')) return { token: '--t-log', initials: 'PL' };
    if (type.includes('satwa')) return { token: '--t-wild', initials: 'SL' };
    if (type.includes('degradasi')) return { token: '--t-deg', initials: 'DL' };
    if (type.includes('perambahan')) return { token: '--t-enc', initials: 'PH' };
    return { token: '--t-dmg', initials: 'KL' };
}

export function themeColor(token) {
    return getComputedStyle(document.documentElement).getPropertyValue(token).trim();
}
