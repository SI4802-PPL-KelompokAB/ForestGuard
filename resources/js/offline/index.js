import { initRangerOfflineSupport } from './connectivity';

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        initRangerOfflineSupport();
    });
} else {
    initRangerOfflineSupport();
}
