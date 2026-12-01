{{-- One reusable policy reader for sign-up. Each consent checkbox opens this
     dialog; the Accept button stays disabled until the member reaches the end. --}}
<dialog id="policy-modal" class="modal">
    <div class="modal-box flex max-h-[88vh] w-11/12 max-w-2xl flex-col p-0">
        <header class="flex items-center justify-between gap-3 border-b border-base-300 px-5 py-4">
            <h2 id="policy-modal-title" class="text-lg font-semibold">Policy</h2>
            <form method="dialog">
                <button type="submit" class="btn btn-sm btn-circle btn-ghost" aria-label="Close">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </form>
        </header>

        <div id="policy-modal-scroll"
             class="min-h-0 flex-1 overflow-y-auto px-5 py-4 text-sm leading-relaxed text-base-content/80">
            <div data-policy-panel="terms" class="hidden space-y-6">
                <x-legal.terms />
            </div>
            <div data-policy-panel="privacy" class="hidden space-y-6">
                <x-legal.privacy />
            </div>
            <div data-policy-panel="cookies" class="hidden space-y-6">
                <x-legal.cookies />
            </div>
        </div>

        <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-base-300 px-5 py-4">
            <p class="text-xs text-base-content/60" data-policy-hint>Scroll to the end to accept.</p>
            <button type="button" class="btn btn-primary btn-sm" data-policy-accept disabled>Accept</button>
        </footer>
    </div>

    <form method="dialog" class="modal-backdrop">
        <button>close</button>
    </form>
</dialog>
