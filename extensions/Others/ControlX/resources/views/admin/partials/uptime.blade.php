<script>
    (function () {
        if (window.__cxUptimeTimer) return;
        const fmt = (t) => {
            t = Math.max(0, Math.floor(t));
            const d = Math.floor(t / 86400), h = Math.floor(t % 86400 / 3600), m = Math.floor(t % 3600 / 60), s = t % 60;
            return d > 0 ? d + 'd ' + h + 'h ' + m + 'm ' + s + 's' : h > 0 ? h + 'h ' + m + 'm ' + s + 's' : m + 'm ' + s + 's';
        };
        window.__cxUptimeTimer = setInterval(() => {
            const nowMs = Date.now() / 1000;
            document.querySelectorAll('[data-cx-uptime]').forEach(el => {
                // Remember the offset between browser clock and server clock each time the server re-renders the value.
                if (el.__cxNow !== el.dataset.now) { el.__cxNow = el.dataset.now; el.__cxSkew = nowMs - Number(el.dataset.now); }
                const serverNow = nowMs - (el.__cxSkew || 0);
                el.textContent = fmt(Number(el.dataset.up) + (serverNow - Number(el.dataset.hb)));
            });
        }, 1000);
    })();
</script>
