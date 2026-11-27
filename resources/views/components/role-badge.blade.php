@props([
    'role' => null,
    'size' => 'sm',
    'showLabel' => false,
])

@php
    $role = is_string($role) ? strtolower($role) : null;

    $roles = [
        'admin' => [
            'icon' => 'sparkles',
            'label' => 'Admin',
            'description' => 'Platform administrator — can manage users, content, and settings.',
            'tone' => 'border border-amber-500/30 bg-amber-500/10 text-amber-500',
        ],
        'moderator' => [
            'icon' => 'sparkles',
            'label' => 'Moderator',
            'description' => 'Moderator — can review reports and help keep the community safe.',
            'tone' => 'border border-sky-500/30 bg-sky-500/10 text-sky-500',
        ],
    ];

    $sizes = [
        'xs' => ['icon' => 'w-3 h-3', 'text' => 'text-[8px]', 'pad' => 'gap-0.5 px-1 py-0.5'],
        'sm' => ['icon' => 'w-3.5 h-3.5', 'text' => 'text-[9px]', 'pad' => 'gap-1 px-1.5 py-0.5'],
        'md' => ['icon' => 'w-4 h-4', 'text' => 'text-[10px]', 'pad' => 'gap-1 px-1.5 py-0.5'],
        'lg' => ['icon' => 'w-5 h-5', 'text' => 'text-xs', 'pad' => 'gap-1 px-2 py-1'],
    ];

    $config = $roles[$role] ?? null;
    $sizing = $sizes[$size] ?? $sizes['sm'];
@endphp

@if ($config)
    <span
        {{ $attributes->class(['role-badge', $config['tone'], $sizing['pad']]) }}
        data-role-badge
        tabindex="0"
        role="button"
        aria-expanded="false"
        aria-label="{{ $config['label'] }}. {{ $config['description'] }}"
    >
        <i data-lucide="{{ $config['icon'] }}" class="{{ $sizing['icon'] }} shrink-0" aria-hidden="true"></i>

        @if ($showLabel)
            <span class="{{ $sizing['text'] }} font-bold uppercase tracking-wide">{{ $config['label'] }}</span>
        @endif

        <span class="role-tooltip card card-compact border border-base-300 bg-base-100 text-base-content shadow-2xl" role="tooltip">
            <span class="card-body gap-1 p-3">
                <span class="role-tooltip-title">{{ $config['label'] }}</span>
                <span class="role-tooltip-body">{{ $config['description'] }}</span>
            </span>
        </span>
    </span>
@endif
