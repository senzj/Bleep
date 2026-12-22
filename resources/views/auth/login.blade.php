@push('scripts')
    @vite('resources/js/auth/login.js')
@endpush

<x-layout>
    <x-slot:title>
        Sign In
    </x-slot:title>

    {{-- Natural flow instead of a viewport-height hero: on a phone the card
         scrolls instead of being clipped, and the bottom padding keeps the
         last links clear of the floating menu button. --}}
    <div class="flex w-full items-start justify-center px-0 py-4 pb-24 sm:items-center sm:py-8 sm:pb-10">
        <div class="flex w-full max-w-md flex-col px-4">
            <div class="card w-full bg-base-100 shadow-xl">
                <div class="card-body p-6 sm:p-8">
                    <h1 class="text-2xl sm:text-3xl font-bold text-center mb-4 sm:mb-6">Welcome Back</h1>

                    <form method="POST" action="/login" data-loading-curtain-trigger="Signing in">
                        @csrf

                        {{-- Username --}}
                        <div class="mb-4">
                            <label class="floating-label">
                                <input type="text"
                                       name="username"
                                       placeholder="Username"
                                       value="{{ old('username') }}"
                                       class="input input-bordered w-full @error('username') input-error @enderror"
                                       required
                                       autofocus>
                                <span>Username</span>
                            </label>
                            @error('username')
                                <div class="label">
                                    <span class="label-text-alt text-error text-xs">{{ $message }}</span>
                                </div>
                            @enderror
                        </div>

                        {{-- Password --}}
                        <div class="mb-4">
                            <label class="floating-label relative">
                                <input type="password"
                                       id="login_password"
                                       name="password"
                                       placeholder="Password"
                                       class="input input-bordered w-full pr-10 @error('password') input-error @enderror"
                                       required>
                                <span>Password</span>
                                <button type="button"
                                        id="toggle_login_password"
                                        class="absolute right-3 top-1/2 -translate-y-1/2 text-base-content/50 hover:text-base-content transition-colors"
                                        aria-label="Toggle password visibility">
                                    <i data-lucide="eye" class="w-5 h-5" id="login_eye_icon"></i>
                                    <i data-lucide="eye-off" class="w-5 h-5 hidden" id="login_eye_off_icon"></i>
                                </button>
                            </label>
                            @error('password')
                                <div class="label">
                                    <span class="label-text-alt text-error text-xs">{{ $message }}</span>
                                </div>
                            @enderror
                        </div>

                        {{-- One checkbox: staying signed in and accepting the policies.
                             Checked by default; the member can opt out manually. --}}
                        <div class="form-control mb-4">
                            <label class="label cursor-pointer items-start justify-start gap-2">
                                <input type="checkbox"
                                       id="login_remember"
                                       name="remember"
                                       value="1"
                                       class="checkbox checkbox-sm mt-0.5 shrink-0"
                                       checked>
                                <span class="label-text min-w-0 break-words text-xs leading-snug">Keep me signed in</span>
                            </label>
                            {{-- The policy links sit on their own wrapping line so a
                                 narrow phone cannot push the checkbox row sideways. --}}
                            <p class="mt-1 min-w-0 break-words pl-7 text-xs leading-snug text-base-content/70">
                                By signing in you accept the
                                <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" class="link link-primary">Terms</a>,
                                <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="link link-primary">Privacy</a> and
                                <a href="{{ route('legal.cookies') }}" target="_blank" rel="noopener" class="link link-primary">Cookie</a> policies.
                            </p>
                        </div>

                        {{-- Submit Button --}}
                        <div class="form-control">
                            <button type="submit" class="btn btn-primary w-full">
                                <i data-lucide="log-in" class="w-4 h-4 mr-2"></i>
                                Sign In
                            </button>
                        </div>
                    </form>

                    <div class="divider my-4 sm:my-6">OR</div>
                    <p class="text-center text-sm">
                        Don't have an account?
                        <a href="{{ route('register') }}" class="link link-primary font-medium">Create account</a>
                    </p>
                    <p class="mt-2 text-center text-sm">
                        Want to Share your thoughts anonymously?
                        <a href="{{ route('bulletin.index') }}" class="link link-hover font-medium">Read the bulletin board</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</x-layout>
