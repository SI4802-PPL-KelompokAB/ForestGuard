<script>
    (() => {
        const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
        const root = document.documentElement;
        const followSystem = () => root.dataset.systemTheme = systemTheme.matches ? 'dark' : 'light';
        followSystem();
        systemTheme.addEventListener('change', followSystem);
        try {
            const theme = localStorage.getItem('forestguard-theme');
            if (theme === 'light' || theme === 'dark') root.dataset.theme = theme;
        } catch {}
    })();
</script>
