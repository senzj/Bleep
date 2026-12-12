/**
 * Live notification badge.
 *
 * The bell is a plain link now, so this module only keeps the unread counters
 * honest (Realtime first, a slow poll as the fallback) and plays the receive
 * sound. It never renders a dropdown or toast.
 */
import { showToast } from '../ui/toast';

const CONFIG_SELECTOR = '[data-notifications-config]';
const LINK_SELECTOR = '[data-notifications-link]';

const TOASTED_TYPES = new Set(['chat.mentioned', 'comment.mentioned']);

let currentUnread = 0;
let soundUrl = null;
let initialized = false;

export function setUnreadCount(value) {
    currentUnread = Math.max(0, Number(value) || 0);

    document.dispatchEvent(new CustomEvent('notifications:unread-updated', {
        detail: { count: currentUnread },
    }));

    document.querySelectorAll('[data-notifications-unread-text]').forEach((element) => {
        element.textContent = currentUnread > 0
            ? `${currentUnread} unread`
            : "You're all caught up";
    });

    document.querySelectorAll(LINK_SELECTOR).forEach((link) => {
        link.setAttribute(
            'aria-label',
            currentUnread > 0 ? `Notifications, ${currentUnread} unread` : 'Notifications'
        );
    });

    return currentUnread;
}

export function getUnreadCount() {
    return currentUnread;
}

export function adjustUnreadCount(delta) {
    return setUnreadCount(currentUnread + (Number(delta) || 0));
}

function playSound() {
    if (!soundUrl || soundUrl === 'none') {
        return;
    }

    try {
        const audio = new Audio(soundUrl);
        audio.volume = 0.6;

        const attempt = audio.play();

        if (attempt?.catch) {
            attempt.catch(() => {
                // Autoplay is blocked until the user interacts; stay silent.
            });
        }
    } catch (error) {
        // A notification sound must never break the badge.
    }
}

export function initNotificationBadges() {
    if (initialized) {
        return;
    }

    initialized = true;

    const config = document.querySelector(CONFIG_SELECTOR) ?? document.querySelector(LINK_SELECTOR);

    if (!config) {
        return;
    }

    const { userId, countUrl, unreadCount } = config.dataset;
    soundUrl = config.dataset.soundUrl || null;

    setUnreadCount(unreadCount || 0);

    document.addEventListener('notifications:unread-sync', (event) => {
        setUnreadCount(event.detail?.count ?? 0);
    });

    if (userId && window.Echo) {
        try {
            window.Echo
                .private(`App.Models.User.${userId}`)
                .listen('.notification.created', (payload) => {
                    const notification = payload?.notification;

                    if (!notification) {
                        return;
                    }

                    if (!notification.read) {
                        setUnreadCount(currentUnread + 1);
                    }

                    playSound();

                    // Mentions reach the user as a toast only while the tab is
                    // in front of them; the inbox row is always written.
                    if (
                        TOASTED_TYPES.has(notification.type)
                        && document.visibilityState === 'visible'
                    ) {
                        const message = [notification.title, notification.body]
                            .filter(Boolean)
                            .join(' — ');
                        const toast = showToast(message, 'info');

                        if (toast && notification.url) {
                            toast.classList.add('cursor-pointer');
                            toast.addEventListener('click', () => {
                                window.location.href = notification.url;
                            });
                        }
                    }

                    document.dispatchEvent(new CustomEvent('notifications:received', {
                        detail: { notification },
                    }));
                });
        } catch (error) {
            console.warn('[Notifications] Realtime unavailable, using polling.', error);
        }
    }

    if (!countUrl) {
        return;
    }

    const poll = async () => {
        if (document.visibilityState !== 'visible') {
            return;
        }

        try {
            const response = await fetch(countUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();

            if (typeof data.unread_count !== 'undefined') {
                setUnreadCount(data.unread_count);
            }
        } catch (error) {
            // Offline or a transient failure: keep the last known count.
        }
    };

    setInterval(poll, 5 * 60 * 1000);

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            poll();
        }
    });
}
