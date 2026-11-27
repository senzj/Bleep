/**
 * Role badge tooltip.
 *
 * The trigger and its tooltip are rendered by the server (and by Vue), so the
 * handlers are delegated: live-replaced bleep cards keep working without
 * re-binding anything.
 *
 * Desktop shows the card on hover; touch devices have no hover, so a tap pins
 * it open. The card is moved to <body> while open and positioned in viewport
 * coordinates, which keeps it readable in narrow cards, near screen edges and
 * inside overflow-hidden ancestors.
 */
(() => {
    const TRIGGER = '[data-role-badge]';
    const OPEN_CLASS = 'is-open';
    const EDGE = 10;
    const GAP = 8;

    const canHover = () => window.matchMedia?.('(hover: hover)').matches ?? true;

    const tips = new WeakMap();
    let active = null;

    const tipFor = (badge) => {
        if (!tips.has(badge)) {
            tips.set(badge, badge.querySelector('.role-tooltip'));
        }

        return tips.get(badge);
    };

    const place = (badge, tip) => {
        const badgeRect = badge.getBoundingClientRect();
        const tipRect = tip.getBoundingClientRect();

        let left = badgeRect.left + badgeRect.width / 2 - tipRect.width / 2;
        left = Math.max(EDGE, Math.min(left, window.innerWidth - tipRect.width - EDGE));

        let top = badgeRect.bottom + GAP;
        if (top + tipRect.height > window.innerHeight - EDGE) {
            top = Math.max(EDGE, badgeRect.top - tipRect.height - GAP);
        }

        tip.style.left = `${Math.round(left)}px`;
        tip.style.top = `${Math.round(top)}px`;
    };

    const hide = (badge) => {
        const tip = tipFor(badge);

        badge.classList.remove(OPEN_CLASS);
        badge.setAttribute('aria-expanded', 'false');

        if (tip) {
            tip.classList.remove(OPEN_CLASS);

            if (tip.parentElement !== badge) {
                badge.appendChild(tip);
            }
        }

        if (active === badge) {
            active = null;
        }
    };

    const hideAll = () => {
        document.querySelectorAll(TRIGGER).forEach(hide);
        active = null;
    };

    const show = (badge) => {
        const tip = tipFor(badge);

        if (!tip || active === badge) {
            return;
        }

        hideAll();

        active = badge;
        badge.classList.add(OPEN_CLASS);
        badge.setAttribute('aria-expanded', 'true');

        document.body.appendChild(tip);
        tip.classList.add(OPEN_CLASS);
        place(badge, tip);
    };

    const toggle = (badge) => {
        if (badge.classList.contains(OPEN_CLASS)) {
            hide(badge);
        } else {
            show(badge);
        }
    };

    document.addEventListener('click', (event) => {
        const badge = event.target.closest?.(TRIGGER);

        if (!badge) {
            hideAll();
            return;
        }

        // The trigger usually sits inside the profile link.
        event.preventDefault();
        event.stopPropagation();

        if (canHover()) {
            show(badge);
        } else {
            toggle(badge);
        }
    });

    document.addEventListener('pointerover', (event) => {
        if (event.pointerType === 'touch') {
            return;
        }

        const badge = event.target.closest?.(TRIGGER);
        if (!badge || badge.contains(event.relatedTarget)) {
            return;
        }

        show(badge);
    });

    document.addEventListener('pointerout', (event) => {
        if (event.pointerType === 'touch') {
            return;
        }

        const badge = event.target.closest?.(TRIGGER);
        if (!badge || badge.contains(event.relatedTarget)) {
            return;
        }

        hide(badge);
    });

    document.addEventListener('focusin', (event) => {
        const badge = event.target.closest?.(TRIGGER);

        // Only keyboard focus opens the card; a tap focus is handled by click.
        if (badge && badge.matches(':focus-visible')) {
            show(badge);
        }
    });

    document.addEventListener('focusout', (event) => {
        const badge = event.target.closest?.(TRIGGER);

        if (badge) {
            hide(badge);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            hideAll();
            return;
        }

        const badge = event.target.closest?.(TRIGGER);
        if (!badge || (event.key !== 'Enter' && event.key !== ' ')) {
            return;
        }

        event.preventDefault();
        toggle(badge);
    });

    let frame = 0;

    const reposition = () => {
        if (!active || frame) {
            return;
        }

        frame = window.requestAnimationFrame(() => {
            frame = 0;

            if (!active) {
                return;
            }

            const tip = tipFor(active);
            if (tip) {
                place(active, tip);
            }
        });
    };

    window.addEventListener('resize', reposition);
    window.addEventListener('scroll', reposition, true);
})();
