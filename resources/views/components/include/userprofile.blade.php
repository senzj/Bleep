@props(['compact' => false])

@auth
    @php
        // Rendered in the full bar, the compact bar, the mobile strip and the
        // slide-over; ask the database once per page.
        $pendingRequestsCount = once(fn () => Auth::user()->followRequests()->where('status', 'pending')->count());
    @endphp

    {{-- Profile. `compact` renders an avatar-only trigger for the bottom bar. --}}
    <div class="dropdown dropdown-end {{ $compact ? 'dropdown-top' : 'w-full' }}"
         x-data
         @click="
             const rect = $el.getBoundingClientRect();
             const spaceBelow = window.innerHeight - rect.bottom;
             $el.classList.toggle('dropdown-top', spaceBelow < 250);
         ">
        <button tabindex="0" class="nav-profile-toggle flex items-center gap-3 {{ $compact ? 'justify-center rounded-full p-1' : 'px-3 py-2 shadow-lg border border-base-200/90 rounded-md bg-base-100/70 hover:bg-base-200 transition-colors cursor-pointer w-full' }}">
            {{-- Avatar --}}
            <div class="avatar shrink-0">
                <x-subcomponents.avatar :user="Auth::user()" :size="$compact ? 7 : 10" />
            </div>

            @unless ($compact)
                {{-- User Info --}}
                <div class="nav-profile-details text-left leading-tight">
                    <p class="font-semibold text-sm text-base-500">
                        {{ Auth::user()->dname }}
                    </p>
                    <p class="text-xs text-gray-500">
                        {{'@' . Auth::user()->username }}
                    </p>
                </div>

                {{-- three dot menu --}}
                <div class="nav-profile-more ml-auto">
                    <i data-lucide="more-vertical" class="w-4 h-4"></i>
                </div>
            @endunless
        </button>

        {{-- Dropdown Menu --}}
        <ul tabindex="0" class="dropdown-content z-1 shadow-lg bg-base-100 rounded-md {{ $compact ? 'w-56' : 'w-full min-w-56' }} border border-base-200 p-2 space-y-1 mt-2 mb-2">
            {{-- Profile --}}
            <li>
                <a href="{{ route('user.profile', ['username' => Auth::user()->username]) }}"
                    class="flex items-center gap-2 w-full px-3 py-2 text-sm text-base-content rounded-md hover:bg-base-200 transition">
                    <i data-lucide="user" class="w-4 h-4"></i>
                    <span>Profile</span>
                </a>
            </li>

            {{-- Follow Request --}}
            <li>
                <a href="{{ route('follow.requests') }}" class="flex items-center justify-between gap-2 w-full px-3 py-2 text-sm text-base-content rounded-md hover:bg-base-200 transition">
                    <div class="flex items-center gap-2">
                        <div class="relative">
                            <i data-lucide="user-plus" class="w-4 h-4"></i>
                            @if($pendingRequestsCount > 0)
                                <span class="absolute -top-1 -right-1 w-2 h-2 bg-red-500 rounded-full"></span>
                            @endif
                        </div>
                        <span>Follow Request</span>
                    </div>
                    @if($pendingRequestsCount > 0)
                        <span class="badge badge-sm badge-error text-white">{{ $pendingRequestsCount }}</span>
                    @endif
                </a>
            </li>

            {{-- Blocked Users --}}
            <li>
                <a href="{{ route('blocked.users') }}" class="flex items-center gap-2 w-full px-3 py-2 text-sm text-base-content rounded-md hover:bg-base-200 transition">
                    <i data-lucide="ban" class="w-4 h-4"></i>
                    <span>Blocked Users</span>
                </a>
            </li>

            {{-- Settings --}}
            <li>
                <a href="{{ route('settings') }}" class="flex items-center gap-2 w-full px-3 py-2 text-sm text-base-content rounded-md hover:bg-base-200 transition">
                    <i data-lucide="settings" class="w-4 h-4"></i>
                    <span>Settings</span>
                </a>
            </li>

            {{-- Admin Dashboard --}}
            @can('is_admin')
                <li>
                    <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2 w-full px-3 py-2 text-sm text-base-content rounded-md hover:bg-base-200 transition">
                        <i data-lucide="layout-dashboard" class="w-4 h-4"></i>
                        <span>Admin Dashboard</span>
                    </a>
                </li>
            @endcan

            {{-- Theme View --}}
            <li>
                <span class="text-xs text-base-content/70 inline-flex items-center gap-2 ml-3">
                    Theme:
                    <i data-lucide="sun" class="w-4 h-4 theme-current-icon"></i>
                    <span class="font-semibold theme-current-label">System</span>
                </span>
            </li>

            {{-- Logout --}}
            <li class="pt-1 border-t border-base-400/80">
                <form method="POST" action="/logout" class="w-full">
                    @csrf
                    <button type="submit"
                            class="flex cursor-pointer items-center gap-2 w-full px-3 py-2 text-sm text-red-600 rounded-md hover:bg-red-200 transition">
                        <i data-lucide="log-out" class="w-4 h-4"></i>
                        <span>Logout</span>
                    </button>
                </form>
            </li>
        </ul>
    </div>
@else
    <div class="flex items-center gap-2">
        <a href="{{ route('bulletin.index') }}" class="flex items-center gap-2 px-3 py-2 text-sm text-base-content rounded-md hover:bg-base-200 transition">
            <i data-lucide="scroll" class="w-4 h-4"></i>
            <span>Bulletin</span>
        </a>
        <a href="{{ route('login') }}" class="btn btn-primary btn-sm gap-2">
            <i data-lucide="log-in" class="w-4 h-4"></i>
            Sign In
        </a>

        <a href="{{ route('register') }}" class="btn btn-secondary btn-sm gap-2">
            <i data-lucide="user-plus" class="w-4 h-4"></i>
            Sign Up
        </a>
    </div>
@endauth
