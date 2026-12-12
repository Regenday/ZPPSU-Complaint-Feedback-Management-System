(function () {
    const basePath = window.location.pathname.includes('/admin/')
        ? '../notifications.php'
        : window.location.pathname.includes('/department/')
            ? '../notifications.php'
            : window.location.pathname.includes('/user/')
                ? '../notifications.php'
                : 'notifications.php';

    let notificationCsrfToken = '';

    function injectStyles() {
        if (document.getElementById('notificationStyles')) return;
        const style = document.createElement('style');
        style.id = 'notificationStyles';
        style.textContent = `
            .notification-wrap{position:relative}
            .notification-badge{position:absolute;top:-7px;right:-7px;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#dc2626;color:#fff;font-size:11px;font-weight:700;line-height:18px;text-align:center}
            .notification-panel{position:absolute;top:calc(100% + 12px);right:0;width:min(380px,calc(100vw - 24px));max-height:430px;overflow-y:auto;background:#fff;border:1px solid #dfe6ef;border-radius:12px;box-shadow:0 18px 45px rgba(15,23,42,.18);z-index:1000;display:none}
            .notification-panel.open{display:block}
            .notification-panel-header{display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid #edf1f5}
            .notification-panel-header strong{font-size:15px}
            .notification-mark-all{border:0;background:none;color:#2563eb;font-weight:700;cursor:pointer;font-size:12px}
            .notification-item{padding:12px 16px;border-bottom:1px solid #edf1f5}
            .notification-item.unread{background:#eff6ff;border-left:3px solid #2563eb}
            .notification-item strong{display:block;color:#172033;font-size:13px;margin-bottom:3px}
            .notification-item p{margin:0;color:#526983;font-size:12px;line-height:1.45}
            .notification-item time{display:block;margin-top:6px;color:#94a3b8;font-size:11px}
            .notification-empty{padding:24px 16px;text-align:center;color:#64748b;font-size:13px}`;
        document.head.appendChild(style);
    }

    async function loadNotifications(button, panel, badge) {
        try {
            const response = await fetch(basePath, {headers: {'Accept': 'application/json'}});
            if (!response.ok) return;
            const data = await response.json();
            notificationCsrfToken = data.csrf_token || notificationCsrfToken;
            badge.textContent = data.unread > 99 ? '99+' : data.unread;
            badge.hidden = data.unread === 0;
            const list = panel.querySelector('.notification-list');
            if (!data.notifications.length) {
                list.innerHTML = '<div class="notification-empty">No notifications yet.</div>';
                return;
            }
            list.innerHTML = data.notifications.map(item => `
                <article class="notification-item ${item.is_read ? '' : 'unread'}">
                    <strong>${escapeHtml(item.title)}</strong>
                    <p>${escapeHtml(item.message)}</p>
                    <time>${escapeHtml(new Date(item.created_at).toLocaleString())}</time>
                </article>`).join('');
        } catch (_) {
            // Notification feed is non-critical to page operation.
        }
    }

    function escapeHtml(value) {
        const span = document.createElement('span');
        span.textContent = value == null ? '' : String(value);
        return span.innerHTML;
    }

    injectStyles();
    document.querySelectorAll('button[title="Notifications"], button.notification-button, button[class*="notify"], button[class*="notification"]').forEach(button => {
        const wrap = document.createElement('div');
        wrap.className = 'notification-wrap';
        button.parentNode.insertBefore(wrap, button);
        wrap.appendChild(button);
        const badge = document.createElement('span');
        badge.className = 'notification-badge';
        badge.hidden = true;
        wrap.appendChild(badge);
        const panel = document.createElement('div');
        panel.className = 'notification-panel';
        panel.innerHTML = '<div class="notification-panel-header"><strong>Notifications</strong><button type="button" class="notification-mark-all">Mark all read</button></div><div class="notification-list"></div>';
        wrap.appendChild(panel);

        button.addEventListener('click', event => {
            event.stopPropagation();
            panel.classList.toggle('open');
            loadNotifications(button, panel, badge);
        });
        panel.querySelector('.notification-mark-all').addEventListener('click', async () => {
            await fetch(basePath, {method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: new URLSearchParams({mark_read: '1', csrf_token: notificationCsrfToken}).toString()});
            badge.hidden = true;
            badge.textContent = '0';
            loadNotifications(button, panel, badge);
        });
        loadNotifications(button, panel, badge);
    });
    document.addEventListener('click', () => {
        document.querySelectorAll('.notification-panel.open').forEach(panel => panel.classList.remove('open'));
    });
    setInterval(() => {
        document.querySelectorAll('.notification-wrap').forEach(wrap => {
            const button = wrap.querySelector('button[title="Notifications"], button.notification-button, button[class*="notify"], button[class*="notification"]');
            loadNotifications(button, wrap.querySelector('.notification-panel'), wrap.querySelector('.notification-badge'));
        });
    }, 30000);
})();
