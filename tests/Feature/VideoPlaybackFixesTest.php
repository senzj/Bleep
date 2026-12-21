<?php

use App\Models\User;
use App\Models\UserPreferences;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('repairs the remembered-position default and allows decimal hold speeds', function () {
    $migrationPath = database_path('migrations/2026_12_16_000001_repair_video_playback_preferences.php');

    expect(File::exists($migrationPath))->toBeTrue();

    $migration = file_get_contents($migrationPath);

    expect($migration)
        ->toContain('remember_media_position')
        ->toContain('->default(true)')
        ->toContain('->change()')
        ->toContain("decimal('video_hold_speed'")
        ->toContain("update(['remember_media_position' => true])");
});

it('stores decimal video hold speeds and defaults to the top tier', function () {
    $defaults = UserPreferences::defaults();

    expect($defaults['video_hold_speed'])->toBe(4)
        ->and($defaults['remember_media_position'])->toBeTrue();

    $user = User::factory()->create();
    $preferences = $user->preferences()->create([
        ...$defaults,
        'video_hold_speed' => 3.5,
    ])->fresh();

    expect($preferences->video_hold_speed)->toBe(3.5);
});

it('wires the shared duration speed tiers into the player and preferences', function () {
    $ratesPath = resource_path('js/bleep/posts/media/video/rates.js');

    expect(File::exists($ratesPath))->toBeTrue();

    $rates = file_get_contents($ratesPath);
    $settings = file_get_contents(resource_path('js/bleep/posts/media/video/controls/settings.js'));
    $gestures = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));
    $preferences = file_get_contents(resource_path('views/settings/preferences.blade.php'));

    expect($rates)
        ->toContain('maxRateForDuration')
        ->toContain('600')
        ->toContain('1800')
        ->toContain('3600')
        ->toContain('3.5')
        ->toContain('4');

    expect($settings)
        ->toContain("from '../rates.js'")
        ->toContain('maxRateForDuration')
        ->toContain('3.5')
        ->toContain('4');

    expect($gestures)
        ->toContain("from '../rates.js'")
        ->toContain('maxRateForDuration(video.duration)');

    expect($preferences)
        ->toContain('value="2"')
        ->toContain('value="3"')
        ->toContain('value="3.5"')
        ->toContain('value="4"');
});

it('saves and restores chat video positions and handles reloads robustly', function () {
    $persistence = file_get_contents(resource_path('js/bleep/posts/media/video/persistence.js'));
    $chatVideo = file_get_contents(resource_path('js/vue/Chat/components/media/Video.vue'));

    expect($persistence)
        ->toContain("addEventListener('visibilitychange'")
        ->toContain("addEventListener('loadeddata'")
        ->toContain('positionRestoreRetry')
        ->toContain("addEventListener('beforeunload'")
        ->toContain('savePosition');

    expect($chatVideo)
        ->toContain('import { bindPersistence')
        ->toContain('saveVideoPosition(video)')
        ->toContain('bindPersistence(video)');
});

it('offers continue watching or play from start when a saved position is restored', function () {
    $persistence = file_get_contents(resource_path('js/bleep/posts/media/video/persistence.js'));
    $resume = file_get_contents(resource_path('js/bleep/posts/media/video/controls/resume.js'));
    $controls = file_get_contents(resource_path('js/bleep/posts/media/video/controls/index.js'));
    $autoplay = file_get_contents(resource_path('js/bleep/posts/media/video/autoplay.js'));
    $modal = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    expect($persistence)
        ->toContain("new CustomEvent('bleep:video-position-restored'")
        ->toContain('detail: { position: saved }');

    expect($controls)
        ->toContain("import { resume } from './resume.js'")
        ->toContain('resume, gestures');

    expect($resume)
        ->toContain('Continue watching')
        ->toContain('Play from start')
        ->toContain('data-video-resume')
        ->toContain("addEventListener('bleep:video-position-restored'")
        ->toContain("video.dataset.resumeChoice = '1'")
        ->toContain('video.currentTime = 0')
        ->toContain("video.dataset.policyPause = '1'")
        ->toContain("continueBtn?.addEventListener('pointerup'")
        ->toContain("restartBtn?.addEventListener('pointerup'")
        ->toContain("video.addEventListener('play', () =>");

    expect($autoplay)
        ->toContain("video.dataset.resumeChoice === '1'");

    expect($modal)
        ->toContain('resumeChoice')
        ->toContain('data-video-resume');

    expect($css)
        ->toContain('.bleep-video-resume')
        ->toContain('.bleep-video-resume__continue')
        ->toContain('.bleep-video-resume__restart')
        ->toMatch('/\.bleep-video-resume \{[^}]*position: absolute;[^}]*display: none;/s')
        ->toMatch('/\.bleep-video-resume__restart \{[^}]*position: absolute;[^}]*bottom: calc\(4\.75rem \+ env\(safe-area-inset-bottom\)\)/s');
});

it('keeps NSFW video positions when the cover hides and reveals media again', function () {
    $nsfw = file_get_contents(resource_path('js/bleep/posts/nsfw.js'));

    expect($nsfw)
        ->toContain('function clearDeferred')
        ->toContain('if (!video.paused)')
        ->toContain("video.dataset.policyPause = '1'")
        ->toContain('video.pause()')
        ->not->toContain('video.currentTime = 0')
        ->not->toContain("removeAttribute('data-volume-initialized')")
        ->not->toContain("video.removeAttribute('src')")
        ->toContain('window.requestVideoLoad?.(first, { priority: true })');
});

it('decodes and caches seek preview frames at the requested time', function () {
    $timeline = file_get_contents(resource_path('js/bleep/posts/media/video/controls/timeline.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    expect($timeline)
        ->not->toContain('fastSeek')
        ->toContain('captureFrame')
        ->toContain('frameCache')
        ->toContain('FRAME_STEP')
        ->toContain('previewVideo.currentTime = target')
        ->toContain("addEventListener('pointerenter'")
        ->toContain('seekToken')
        ->toContain('syncPreviewSource')
        ->toContain('previewVideo.dataset.previewSrc');

    expect($css)
        ->toContain('.bleep-video-preview__frame')
        ->toMatch('/\.bleep-video-preview video \{[^}]*opacity:\s*0;/s')
        ->not->toMatch('/\.bleep-video-preview video \{[^}]*display:\s*none;/s');
});

it('keeps fullscreen gestures, indicators and seek controls working for adopted videos', function () {
    $modal = file_get_contents(resource_path('js/bleep/modals/mediamodal.js'));
    $gestures = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));
    $css = file_get_contents(resource_path('css/bleep/media/video.css'));

    expect($modal)->toContain("videoStage.classList.add('bleep-video-shell')");

    expect($gestures)
        ->toContain('attachOverlay(feedback)')
        ->toContain("addEventListener('contextmenu'")
        ->toContain('holding || pressHadHold');

    expect($css)
        ->toContain('#media-modal-video-stage:fullscreen')
        ->toContain('touch-action: manipulation')
        ->toContain('user-select: none');
});

it('moves the post and comment more-actions controls away from video overlay buttons', function () {
    $bleep = file_get_contents(resource_path('views/components/bleep.blade.php'));
    $comments = file_get_contents(resource_path('js/vue/Bleeps/comments/component/Card.vue'));
    $actions = file_get_contents(resource_path('js/vue/Chat/components/messages/MessageActions.vue'));

    expect(strpos($bleep, '<x-dropdown.action') < strpos($bleep, 'Timestamp - desktop only'))->toBeTrue();
    expect($bleep)
        ->not->toContain('pr-14')
        ->toContain('<div class="flex items-start gap-3">');

    expect(strpos($comments, '<DropdownMenu') < strpos($comments, 'class="text-xs text-base-content/50 comment-date"'))->toBeTrue();

    expect(strpos($actions, 'aria-label="More actions"') < strpos($actions, 'aria-label="Add reaction"'))->toBeTrue();
});

it('offers the volume slider on mobile and iOS instead of muting only', function () {
    $volume = file_get_contents(resource_path('js/bleep/posts/media/video/controls/volume.js'));

    expect($volume)
        ->not->toContain('levelLocked')
        ->not->toContain('isIOS')
        ->not->toContain('panel?.remove()')
        ->toContain("toggleBtn?.addEventListener('click', () => setOpen(!open))")
        ->toContain('bleep-video-volume-slider');
});

it('resumes playback after a fullscreen seek or skip instead of reloading', function () {
    $autoplay = file_get_contents(resource_path('js/bleep/posts/media/video/autoplay.js'));
    $timeline = file_get_contents(resource_path('js/bleep/posts/media/video/controls/timeline.js'));
    $gestures = file_get_contents(resource_path('js/bleep/posts/media/video/controls/gestures.js'));

    expect($autoplay)
        ->toContain('playbackIntent')
        ->toContain('resumeAfterSeek')
        ->toContain("video.addEventListener('seeking'")
        ->toContain("video.addEventListener('seeked'")
        ->toContain('video.play().catch(() => {})');

    // Seeking and skipping assign currentTime, so the playback policy above is
    // the single place that restores playback without rebuilding the viewer.
    expect($timeline)->toContain('video.currentTime =');
    expect($gestures)->toContain('video.currentTime = clamp(');
});

it('shrinks a scrolled-past video into a tappable closable mini player', function () {
    $visibility = file_get_contents(resource_path('js/bleep/posts/media/visibility.js'));
    $css = file_get_contents(resource_path('css/bleep/media/mini-player.css'));

    expect($visibility)
        ->toContain('promote(media, { compact: true })')
        ->toContain('bleep-mini-player--compact')
        ->toContain('function postIdFor')
        ->toContain('window.location.href = `/bleeps/${encodeURIComponent(bleepId)}`')
        ->toContain('bleep-mini-close')
        ->toContain('media.pause()');

    expect($css)
        ->toContain('.bleep-mini-player--compact')
        ->toContain('max-height: 7rem')
        ->toContain('.bleep-mini-close');
});

it('lists every css and js asset in the vite config', function () {
    $vite = file_get_contents(base_path('vite.config.js'));

    $assets = collect([...File::allFiles(resource_path('css')), ...File::allFiles(resource_path('js'))])
        ->filter(fn ($file) => in_array($file->getExtension(), ['css', 'js'], true))
        ->map(fn ($file) => Str::after(str_replace('\\', '/', $file->getPathname()), str_replace('\\', '/', base_path()).'/'))
        ->sort()
        ->values();

    expect($assets)->not->toBeEmpty();

    $missing = $assets->filter(fn ($asset) => ! str_contains($vite, "'{$asset}'"))->values();

    expect($missing->all())->toBe([]);
});
