/**
 * Page-based notification inbox.
 *
 * Rows are fetched from the JSON inbox endpoint and rendered with a <template>.
 * Each row is a native <details> element, so expanding works without any
 * framework and stays keyboard accessible. Expanding marks the notification
 * read; notifications with a destination expose a single navigation button.
 */
const root = document.getElementById('notifications-page');

if (root) {
    initInbox(root);
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function refreshIcons(container) {
    if (!container) {
        return;
    }

    if (window.createLucideIcons) {
        window.createLucideIcons(container);
    } else if (window.lucide?.createIcons) {
        window.lucide.createIcons({ root: container });
    }
}

function initInbox(container) {
    const list = container.querySelector('[data-notification-list]');
    const template = document.getElementById('notification-row-template');
    const loading = container.querySelector('[data-notification-loading]');
    const empty = container.querySelector('[data-notification-empty]');
    const error = container.querySelector('[data-notification-error]');
    const retry = container.querySelector('[data-notification-retry]');
    const loadMore = container.querySelector('[data-notification-load-more]');
    const markAll = container.querySelector('[data-notification-mark-all]');

    if (!list || !template) {
        return;
    }

    const {
        inboxUrl,
        filter = 'all',
        readUrlTemplate,
        readAllUrl,
    } = container.dataset;

    let nextPage = 1;
    let hasMore = true;
    let loadingPage = false;

    const syncCount = (value) => {
        if (typeof value !== 'number' || Number.isNaN(value)) {
            return;
        }

        document.dispatchEvent(new CustomEvent('notifications:unread-sync', {
            detail: { count: value },
        }));

        document.dispatchEvent(new CustomEvent('notifications:unread-updated', {
            detail: { count: value },
        }));
    };

    const setHidden = (element, hidden) => {
        if (element) {
            element.hidden = hidden;
        }
    };

    const setLoading = (value) => {
        setHidden(loading, !value);
    };

    const setEmpty = (value) => {
        setHidden(empty, !value);
    };

    const setError = (value) => {
        setHidden(error, !value);
    };

    const setLoadMore = (value) => {
        if (!loadMore) {
            return;
        }

        loadMore.hidden = !value;
        loadMore.disabled = !value;
    };

    const readUrl = (id) => String(readUrlTemplate).replace('__ID__', encodeURIComponent(id));

    const queueRead = (id) => {
        try {
            fetch(readUrl(id), {
                method: 'POST',
                keepalive: true,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
            }).catch(() => {});
        } catch (readError) {
            // Navigation is more important than the read receipt.
        }
    };

    const markRead = async (node, id) => {
        if (node.dataset.notificationRead === '1') {
            return;
        }

        node.dataset.notificationRead = '1';
        node.classList.remove('bg-primary/5');

        const dot = node.querySelector('[data-row-unread]');
        if (dot) {
            dot.hidden = true;
        }

        try {
            const response = await fetch(readUrl(id), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            syncCount(Number(data.unread_count));
        } catch (readError) {
            // The row stays read locally; the next page load will reconcile.
        }
    };

    const buildRow = (item) => {
        const node = template.content.firstElementChild.cloneNode(true);

        node.dataset.notificationId = item.id;
        node.dataset.notificationRead = item.read ? '1' : '0';

        if (!item.read) {
            node.classList.add('bg-primary/5');
        }

        const actor = node.querySelector('[data-row-actor]');
        const iconWrap = node.querySelector('[data-row-icon-wrap]');
        const icon = node.querySelector('[data-row-icon]');

        if (item.actor?.profile_picture_url) {
            if (actor) {
                actor.src = item.actor.profile_picture_url;
                actor.alt = item.actor.dname || item.actor.username || '';
                actor.hidden = false;
            }

            if (iconWrap) {
                iconWrap.hidden = true;
            }
        } else {
            if (actor) {
                actor.hidden = true;
            }

            if (iconWrap) {
                iconWrap.hidden = false;
            }

            if (icon) {
                icon.setAttribute('data-lucide', item.icon || 'bell');
            }
        }

        const title = node.querySelector('[data-row-title]');
        if (title) {
            title.textContent = item.title || 'Notification';
        }

        const preview = node.querySelector('[data-row-preview]');
        if (preview) {
            preview.textContent = item.body || item.category_label || '';
            preview.hidden = !preview.textContent;
        }

        const time = node.querySelector('[data-row-time]');
        if (time) {
            time.textContent = item.created_at_human || '';
            time.title = item.created_at_absolute || '';
        }

        const audience = node.querySelector('[data-row-audience]');
        if (audience && item.audience && item.audience !== 'user') {
            audience.textContent = item.audience_label || item.audience;
            audience.hidden = false;
        }

        const unread = node.querySelector('[data-row-unread]');
        if (unread) {
            unread.hidden = Boolean(item.read);
        }

        const body = node.querySelector('[data-row-body]');
        if (body) {
            body.textContent = item.body || '';
            body.hidden = !item.body;
        }

        const details = node.querySelector('[data-row-details]');
        const emptyNote = node.querySelector('[data-row-empty]');
        const rows = Array.isArray(item.details) ? item.details : [];

        if (details) {
            rows.forEach((row) => {
                const cell = document.createElement('div');
                cell.className = 'rounded-md border border-base-300 bg-base-100 px-3 py-2';

                const label = document.createElement('dt');
                label.className = 'text-[11px] font-semibold uppercase tracking-wide text-base-content/45';
                label.textContent = row.label;

                const value = document.createElement('dd');
                value.className = 'mt-0.5 break-words text-sm text-base-content/80';
                value.textContent = row.value;

                cell.append(label, value);
                details.append(cell);
            });
        }

        if (emptyNote) {
            // Social activity is fully described by the title/body; no need to
            // tell the reader there are "no further details".
            emptyNote.hidden = Boolean(item.is_social) || rows.length > 0 || Boolean(item.body);
        }

        const actorLink = node.querySelector('[data-row-actor-link]');

        if (actorLink && item.actor?.url) {
            actorLink.href = item.actor.url;
            actorLink.textContent = 'Visit their profile';
            actorLink.hidden = false;
        }

        const messageBtn = node.querySelector('[data-row-message]');

        if (messageBtn && item.can_message && item.actor?.id) {
            messageBtn.hidden = false;
            messageBtn.addEventListener('click', async () => {
                messageBtn.disabled = true;

                try {
                    const response = await fetch(item.message_url || '/chat/conversations/direct', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken(),
                        },
                        body: JSON.stringify({ user_id: item.actor.id }),
                    });

                    if (!response.ok) {
                        throw new Error('Unable to start conversation');
                    }

                    const data = await response.json();
                    const conversationId = data?.data?.id;

                    queueRead(item.id);
                    window.location.href = conversationId ? `/chat/${conversationId}` : '/chat';
                } catch {
                    messageBtn.disabled = false;
                }
            });
        } else if (messageBtn) {
            messageBtn.hidden = true;
        }

        const action = node.querySelector('[data-row-action]');
        const actionLabel = node.querySelector('[data-row-action-label]');

        if (action && item.requires_navigation && item.url) {
            action.href = item.url;
            action.hidden = false;

            if (actionLabel) {
                actionLabel.textContent = item.action_label || 'Open';
            }

            action.addEventListener('click', () => {
                queueRead(item.id);
            });
        } else if (action) {
            action.hidden = true;
        }

        node.addEventListener('toggle', () => {
            if (node.open) {
                markRead(node, item.id);
            }
        });

        return node;
    };

    const fetchPage = async (page) => {
        const url = new URL(inboxUrl, window.location.origin);
        url.searchParams.set('filter', filter);
        url.searchParams.set('page', String(page));

        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Notification request failed with ${response.status}`);
        }

        return response.json();
    };

    const load = async (page, { append = false } = {}) => {
        if (loadingPage) {
            return;
        }

        loadingPage = true;
        setError(false);
        setLoadMore(false);

        if (!append) {
            setLoading(true);
            setEmpty(false);
            list.replaceChildren();
        }

        try {
            const data = await fetchPage(page);
            const items = Array.isArray(data.notifications) ? data.notifications : [];

            items.forEach((item) => {
                list.append(buildRow(item));
            });

            nextPage = data.next_page ?? null;
            hasMore = Boolean(data.has_more);

            syncCount(Number(data.unread_count));

            if (!append) {
                setEmpty(items.length === 0);
            }

            setLoadMore(hasMore);
            refreshIcons(list);
        } catch (fetchError) {
            if (!append) {
                setError(true);
            }
        } finally {
            loadingPage = false;
            setLoading(false);
        }
    };

    loadMore?.addEventListener('click', () => {
        if (nextPage !== null && hasMore) {
            load(nextPage, { append: true });
        }
    });

    retry?.addEventListener('click', () => {
        load(1);
    });

    markAll?.addEventListener('click', async () => {
        markAll.disabled = true;

        try {
            const response = await fetch(readAllUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
            });

            if (!response.ok) {
                throw new Error('Unable to mark all as read');
            }

            list.querySelectorAll('[data-notification-row]').forEach((row) => {
                row.dataset.notificationRead = '1';
                row.classList.remove('bg-primary/5');

                const dot = row.querySelector('[data-row-unread]');
                if (dot) {
                    dot.hidden = true;
                }
            });

            syncCount(0);
        } catch (markError) {
            markAll.disabled = false;
        }
    });

    document.addEventListener('notifications:unread-updated', (event) => {
        const count = Number(event.detail?.count || 0);

        if (markAll) {
            markAll.classList.toggle('hidden', count === 0);
            markAll.disabled = count === 0;
        }
    });

    document.addEventListener('notifications:received', (event) => {
        const item = event.detail?.notification;

        if (!item) {
            return;
        }

        if (filter === 'unread' && item.read) {
            return;
        }

        if (filter === 'staff' && !['moderator', 'admin'].includes(item.audience)) {
            return;
        }

        if (list.querySelector(`[data-notification-id="${item.id}"]`)) {
            return;
        }

        list.prepend(buildRow(item));
        setEmpty(false);
        refreshIcons(list);
    });

    load(1);
}
