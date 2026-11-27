@auth
    {{-- Floating compact navigation. The full navbar is hidden by body.nav-compact
         and these clusters take over the top of the viewport. The centre of the
         row is intentionally left empty so page tabs can rise into it. --}}

    {{-- Left cluster: App Icon and primary navigation --}}
    <div id="compact-nav" class="compact-nav" aria-hidden="true">
        <div class="compact-nav__cluster compact-nav__cluster--left hidden lg:flex">
            {{-- App Icon --}}
            <a href="{{ route('home') }}" class="compact-nav__brand btn btn-ghost rounded-lg" aria-current="{{ request()->routeIs('home') ? 'page' : 'false' }}" aria-label="Bleep home">
                <img src="{{ asset('Bleep_Icon.png') }}" alt="Bleep Logo" class="h-8 w-8">
            </a>

            {{-- Primary navigation --}}
            <nav class="compact-nav__links flex items-center gap-1" aria-label="Primary">
                <x-include.navlinks />
            </nav>
        </div>

        {{-- Right cluster: notifications and user profile --}}
        <div class="compact-nav__cluster compact-nav__cluster--right hidden lg:flex">
            {{-- Notification icon --}}
            <x-notifications.bell />

            {{-- User profile --}}
            <div class="compact-nav__profile nav-profile flex items-center">
                <x-include.userprofile />
            </div>
        </div>

        {{-- Phones/tablets use the single bottom-right menu button rendered
             by the mobile nav component, so the compact row has no mobile
             controls and never overlaps the page tabs. --}}
    </div>
@endauth
