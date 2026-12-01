/**
 * Shared toast surface.
 *
 * Every quick message in the app renders into the single host that
 * layout.blade.php provides. Session flashes are rendered server-side with
 * `data-toast`; anything raised in JavaScript calls `showToast()`.
 */

const TOAST_TYPES = {
    success: { alert: 'alert-success', icon: 'check-circle' },
    error: { alert: 'alert-error', icon: 'circle-alert' },
    warning: { alert: 'alert-warning', icon: 'circle-alert' },
    info: { alert: 'alert-info', icon: 'info' },
};

const HOST_ID = 'app-toast-host';

function toastHost() {
    let host = document.getElementById(HOST_ID);

    if (!host) {
        host = document.createElement('div');
        host.id = HOST_ID;
        host.className = 'toast toast-top toast-center z-100 pointer-events-none';
        document.body.appendChild(host);
    }

    return host;
}

function dismissToast(element, delay = 3200) {
    window.setTimeout(() => {
        element.classList.add('toast-leaving');
        window.setTimeout(() => element.remove(), 220);
    }, delay);
}

/**
 * @param {string} message
 * @param {'success'|'error'|'warning'|'info'} [type]
 */
export function showToast(message, type = 'info') {
    if (!message) return null;

    const config = TOAST_TYPES[type] || TOAST_TYPES.info;
    const alert = document.createElement('div');

    alert.className = `alert ${config.alert} animate-fade-out pointer-events-auto`;
    alert.setAttribute('role', 'status');
    alert.innerHTML = `
        <i data-lucide="${config.icon}" class="h-6 w-6 shrink-0 stroke-current"></i>
        <span></span>
    `;
    alert.querySelector('span').textContent = message;

    toastHost().appendChild(alert);

    if (window.createLucideIcons) {
        window.createLucideIcons(alert);
    } else if (window.lucide?.createIcons) {
        window.lucide.createIcons();
    }

    dismissToast(alert);

    return alert;
}

window.showToast = showToast;

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll(`#${HOST_ID} [data-toast]`).forEach((element) => {
        dismissToast(element, 4200);
    });
});
