<?php

/**
 * The nav bars are styled in resources/css/layout/navbar.css, which app.css
 * imports, so these assertions read both to survive a future refactor either
 * way.
 */
function navigationCss(): string
{
    return (string) file_get_contents(resource_path('css/app.css'))
        ."\n"
        .(string) file_get_contents(resource_path('css/layout/navbar.css'));
}

it('keeps the sticky feed tabs above media and card chrome', function () {
    $css = (string) file_get_contents(resource_path('css/bleep/feed.css'));

    expect($css)->toMatch('/\.feed-tabs \{[^}]*z-index: 40\b/s');
});

it('floats the bottom quick navigation above the safe area', function () {
    $css = navigationCss();

    expect($css)->toMatch(
        '/\.mobile-nav-strip \{[^}]*left: max\(0\.75rem, env\(safe-area-inset-left\)\);[^}]*'
        .'right: max\(0\.75rem, env\(safe-area-inset-right\)\);[^}]*'
        .'bottom: calc\(0\.75rem \+ env\(safe-area-inset-bottom\)\);[^}]*border-radius: 1rem;/s',
    );
});

it('keeps the logo free of the active button surface', function () {
    $css = navigationCss();

    expect($css)->toMatch(
        '/#app-navbar \.nav-brand,\s*\.compact-nav \.compact-nav__brand \{[^}]*background-color: transparent;[^}]*\}/',
    );

    expect($css)->toMatch(
        '/#app-navbar \.nav-brand:hover,\s*\.compact-nav \.compact-nav__brand:hover \{[^}]*background-color: color-mix\(/',
    );
});

it('gives compact icon links a pressable width', function () {
    $css = navigationCss();

    expect($css)->toMatch(
        '/\.compact-nav \.compact-nav__icon,\s*\.compact-nav \.nav-link \{[^}]*width: 2\.8rem;[^}]*min-width: 2\.8rem;[^}]*\}/',
    );
});

it('highlights the like control on hover', function () {
    $css = file_get_contents(resource_path('css/bleep/feed.css'));

    // The icon stays surface-free at rest, but hover and keyboard focus get a
    // red-tinted surface and red text like the comment and repost controls.
    expect($css)->not->toMatch('/\.like-btn:hover[^{]*\{[^}]*background-color:\s*transparent/s');

    expect($css)->toMatch(
        '/\.like-btn:hover,\s*\.like-btn:focus-visible \{/s',
    );

    expect($css)
        ->toContain('background-color: color-mix(in oklab, var(--color-error) 12%, transparent) !important;')
        ->toContain('color: #dc2626 !important;');
});
