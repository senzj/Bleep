export const VISIBILITY_ICONS = {
    everyone: 'globe',
    followers: 'users',
    only_me: 'lock',
};

export function renderVisibilityIcon(container, visibility, iconClass = 'w-5 h-5') {
    if (!container) return;

    const iconName = VISIBILITY_ICONS[visibility] || VISIBILITY_ICONS.everyone;
    if (container.dataset.visibilityIcon === iconName) return;

    container.dataset.visibilityIcon = iconName;
    container.innerHTML = `<i data-lucide="${iconName}" class="${iconClass}"></i>`;
    window.renderLucideIcons?.(container);
}
