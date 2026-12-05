import {
    applyPatrolActionBodyForStatus,
    updatePatrolStatusBadge,
} from './offline/ranger-patrol-ui';

const execution = document.querySelector('[data-patrol-execution]');
const timer = document.querySelector('[data-patrol-duration]');

function startDurationTimer(timerEl) {
    if (!timerEl || timerEl.dataset.timerIntervalStarted === 'true') return;
    timerEl.dataset.timerIntervalStarted = 'true';
    const initialSeconds = Number(timerEl.dataset.seconds || 0);
    const initialTime = performance.now();
    window.setInterval(() => {
        if (timerEl.dataset.running !== 'true') return;
        const seconds = initialSeconds + Math.max(0, Math.floor((performance.now() - initialTime) / 1000));
        timerEl.textContent = [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60]
            .map((value) => String(value).padStart(2, '0')).join(':');
    }, 1000);
}

if (timer?.dataset.running === 'true') {
    startDurationTimer(timer);
}

if (execution) {
    const message = execution.querySelector('[data-execution-message]');
    const refresh = execution.querySelector('[data-state-refresh]');
    let busy = false;
    const warning = 'Perubahan belum dapat dikonfirmasi. Periksa kembali status patroli setelah koneksi tersedia.';

    const getControls = () => execution.querySelectorAll('button');
    const setDisabled = (value) => getControls().forEach((button) => { button.disabled = value; });

    const readState = async () => {
        const response = await fetch(execution.dataset.stateUrl, {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            signal: AbortSignal.timeout(15000),
        });
        if (response.status === 401 || response.status === 419) {
            throw new Error('Sesi atau token keamanan telah kedaluwarsa. Silakan masuk kembali.');
        }
        if (!response.ok) throw new Error(warning);
        return response.json();
    };

    execution.addEventListener('click', (event) => {
        if (event.target.closest('[data-finish-open]')) {
            execution.querySelector('[data-finish-dialog]')?.showModal();
            return;
        }
        if (event.target.closest('[data-finish-cancel]')) {
            execution.querySelector('[data-finish-dialog]')?.close();
        }
    });

    execution.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-patrol-mutation]');
        if (!form) return;

        event.preventDefault();
        if (busy) return;
        busy = true;
        setDisabled(true);
        execution.querySelector('[data-finish-dialog]')?.close();

        if (!navigator.onLine && window.ForestGuardOffline) {
            try {
                const patrolId = Number(execution.dataset.patrolId || 0);
                const patrolClientUuid = execution.dataset.patrolUuid || null;
                const patrolCode = execution.dataset.patrolCode || '';
                const forestAreaId = execution.dataset.forestAreaId ? Number(execution.dataset.forestAreaId) : null;
                const forestAreaName = execution.dataset.forestAreaName || '';
                const serverStatus = execution.dataset.status || 'Ditugaskan';

                if (form.action.includes('/mulai')) {
                    const { record } = await window.ForestGuardOffline.startPatrolOffline({
                        patrolId,
                        patrolClientUuid,
                        patrolCode,
                        forestAreaId,
                        forestAreaName,
                        serverStatus,
                    });
                    execution.dataset.startedAt = record.started_at;
                    updatePatrolStatusBadge('Berlangsung', true);
                    applyPatrolActionBodyForStatus(execution, 'Berlangsung');
                    if (timer) {
                        timer.dataset.running = 'true';
                        timer.dataset.seconds = '0';
                        startDurationTimer(timer);
                    }
                    message.className = 'mb-3 text-sm text-amber-800';
                    message.textContent = 'Patroli dimulai offline dan tersimpan di perangkat (tertunda).';
                } else if (form.action.includes('/akhiri')) {
                    const unvisitedCount = document.querySelectorAll('[data-checkpoints-card] li[data-checkpoint-id][data-visited="false"]').length;
                    await window.ForestGuardOffline.finishPatrolOffline({
                        patrolId,
                        patrolClientUuid,
                        patrolCode,
                        serverStatus,
                        startedAt: execution.dataset.startedAt || null,
                        unvisitedCount,
                    });
                    updatePatrolStatusBadge('Selesai', true);
                    applyPatrolActionBodyForStatus(execution, 'Selesai');
                    if (timer) {
                        timer.dataset.running = 'false';
                    }
                    message.className = 'mb-3 text-sm text-amber-800';
                    message.textContent = 'Patroli diakhiri offline dan tersimpan di perangkat (tertunda).';
                }

                window.dispatchEvent(new CustomEvent('fg:offline-queue-updated'));
                busy = false;
                setDisabled(false);
                return;
            } catch (error) {
                message.className = 'mb-3 text-sm text-red-700';
                message.textContent = error?.message || warning;
                busy = false;
                setDisabled(false);
                return;
            }
        }

        message.className = 'mb-3 text-sm text-red-700';
        message.textContent = 'Memeriksa kondisi terbaru…';
        try {
            const current = await readState();
            if (current.patrol.status !== execution.dataset.status) {
                window.location.reload();
                return;
            }
            message.textContent = 'Menunggu konfirmasi server…';
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(15000),
            });
            if (response.status === 401 || response.status === 419) {
                throw new Error('Sesi atau token keamanan telah kedaluwarsa. Silakan masuk kembali.');
            }
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || warning);
            window.location.assign(execution.dataset.stateUrl);
        } catch (error) {
            message.textContent = error.name === 'TimeoutError' || error instanceof TypeError || error instanceof SyntaxError ? warning : error.message;
            if (refresh) refresh.hidden = false;
            busy = false;
            setDisabled(false);
        }
    });

    window.addEventListener('offline', () => {
        if (navigator.onLine) {
            setDisabled(true);
            message.className = 'mb-3 text-sm text-red-700';
            message.textContent = warning;
            if (refresh) refresh.hidden = false;
        } else {
            setDisabled(false);
            message.className = 'mb-3 text-sm text-amber-800';
            message.textContent = 'Mode offline aktif. Perubahan patroli akan disimpan di perangkat (tertunda).';
            if (refresh) refresh.hidden = true;
        }
    });

    window.addEventListener('online', async () => {
        try {
            const current = await readState();
            if (current.patrol.status !== execution.dataset.status) {
                const localOverlay = window.ForestGuardOffline
                    ? await window.ForestGuardOffline.getPatrolOfflineOverlay(Number(execution.dataset.patrolId || 0)).catch(() => null)
                    : null;
                if (!localOverlay?.latestPatrolState) {
                    window.location.reload();
                    return;
                }
            }
            setDisabled(false);
            if (refresh) refresh.hidden = true;
        } catch {
            message.className = 'mb-3 text-sm text-red-700';
            message.textContent = warning;
        }
    });
}
