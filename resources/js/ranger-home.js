const card = document.querySelector('[data-ranger-patrol-summary]');

if (card) {
    const state = card.querySelector('[data-home-patrol-state]');
    const area = card.querySelector('[data-home-patrol-area]');
    const link = card.querySelector('[data-home-patrol-link]');
    const indexUrl = link.href;

    const displayPatrol = async () => {
        const offline = window.ForestGuardOffline;
        if (!offline) return;
        const reference = await offline.getReferenceData();
        for (const patrol of reference?.patrols ?? []) {
            const { status } = await offline.getEffectivePatrolStatus(patrol.id, patrol.status);
            if (status !== 'Berlangsung' && status !== 'Ditugaskan') continue;
            state.textContent = status === 'Berlangsung' ? 'Patroli sedang berjalan' : 'Patroli berikutnya';
            area.textContent = patrol.forest_area_name ?? patrol.code;
            link.href = `${indexUrl}/${patrol.id}`;
            link.textContent = status === 'Berlangsung' ? 'Lanjutkan patroli' : 'Buka tugas patroli';
            return;
        }
        state.textContent = 'Tugas patroli';
        area.textContent = 'Buka jadwal dan lanjutkan patroli lapangan.';
        link.href = indexUrl;
        link.textContent = 'Lihat tugas patroli';
    };

    for (const event of ['fg:offline-ready', 'fg:reference-ready']) {
        window.addEventListener(event, () => displayPatrol().catch(() => {}));
    }
}
