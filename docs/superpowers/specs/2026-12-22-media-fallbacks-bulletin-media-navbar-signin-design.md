# Design: Guest navbar Sign In color, Bulletin media polish, and missing-vs-error media fallbacks

Date: 2026-12-22
Status: Awaiting approval

## Intent and why

Three user-facing rough edges need fixing:

1. The guest **Sign In** button in the top navbar should have the same text color treatment as the login submit button.
2. Bulletin attachments (images, GIFs, videos, audio) should look deliberate and well-proportioned in notes, the note dialog, and composer/edit previews, without changing the pinned-paper note style or replacing native/custom players with new ones.
3. When media is broken, every surface should clearly distinguish **the file is missing** from **the file exists but failed to load**, instead of showing a broken element, a generic message, or hiding the attachment silently.

Success: a guest sees consistent auth-button text colors; bulletin media fits its note/dialog/preview at every note size; and image/video/audio failures show either a compact "not found" state (no retry) or an error state with a working Retry button across bleeps, comments, media viewer, chat, and bulletin.

## Goals

- Explicitly guarantee the guest navbar Sign In (and matching Sign Up) button text uses the theme's button content tokens.
- Improve Bulletin media sizing, cropping, alignment, and video/audio presentation in:
  - `StickyNote.vue` inline notes (all sizes, especially `1x1` / `2x1` strips and tall notes)
  - `NoteDialog.vue` expanded note
  - `NoteComposer.vue` and `EditNoteDialog.vue` attachment previews
  - `resources/css/bulletin.css`
- Provide two fallback states for image, video, and audio everywhere they appear:
  - **Missing** (HTTP 404 or 410): compact icon + `Image not found` / `Video not found` / `Audio not found`, no Retry.
  - **Error** (file present or status unknown/other failure/timeout): icon + `An error occurred while loading this media` + Retry button.
- Cover bleep posts (tiles, grids, NSFW-revealed media, custom video player, all audio variants), comments (media, comment audio, edit/reply previews), chat (image, video, audio, voice messages), Bulletin (inline, dialog, composer/edit previews), and the media viewer modal.

## Non-goals

- No new custom video/audio controls for Bulletin. Keep native audio controls and the inline muted video thumbnail with a play badge; keep the dialog's native video controls.
- No redesign of the Bulletin paper-note layout, board packing, colors, textures, reactions, or composer flow.
- No backend API or status-code changes; media endpoints already return 404 for missing/invalid files.
- No new dependencies, no upload limit/type changes, no audio-player variant changes.
- No edits to the user's existing uncommitted change in `resources/views/auth/login.blade.php`.
- No commits or pushes until the user approves.

## Constraints

- Laravel 12 / Blade / Vue 3 / Tailwind + daisyUI themes (`lofi` default, light/dark and others via theme switcher).
- The global media recovery script is loaded in `resources/js/app.js` and is also a Vite input; it must be safe if both load.
- The media viewer `#media-modal` is intentionally excluded from global recovery and owns its own media elements.
- Audio players (bleep `x-media.audio`, comment audio, chat audio/voice) often use a **hidden** `<audio class="hidden audio-element" preload="none" data-src="...">` whose `src` is assigned on play; it must not be treated as failed before anything is requested.
- Media elements are owned by Vue or vanilla scripts in some places, so injected fallback DOM must not break Vim/Vue patching, click/gesture handlers, or the NSFW reveal gate.

## Approaches

### 1. Sign In text color

- **A. Explicit token utilities on the guest auth buttons (chosen).** The source already renders Sign In as `btn btn-primary btn-sm gap-2` (same daisyUI classes as the login submit), and computed colors match today. Add explicit `text-primary-content` to Sign In and `text-secondary-content` to Sign Up in the desktop guest block, so the text color is pinned to the same theme token the login button uses even if inherited anchor/cascade styles change. Low risk, no CSS specificity fights.
- B. Override navbar anchor colors in `navbar.css`. Rejected: adds a new CSS rule for a problem better solved at the button markup, and risks affecting other nav links.
- C. Change nothing. Rejected: the user reported a mismatch and wants it fixed; relying on implicit daisyUI computation is not a durable answer.

### 2. Bulletin media presentation

- **A. Sizing/layout polish only (chosen, per user).** Tune existing wrappers and classes in `StickyNote.vue`, `NoteDialog.vue`, the two composer/edit previews, and `bulletin.css`. Keep native audio controls, keep the inline video poster + play badge, keep the dialog's native video controls.
- B. Build custom Bulletin video/audio players. Rejected by user: too much scope and inconsistent with the note style.
- C. Rework Bulletin notes into a different card/media grid. Rejected: user wants to keep the paper-note layout.

### 3. Media fallbacks

- **A. Shared ES fallback helper + global DOM overlay for standard `<img>/<video>/<audio>` elements, plus viewer-module integration (chosen).** A new `resources/js/media/media-fallback.js` owns: kind detection, HTTP classification via `HEAD`, message/icon/button markup, overlay creation, cache-busting, and click/pointer isolation. `media-error-recovery.js` uses it to watch all standard media elements in the document (Blade + Vue surfaces). `mediamodal.js` imports the same helper for its own viewer-owned image/video elements. One implementation gives consistent text, icons, states, and retry behavior on every surface without adding fallback markup to every Blade/Vue template.
- B. Per-component Vue/Blade fallback components and per-component error refs. Rejected: duplicates state/message logic across ~10 components and still leaves vanilla Blade/JS players to handle separately.
- C. Backend placeholder responses/SVGs. Rejected: only handles missing files, not decode failures/timeouts on files that exist, and cannot offer Retry.

## Detailed design

### Part 1 — Guest navbar Sign In text color

Files:
- `resources/views/components/include/userprofile.blade.php` (guest `@else` block)
- optionally `resources/views/components/include/mobilenav.blade.php` for guest auth rows

Changes:
- Desktop guest buttons:
  - Sign In: `class="btn btn-primary btn-sm gap-2 text-primary-content"`
  - Sign Up: `class="btn btn-secondary btn-sm gap-2 text-secondary-content"`
- Mobile slide-out guest rows: Sign Up already has `bg-primary text-primary-content`; keep it, and ensure the Sign In row uses the same explicit content token if/when it is styled with a theme surface. Do not change its layout/semantics unless needed for token consistency.
- Leave logged-in profile dropdown and all other navbar styles unchanged.

### Part 2 — Bulletin media sizing and layout polish

#### Inline note (`StickyNote.vue` + `bulletin.css`)

- Keep `.bulletin-note__media` as the clickable/expandable media region, add `overflow: hidden`, `border-radius`, and `position: relative` (already relative) so fallback overlays and badges clip cleanly.
- Reserve a bounded media area:
  - Single-row notes (`1x1`, `2x1`): compact strip stays fixed height (`2.75rem` approximate; keep near current `2.5rem`), `flex: 0 0 auto`; images/video thumbnails use `object-fit: cover` so the strip is a clean edge-to-edge banner rather than a letterboxed sliver.
  - Taller notes (`h >= 2`): media region `flex: 1 1 50%; min-height: 0; max-height: 60%`; images/video thumbnails use `object-fit: contain` centered on a subtle tinted well (`rgb(0 0 0 / 0.08)`), keeping the whole attachment visible without pushing text/signature out.
  - Width-1 narrow notes and width-2 wide notes both fill width 100%; width-1 tall notes stay contained.
- Audio: native `<audio controls>` stays; give it `width: 100%; max-width: 100%; height: 2.25rem; padding: 0` inside a small rounded strip wrapper, vertically centered. Do not replace controls.
- Inline video: keep muted `preload="metadata"` poster (`#t=0.1`) with no controls. Replace the text `▶` with a centered circular play badge (lucide `Play` icon filled, `aria-hidden="true"`), `bg-black/60 text-white backdrop-blur-sm`, sized ~1.6rem (smaller ~1.25rem in single-row strip), positioned over the center of the media area. Add a subtle dark gradient or vignette on the thumbnail only if it improves badge contrast; no custom controls.
- Keep the existing line reservation logic in `StickyNote.vue` (`lines -= h >= 2 ? 4 : 2`) but verify it still yields readable text with the new strip height; adjust only if visual check shows clipping.

#### Note dialog (`NoteDialog.vue`)

- Wrap image/video/audio in a media container `.bulletin-dialog__media` below the note text:
  - `position: relative; width: 100%; margin-top: 0.75rem; display: flex; justify-content: center; overflow: hidden; border-radius: 0.75rem; background: color-mix(in srgb, currentColor 8%, transparent);`
  - Image: `max-height: 45dvh; width: auto; max-width: 100%; object-fit: contain; border-radius: 0.75rem;` centered.
  - Video: native controls, `max-height: 50dvh; width: auto; max-width: 100%; background: #000; border-radius: 0.75rem;`.
  - Audio: native controls, `width: 100%; padding: 0.5rem;` in a padded/rounded wrapper so it aligns with the dialog's padding.
- Ensures all media sits in one positioned wrapper (also needed for the shared fallback overlay).

#### Composer/edit previews (`NoteComposer.vue`, `EditNoteDialog.vue`)

- Use one consistent preview-row treatment in both:
  - Row remains `flex items-center gap-2 rounded-box border border-base-content/15 bg-base-100 p-2 min-w-0`.
  - Wrap the thumbnail/player in a **media-only** positioned wrapper so the fallback never covers the filename or Remove button:
    - Image thumb: wrapper `relative h-16 w-16 shrink-0 overflow-hidden rounded-lg border`; image fills it `h-full w-full object-cover`.
    - Video thumb: wrapper `relative h-16 w-24 shrink-0 overflow-hidden rounded-lg border`; video fills it `h-full w-full object-cover`, muted/playsinline/metadata, tiny centered play badge, no controls.
    - Audio: wrapper `relative min-w-0 flex-1` around the native `<audio controls class="w-full">`.
  - File name and Remove button remain outside the media wrapper (`min-w-0` truncation + `shrink-0` button), so an errored attachment can still be removed.
- Previews keep local blob URLs; errors on those show the generic error fallback (Retry re-attempts the blob), never "not found".

### Part 3 — Missing vs error media fallbacks

#### Shared helper: `resources/js/media/media-fallback.js`

Exports (names can be finalized during planning):

- `mediaKind(elementOrKind)`: `'image' | 'video' | 'audio'` from tag (`IMG`, `VIDEO`, `AUDIO`) or explicit kind.
- `classifyMediaFailure(url)`:
  - Returns `'missing'` when a `HEAD` request (same-origin, `credentials: 'same-origin'`, `cache: 'no-store'`) responds 404 or 410.
  - Returns `'error'` for any other HTTP status (including 403/5xx), network failure, or non-http(s) URLs (`blob:`, `data:`). Non-http URLs skip the request and resolve `'error'`.
- `fallbackCopy(kind, state)`:
  - Missing: `Image not found` / `Video not found` / `Audio not found`.
  - Error: `An error occurred while loading this media`.
- `createMediaFallback({ kind, state, onRetry, theme, compact })`:
  - Builds an overlay element with `data-media-fallback`, `data-media-fallback-state="missing|error"`, `data-media-fallback-kind="image|video|audio"`.
  - Adds a host class (e.g. `media-fallback-host`) to the parent so CSS can guarantee the parent is positioned and tall enough for the fallback to stay readable/tappable. Generic host floor `min-height: 3rem`; specific exceptions: Bulletin `1x1`/`2x1` strip and chat voice/audio rows keep a `2.25rem–2.5rem` floor (they must remain compact, and their note/bubble layout must not be blown out).
  - **Two layouts**: regular vertical stack (icon above message and Retry); **compact** layout selected by JS when the host is shorter than ~6rem or narrower than ~14rem (e.g. Bulletin single-row strips, chat voice rows, small comment thumbnails). Compact renders a single horizontal row (`flex-wrap` allowed): small icon, `text-[10px]`/`text-[11px]` tight-leading message, and, for errors, a compact Retry button (`btn btn-primary btn-xs h-6 min-h-0 px-1.5 text-[10px]`). This keeps icon, message, and Retry reachable at 2.5rem tall without requiring custom sizing per component beyond the host floor.
  - Classes (regular): `absolute inset-0 z-40 flex flex-col items-center justify-center gap-1.5 rounded-[inherit] p-2 text-center text-base-content` plus a surface (`bg-base-200/95` or in viewer `bg-base-100/95 backdrop-blur-sm border border-base-300 shadow-lg max-w-xs mx-auto`). Uses theme tokens so it works in every daisyUI theme.
  - Compact classes: same overlay base with `flex-row flex-wrap gap-x-1.5 gap-y-0.5 p-1 text-center`.
  - Compact icon via `<i data-lucide="...">` (`image-off`, `video-off`, `music`, and `refresh-cw` for Retry); add missing icons (`ImageOff`, `VideoOff`, `Video`) to the vanilla icon registry. Icon is `aria-hidden="true"`; message is readable `text-xs font-medium leading-snug`; add `role="status"` for missing and `role="alert"` for error.
  - Error state renders a `type="button"` Retry button (regular: `btn btn-primary btn-xs gap-1 rounded-lg`; compact: smaller as above, lucide `refresh-cw`). Missing state renders no button.
  - On Retry click: `event.preventDefault(); event.stopPropagation(); onRetry()`. Overlay wrapper stops `click` and `pointerdown` propagation so clicking a fallback never opens the Bulletin dialog, triggers video play, or activates an NSFW/viewer click target. Overlay can be re-marked compact on host resize via `ResizeObserver` when available (optional enhancement; initial measurement is required).
  - Calls `window.createLucideIcons?.(overlay)` after insertion.
- `cacheBustUrl(url)`: preserves hash (`#t=0.1`) and appends/replaces `_retry=<timestamp>` query param using `URL`; falls back to the original string for invalid/blob URLs (blob retries just reassign the same URL).
- Shared overlay manager functions to show/update/remove fallback on an element (idempotent per element via `data-media-fallback-shown` or WeakMap state).

#### Global recovery: `resources/js/media/media-error-recovery.js`

- Add a one-time init guard (`window.__bleepMediaRecoveryReady` or module flag) so loading both through `app.js` and standalone Vite input cannot double-bind listeners/overlays.
- Keep selectors: watch `img, video, audio`; ignore `#media-modal` and `[data-media-error-ignore]`; keep `bleeps:media:hydrated` rescan and `MutationObserver` on added nodes and `src`/`data-src`/`data-media-src` attribute changes.
- Fix deferred detection:
  - Treat any media element with `preload="none"`, or with only `data-src`/`data-media-src` and no active `src`/`currentSrc`/`source[src]`, as deferred: attach listeners but do not arm the timeout until a load is actually requested. Arm on `loadstart`/`play` or a `src`/`data-src`/`data-media-src` mutation; keep ignoring `<source>` elements whose `src` is absent. This covers hidden `preload="none"` audio in custom players and chat voice messages (`:src` set but not loaded until play) and stops false timeout errors before anything is requested.
- On a real failure (`error` event from the media element, including a `<source>` with a real src; or timeout):
  - Immediately show the **error** state (`An error occurred while loading this media` + Retry) so feedback is instant and works even when the HEAD request is slow/offline.
  - Start async classification against the active URL; guard with element connectivity and current URL/token so a stale result cannot overwrite a newer load.
  - If classified **missing** (404/410), replace the overlay with the kind-specific **not found** state and remove Retry.
  - On timeout, classify the same way; a slow-but-existing file gets error + Retry, a 404/410 gets missing.
  - Clear `.media-pending` on the closest pending frame so the shimmer stops under the fallback; pause video/audio on failure.
- On load/success events (`load`, `loadedmetadata`, `loadeddata`, `canplay`, `playing`): remove overlay, clear failure flags/timers.
- Retry behavior:
  - IMG: restore original URL with cache-bust on `src`.
  - VIDEO: keep the existing queued path. For every `<source>` / video `src`, write the cache-busted URL to **both** the live `src` and `data-src`/`data-media-src` (whichever the element uses) before calling `window.reloadVideo(element)`. `reloadVideo` prefers the dataset URL, so updating it is what actually busts the cache; `reloadVideo` then sets `src`, removes the lazy data attributes, and re-queues the load itself. If `reloadVideo` is unavailable, set `src` on sources/video and call `load()`. The global watcher only retries elements it owns; viewer-owned elements are handled in `mediamodal.js`.
  - AUDIO: set `src` (and update `data-src` if it was the source) to the cache-busted URL and call `load()`; works for hidden custom-player audio elements and `preload="none"` voice messages; the player's existing listeners and the global success listener hide the overlay.
  - After retry, re-arm the timeout only once a source is active (immediately on `load()`, or on the next `loadstart`/`play` for deferred players).
- Vue re-render safety: overlay manager is idempotent; when scanning a failed element that is still in the error/missing state and is missing its overlay, restore the overlay (or at minimum guarantee overlay survives normal Vue patches because it is a sibling appended to the element's parent).
- For parent positioning: ensure the overlay parent is positioned (existing script adds `relative` when static); do not overwrite existing layout classes. For audio player shells and chat voice rows, the overlay covers the immediate parent wrapper; overlay has its own background/rounding so it remains readable.

#### Media viewer (`resources/js/bleep/modals/mediamodal.js`)

- Import shared helper from `../../media/media-fallback.js`.
- Update `clearMediaErrors()` to also remove `[data-media-fallback]` overlays inside the viewer and reset failure state.
- Image slides:
  - On image error (including adopted feed image), stop loader, hide/reset zoom state as needed, show a fallback overlay centered over `#media-modal-container` (or an overlay positioned inside the container) with kind = image.
  - Classify against `item.original || item.src`. 404/410 -> `Image not found`, no Retry; otherwise error + Retry.
  - Retry: clear error overlay/listeners, remove adoption if needed, set the viewer image `src` to `cacheBustUrl(item.src)`, restore `loading` state, and re-run the existing `reveal`/error handlers. Keep `navigationToken` guards so moving slides cancels stale errors/retries.
  - `reveal()` on successful load hides the fallback overlay.
- Video slides:
  - The viewer may adopt the feed's inline `<video>` into the stage and hide the base `#media-modal-video`. Track whichever element is active (base or adopted) and attach the `error` listener to that active element (also handle `<source>` if present); detach on slide change/close/release so stale listeners never fire. On failure pause the active video and show the viewer fallback over the video stage/container (kind = video).
  - Classify against `item.original || item.src`; 404/410 -> `Video not found` no Retry; otherwise error + Retry.
  - Retry: release the adopted inline video without resuming it, clear the overlay/listeners, set the base viewer `#media-modal-video`'s `src = cacheBustUrl(item.src)`, unhide it, call `load()`, attempt playback per existing behavior, and attach the error listener to the base element. This works whether the failure came from an adopted or base video.
  - Keep prev/next/close controls usable above the fallback (`z-50` controls; fallback lies inside the media container below them). Navigating to another slide clears the fallback and detaches the active listener.
- Audio is not rendered by the viewer today; no viewer audio changes needed. Global recovery remains excluded from `#media-modal` by selector.

#### Bulletin Vue components and other surfaces

- `StickyNote.vue` / `NoteDialog.vue`:
  - Remove `mediaFailed` hide-on-error refs/conditions. Render the media whenever `note.media_url` or `note.image_url` exists and let the shared fallback replace failed media visually. This keeps the fallback consistent and lets Retry work without Vue needing to re-mount the element.
  - Ensure the media element's immediate parent is the positioned media region/wrapper from Part 2 so the overlay sits over the attachment area only, not the note text/footer.
- Bleep posts (`x-media.tile`, `x-media.grid`, NSFW reveal, custom video, audio variants):
  - No template changes expected; the global watcher covers these elements. Tiles already have relative/overflow-hidden wrappers; skeleton is cleared on failure. Verify video overlay sits above custom controls (`z-40`) and Retry click does not toggle play.
- Comments (`Bleeps/comments/component/Media.vue`, `Card.vue`, `media/audio.vue`):
  - Covered by global watcher for inline image/video/audio, edit/reply previews, and hidden comment audio. Ensure fallback parent covers the media box (not the whole comment) — comment media wrapper is the immediate parent for img/video; audio overlay covers the audio player shell.
- Chat (`Chat/components/media/{Image,Video,Audio,VoiceMessage}.vue`):
  - Covered by global watcher. Ensure deferral fix handles hidden audio/voice `<audio preload="none">`; fallback covers image/video boxes and audio/voice rows with its own surface. No chat-specific custom controls.
- Composer/edit previews: covered by global watcher; blob URLs classify as error, Retry reassigns the same blob src.

## Accessibility and visual details

- Fallback messages use readable text on a solid-enough theme surface (`bg-base-200/95`) in all themes; icon and Retry align in a compact vertical stack suited to small tiles, strips, and chat rows.
- Retry is a real keyboard-focusable button; overlay click/pointer isolation prevents accidental parent activation. Missing state has no focus target.
- Icons are `aria-hidden`; message container is announced (`role="status"` for missing, `role="alert"` for error).
- Bulletin inline media remains keyboard-activatable (`role="button"`, `Enter`/`Space`), unchanged.

## What's left to the builder

- Exact class/CSS values (strip height, radii, gaps, icon sizes) can be tuned visually while keeping the layout decisions above.
- Decide whether to add the explicit token class to the mobile slide-out Sign In row based on whether it uses a theme surface; desktop guest Sign In/Sign Up are required.
- Keep message strings centralized in the shared helper so any copy tweak is one edit.
- Choose internal names/globals for the shared helper and overlay manager consistent with existing JS conventions (`window.bleep*` helpers where other modules expect globals).
- Preserve the direct-parent overlay constraint when adjusting Bulletin markup; avoid extra wrapper elements between `<img>/<video>/<audio>` and the positioned fallback surface.
- Verify `window.createLucideIcons` handles newly added icon names and that Lucide replaces `<i>` nodes inside the overlay without affecting Vue-owned siblings.

## Test and verification plan

Pest feature tests (static/source assertions follow existing `MediaViewerMarkupTest` / `NavigationStylingTest` patterns, plus HTTP tests):

1. Guest navbar renders the desktop guest Sign In with `btn-primary` + explicit `text-primary-content` and Sign Up with `btn-secondary` + `text-secondary-content`; existing login page remains unchanged.
2. Bulletin markup/CSS assertions:
   - `StickyNote.vue` / `bulletin.css` have single-row cover treatment, taller-note contain treatment, overflow-hidden media region, and play badge markup/icon.
   - `NoteDialog.vue` wraps media in the positioned dialog media container with the max-height/object-fit behavior.
   - `NoteComposer.vue` and `EditNoteDialog.vue` share the fixed-size preview treatment (image/video/audio) and remove-hide-on-error behavior is gone.
3. Media fallback assertions:
   - Shared helper contains both copy variants, icon mapping for image/video/audio, 404/410 classification to missing, non-http -> error, overlay click isolation, and missing state omits Retry.
   - `media-error-recovery.js` uses the shared helper, has the one-time guard, handles deferred hidden audio, classifies all media kinds, clears pending skeleton, stops media on failure, and retains success-event cleanup.
   - `mediamodal.js` imports/uses the helper, clears fallbacks on slide change/close, handles image and video errors with Retry, and keeps navigation tokens.
   - Vue components no longer hide Bulletin media on `@error` (no `mediaFailed` conditions), so fallback surfaces render.
4. HTTP endpoint checks (if not already covered): missing public-disk path for stream/image returns 404 and is classified missing (backend behavior unchanged; add coverage if absent).
5. Run affected Pest tests with `php artisan test --compact <files>` and run `vendor/bin/pint --dirty --format agent`.
6. Manual smoke check in browser for guest navbar buttons across themes, Bulletin notes at each size/dialog/composer, and simulated missing/failed media in bleeps, comments, chat, bulletin, and viewer (using a deleted/blocked file URL with DevTools throttling/offline for error path).

## Risks / trade-offs

- `HEAD` classification adds one network request per failure; only occurs on error and is guarded against stale responses.
- Injecting overlay DOM into Vue/Blade parents is framework-agnostic but must stay idempotent and propagation-safe; tests/visual checks cover Bulletin click-to-open and NSFW/video click targets.
- For hidden audio players, the overlay covers the custom player shell rather than the hidden `<audio>` itself; Retry updates the underlying audio source and relies on existing player listeners to resume. If a particular player does not recover in practice, the fallback still displays correctly and the plan should verify each audio surface.
- Audio/video timeouts still exist (45s); slow mobile networks will show the error+Retry state if a load exceeds the timeout, and a subsequent Retry can succeed.

## Addendum: HTML entity double-escaping fix

### Root cause
Blade `{{ }}` already HTML-escapes with `ENT_QUOTES` (producing `&#039;` for apostrophes). Four attributes wrapped values in `e()` again, so the raw HTML contained `&amp;#039;`. The browser decoded the attribute once to the literal text `&#039;`, and JavaScript then displayed that attribute value with `textContent`/input values, showing `&#039;` to the user instead of `'`.

Affected attributes:
- `resources/views/components/bleep.blade.php`: deferred NSFW `data-bleep-message` (read by `nsfw.js` and written to `.nsfw-message` via `textContent`).
- `resources/views/admin/users.blade.php`: edit-user `data-username`, `data-email`, `data-ban-reason` (read by `admin/users.js` into modal inputs).

### Fix
Use single Blade escaping (`{{ $value }}`) for these attributes; do not wrap them in `e()`. Keep the values as plain text attributes so the browser decodes them exactly once before JS reads them. No raw HTML output is introduced.

### Tests
`tests/Feature/HtmlEntityRenderingTest.php` verifies an NSFW bleep containing `I DON'T KNOW WHAT TO DO! I DON'T` renders `data-bleep-message` with single-escaped `&#039;` (not `&amp;#039;`), and an admin user with apostrophes in username/email/ban reason renders the edit-user data attributes the same way.
