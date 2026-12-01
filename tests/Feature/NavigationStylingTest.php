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
