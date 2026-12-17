# Bleep

Bleep started as a fork of the Laravel Chirper project and has grown into a small social network with short posts, profiles, follows, moderation tools, and real-time messaging.

It exists for a few reasons. It is a long-term learning project for Laravel, Vue, database design, and application security, and a hands-on platform for learning how to use AI effectively in modern software development. More personally, it was meant to be a digital space where friends and family could share their thoughts, say how they feel, and be heard, which is why anonymous posting exists. The product is also an experiment in UX-centred social software: smooth, clean interfaces with customizable themes, layouts, and personal preferences.

The application is a Blade-first Laravel monolith. Vue 3 is used for selected interactive areas (the chat interface and the comments modal) rather than for the whole frontend. There is no Inertia layer and no separate API SPA.

## Features

### Social

- Create, edit, and delete short posts ("bleeps"), with optional image, video, or audio attachments
- Owners can always edit or delete their own bleeps; comment and chat edit windows follow the shared content-window rules
- Anonymous posts and NSFW posts; guests see NSFW posts with the normal cover, and members control content visibility and blurring in preferences
- For You, Following, and Friends feed tabs with pagination and lazy loading
- Likes on bleeps, comments, and replies
- Comments, nested replies, comment editing/deleting, and comment media
- Reposts and tokenized share links
- Post view counts and soft-deleted posts
- User profiles with separate bleeps and reposts tabs
- Role and verified badges use an icon + colour pill, with a hover, focus, or tap tooltip that explains the role
- Follow/unfollow, follower and following lists, and follow requests for private profiles
- People discovery and user search
- Blocking and blocked-user management
- Reporting of bleeps and comments

### Media

- Image, video, and audio attachments with single-media, grid (up to 9 plus a `+N` tile), and inline player layouts; a bleep accepts up to four videos
- Audio durations are captured in the browser at upload time, with a lazy server fallback for older files
- Audio tags (title, artist, album, year, genre) are read in the browser and shown behind an info button; missing values read "Not provided by the user"
- Identical chat audio uploads reuse the stored file, and a larger, higher-quality copy replaces the old one without duplicating storage
- Five preset audio-player designs (classic card, slim player, pill, waveform card, and retro), selected in Preferences
- Custom video chrome on posts: play/pause, seek bar with cached frame previews, volume popover, collapsible playback-speed drawer, loop, picture-in-picture, and fullscreen
- Tap a video to play or pause, or press Space on desktop; holding fast-forwards and keeps the speed chip on screen for the whole hold, with ceilings by length: under 10 minutes caps at 2×, 10–30 minutes at 3×, 30–60 minutes at 3.5×, and an hour or more at 4×
- Seek-preview thumbnails decode and cache the exact requested frame, including after seeking to the end of a clip, while fullscreen and feed-adopted videos keep the seek bar, skip gestures and indicators
- Video autoplay follows your preference, and playback resumes where you stopped instead of restarting - including chat videos and videos on NSFW posts whose cover is hidden and revealed again; existing accounts get position memory enabled on update
- Resumed videos wait on a big **Continue watching** button with a small **Play from start** button above the control bar, so you choose between picking up where you left off and rewinding to zero
- Post, comment and chat more-actions controls stay clear of video overlay buttons
- Copy actions write to the clipboard inside the tap gesture and record shares in the background, so copying a chat message or share link stays instant on mobile
- Optional streaming media downloads with a live progress row instead of an apparently frozen browser download
- Drag-and-drop media onto the bleep composer, comment and reply forms, chat composer, and bulletin note editors, with the same drop hint everywhere
- Chat upload previews use square tiles so photos, videos and files line up instead of stretching into rectangles
- Full-screen media viewer with zoom, pan, double-tap zoom, wheel zoom, keyboard shortcuts, and swipe navigation
- Server-resized images: 640 px thumbnails for grids and an 1800 px copy for the viewer, generated once and cached on disk
- Feed playback pauses while the viewer is open and resumes after it closes
- NSFW covers with optional blurring instead of an age gate, and optional media downloads that save the original file

### Messaging

- Direct messages and group conversations
- Real-time message delivery, conversation updates, and online presence through Reverb
- Receipts use one check when sent and two checks when delivered; the seen state names every reader (up to eight, then `+N`) and follows each sender's latest message
- Reactions sit under the bubble, leaning right for other people's messages and left for your own, while the clock and receipt stay at the bottom
- One-to-one chats hide sender names, and unread conversations show a red count badge in the list
- @mentions in chat and comments, with a member-aware picker and notifications that deep-link to the message or comment
- Multi-select mode for forwarding several messages into another conversation
- Replies, reactions, editing, and soft deletion
- Reply previews that name the attached media type (Photo, Video, Voice message)
- One-to-one threads are limited to their two participants; former group members keep read-only history but cannot send, react or keep receiving live updates
- Image, video, audio, and recorded voice messages on uniform tiles; more than four attachments collapse into an expandable `+N` sheet
- Voice messages keep a capped bubble while the waveform fills with playback progress and the duration label stays readable
- Date-grouped media, files and links galleries that jump back to the source message and highlight it
- Theme presets plus one settings panel for nicknames, chat preferences and appearance
- Typing indicators
- Conversation search and user search when starting a chat

### Notifications

- Dedicated inbox page instead of a dropdown panel, with a live unread badge on the bell
- Rows load from a paginated JSON API and expand in place to show the full details
- Tap an expandable row to mark it read; actionable notifications show a single navigation button (view bleep, view profile, review security, open reports, open admin panel)
- Social, moderation, and account categories with all/unread/staff filters and a mark-all-read action
- Real-time inserts over Reverb with a polling fallback when Reverb is unavailable
- Links that resolve on the host you are browsing, and rows that link to the acting user's profile

### Interface

- Home uses three columns on the horizontal nav and two on the vertical nav, with the feed centred between a notes panel and a side panel
- The home side panel carries the admin banner, an Online now list of mutual friends and a Trending today placeholder
- System news and hosting notes appear as small expandable sticky notes for signed-in members, above the feed on phones
- Guests see the admin banner above the feed, and the banner never appears outside the home page
- One shared toast handles quick confirmations across the site
- The compact bottom nav uses the profile avatar dropdown instead of an overflow menu, with evenly spaced targets

### Accounts and privacy

- Custom session-based registration, login, and logout
- Username/email availability checks and a random username generator
- Profile editing with profile-picture upload and cropping
- Password changes for signed-in users
- Per-user preferences: theme, navigation layout, feed defaults, content visibility, notification sounds, and privacy options
- A single sign-in checkbox that keeps you signed in and accepts the policies, left checked by default and changed manually to opt out
- Sign-up policy readers whose Accept button unlocks only after scrolling to the end
- Remembered-device login, session/device revocation, and activity logs
- Progressive login/registration lockouts after repeated failures
- Bans and moderation strikes

### Administration

- Admin dashboard with chart data
- User management, roles, bans, and strikes
- Report review, dismissal, content removal, and reporter bans
- Session and remembered-device management
- Application logs and visit analytics
- Separate version logs and release histories for Bleep and the bulletin board

## Tech Stack

| Area | Technology |
| --- | --- |
| Backend | Laravel 13 (currently 13.40.0), PHP 8.3+ required, PHP 8.5 used locally and PHP 8.4 in CI/deployment |
| Frontend | Blade templates with Vue 3 islands, Alpine.js |
| Styling | Tailwind CSS v4 (CSS-first configuration) with DaisyUI themes |
| Build | Vite 7 with the Laravel Vite plugin |
| Realtime | Laravel Reverb, Laravel Echo, Pusher JS protocol |
| Database | MySQL (default application connection); in-memory SQLite for tests |
| Charts/icons | Chart.js, Lucide |
| Testing | Pest 4, PHPUnit 12 |
| Code style | Laravel Pint |
| Deployment | GitHub Actions building assets and uploading over FTP |

## Architecture

- `routes/web.php` contains the application's web routes and small internal JSON endpoints. There is no versioned public API.
- Controllers are grouped by domain: `Auth`, `Bleep`, `Chat`, `Admin`, plus social/settings controllers.
- `app/Services` holds reusable logic: `FeedService` (feed scopes and ordering), `MediaUploadService` (uploads and deletions), and `Chat\ChatMessageFormatter` (message payloads).
- `app/Services/System/Changelog` reads `resources/changelog.json`, which keeps a version log and release history for each product (Bleep and the bulletin board). Settings → System lists both logs, and the update announcement shows both current versions.
- Media delivery lives in `routes/stream.php`, registered outside the `web` middleware group so a long stream never holds the session lock. `MediaStreamController` streams audio and video with HTTP range support; `MediaImageController` generates and caches resized image copies under `storage/app/public/media-cache/{thumb|view}`. `app/Helpers/MediaPath.php` holds the shared path-safety check for both.
- Eloquent models cover posts, comments, follows, blocks, reports, preferences, conversations, messages, deliveries, reactions, and related records.
- Authorization uses `BleepPolicy`, `CommentsPolicy`, and the `is_admin` gate. Admin routes are protected with `can:is_admin`.
- `bootstrap/app.php` registers the global web middleware: timezone updates, ban checks, remembered-device checks, and progressive lockouts.
- Chat broadcasting is authorized in `routes/channels.php`; only active conversation members can join a conversation channel, and direct threads are limited to their two participants.
- Blade views live in `resources/views`. Reusable UI is in `resources/views/components`.
- Vue components live in `resources/js/vue`; `resources/js/app.js` mounts them only when the matching root element exists.
- `resources/js/ui/toast.js` owns the shared toast host and exposes `window.showToast()` for page scripts.
- Tailwind and DaisyUI are configured in `resources/css/app.css` with Tailwind v4's `@theme` and `@plugin` directives; page rules live in the `resources/css/{base,layout,components,bleep}` partials that `app.css` imports.
- `vite.config.js` lists every CSS and JS asset under `resources/css` and `resources/js` so the hashed build always includes the complete stylesheet and script set; deployment mirrors `public/build` and verifies `manifest.json`.

Request flow:

```text
Browser
  -> Blade page + mounted Vue island
  -> routes/web.php
  -> controller -> service/model -> MySQL
  -> Blade response, JSON response, or broadcast event -> Reverb -> Echo
```

## Requirements

- PHP 8.3 or newer with the usual Laravel extensions
- PHP GD for server-side image resizing (JPEG and PNG are required; WebP and EXIF support are recommended). Without GD, images are served at full size instead.
- Composer 2
- MySQL (the repository defaults to MySQL; tests use SQLite)
- Node.js 20.19+ or 22.12+ and npm (CI uses Node 22)
- Optional: a Reverb-compatible websocket setup for real-time chat

## Local Development

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
npm install
npm run build
composer run dev
```

On Windows PowerShell, use `copy .env.example .env` instead of `cp`.

`composer run dev` starts the Laravel server, queue worker, Reverb, and Vite concurrently. The application is then typically available at `http://localhost:8000`.

`composer run setup` is a shortcut that installs dependencies, creates `.env`, generates a key, migrates, installs npm packages, and builds assets. It does not create the public storage link, so run `php artisan storage:link` once after setup.

Configure the database in `.env` before migrating:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=bleep
DB_USERNAME=root
DB_PASSWORD=
```

Optional demo data can be loaded with `php artisan db:seed`. Do not run the demo seeder in production; it creates development accounts with known credentials.

### Realtime chat

`.env.example` defaults to `BROADCAST_CONNECTION=log`, which does not deliver live messages. For local real-time chat, configure Reverb and run it (already included in `composer run dev`):

```env
BROADCAST_CONNECTION=reverb
QUEUE_CONNECTION=database

REVERB_APP_ID=local-app-id
REVERB_APP_KEY=local-app-key
REVERB_APP_SECRET=local-app-secret
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
```

`REVERB_HOST` is used twice: the browser connects to it over WebSocket, while the server connects to the same host to publish events. A wildcard value such as `0.0.0.0` (or `::`) works for the listener but cannot be dialled by the broadcaster, so `config/broadcasting.php` resolves wildcard and empty hosts to `127.0.0.1` for the server-to-server connection. The websocket listener still binds to `REVERB_SERVER_HOST`, which defaults to `0.0.0.0`.

### Large media uploads

Uploading a 1 GB video is limited by PHP before Laravel ever sees the file. Raise the PHP and web-server limits, then restart PHP (and the web server if it has its own body limit):

```ini
; php.ini
upload_max_filesize = 2G
post_max_size = 2G
max_execution_time = 0
max_input_time = 0
memory_limit = 512M
```

```nginx
# nginx
client_max_body_size 2G;
```

```apache
# Apache
LimitRequestBody 2147483648
```

Useful checks:

```bash
php -i | grep -E "upload_max_filesize|post_max_size|max_execution_time"
php artisan about
```

Notes:

- `php artisan serve` is single-threaded; it is fine for small files but a large upload can make the rest of the app feel frozen. Use Laravel Herd, Sail, nginx + PHP-FPM, or another multi-process setup for real upload testing.
- On Windows, add the project and PHP temp folder to Microsoft Defender's exclusions; real-time scanning of a 1 GB temp file can add minutes.
- Files at or above `MEDIA_CHUNKED_UPLOAD_THRESHOLD_KB` (8 MB by default) use the resumable chunk uploader. Progress is stored in IndexedDB, so a refresh resumes from the last completed chunk instead of starting over.
- The application-level limit is set by `MEDIA_MAX_BLEEP_FILE_KB` and `MEDIA_MAX_CHAT_FILE_KB` (2 GB by default). Keep these at or below the PHP limits above.
- The media stream route sends `Accept-Ranges`, `ETag`, and `Last-Modified`, so browsers can seek videos and reuse cached bytes.
- Image attachments are delivered through `/media/image/{thumb|view}/{path}`. Resized copies are cached in `storage/app/public/media-cache/{thumb|view}` and reused until the source file changes, so that directory must stay writable. The cache is not cleaned automatically; prune it if disk use matters.



## Useful Commands

| Command | Purpose |
| --- | --- |
| `composer run dev` | Run server, queue worker, Reverb, and Vite |
| `composer run prodlocal` | Run a production-like local server without Vite |
| `npm run build` | Build frontend assets |
| `composer run test` | Clear config and run Pest |
| `php artisan test` | Run the test suite directly |
| `vendor/bin/pint` | Format PHP code |
| `npx skills list` | List installed project agent skills |
| `opencode mcp list` | Check configured MCP server connections |

## Testing

Pest is configured with `phpunit.xml` using an in-memory SQLite database. `RefreshDatabase` is enabled for feature tests, Vite is stubbed during tests, and the broadcasting connection is set to Reverb with test-only credentials so channel authorization can be exercised.

The current suite covers the public feed, bleep creation and deletion authorization, admin dashboard access, report moderation, private conversation channel authorization, media streaming and image resizing, the media viewer markup and skeleton placeholders, the like-button markup contract the optimistic icon relies on, the unlisted system credits page, and the separate Bleep and bulletin release logs. It also guards the chat interface (unread badges, hidden one-to-one sender names, reply media labels, receipt wording), the navigation layout and styling contracts, the merged sign-in consent flow, and guest access to NSFW posts. Run it with `php artisan test` before opening a pull request.

## Project Structure

```text
app/Http/Controllers/   Web and internal JSON controllers
app/Http/Middleware/    Ban, device, timezone, and lockout middleware
app/Helpers/            Small shared helpers such as the media path check
app/Models/             Eloquent models
app/Policies/           Post and comment authorization
app/Services/           Feed, media, and chat formatting services
app/Events/Chat/        Broadcast events
database/migrations/    Schema, consolidated into create migrations (no add/enable patches)
resources/changelog.json  Per-product version logs and release histories
resources/views/        Blade pages and components
resources/js/           Alpine, Vue islands, chat store, and page scripts
resources/css/          Tailwind v4 entry point plus base, layout, component and bleep partials
routes/web.php          Web and internal JSON routes
routes/stream.php       Media streaming and resized-image routes
routes/channels.php     Broadcast channel authorization
```

## Agent Development Tooling

This repository is set up for OpenCode. Behavioral guidelines for Laravel work are in `AGENTS.md`, MCP servers are declared in `opencode.json`, and project-level agent skills are installed under `.agents/skills` with their sources recorded in `skills-lock.json`.

These are development aids only. None of them are runtime dependencies of Bleep, and they are not loaded by the deployed application.

### Agent skills

73 project skills are installed from 9 sources:

| Source | Skills | Examples |
| --- | --- | --- |
| `mattpocock/skills` | 38 | `improve-codebase-architecture`, `code-review`, `grill-me`, `handoff`, `tdd`, planning and writing skills |
| `obra/superpowers` | 15 | `brainstorming`, `systematic-debugging`, `test-driven-development`, `using-git-worktrees`, `verification-before-completion` |
| `vercel-labs/agent-skills` | 9 | `deploy-to-vercel`, `vercel-react-best-practices`, `vercel-composition-patterns`, `writing-guidelines` |
| `DietrichGebert/ponytail` | 6 | `ponytail`, `ponytail-review`, `ponytail-audit` |
| `anthropics/skills` | 1 | `frontend-design` |
| `vercel-labs/skills` | 1 | `find-skills` |
| `designed-by-ai/skills` | 1 | `design-mobile-apps` (optional; needs `SLEEK_API_KEY`) |
| `firecrawl/cli` | 1 | `firecrawl` (optional; live web extraction needs the Firecrawl CLI/API) |
| `Egonex-AI/Understand-Anything` | 1 | `understand` (the full dashboard workflow also needs the Understand Anything plugin/core) |

List the current set with:

```bash
npx skills list
```

### MCP servers

| Server | Type | Purpose |
| --- | --- | --- |
| `laravel-boost` | Local, `php artisan boost:mcp` | Laravel docs, database schema, logs, Tinker, Artisan commands |
| `context7` | Remote, `https://mcp.context7.com/mcp` | Current library documentation for Laravel, Vue, Tailwind, Vite, and other dependencies |

Verify both with `opencode mcp list`. Context7 works without an API key; an optional key can be added later if higher limits are needed.

### OpenCode plugins

No OpenCode plugins are declared by this repository. The local OpenCode configuration also loads the user-level `oh-my-openagent` and `superpowers` plugins; those are global user settings and are not part of Bleep or its deployment.

Ponytail's OpenCode plugin and always-on ruleset are intentionally not enabled. Only its project skills are installed.

### Standalone tools

- **Caveman CLI** (`@caveman-ai/cli` 4.0.1) is installed globally. Its native OpenCode integration was intentionally left unapplied because `caveman setup --yes` would modify the global OpenCode configuration, download binaries, and start a local proxy.
- **Composer, Node.js/npm, and the OpenCode CLI** are required for development as documented above.

## Deployment Notes

The GitHub Actions workflow in `.github/workflows/deployment.yml` runs the Pest suite first and only deploys if it passes. The deploy job then builds frontend assets and uploads the repository over FTP when `main` is updated. It excludes `.env` files, Git metadata, tests, and some storage paths, but it does not run migrations.

Before releasing schema changes, enable maintenance mode (in the admin System page, or set `MAINTENANCE_MODE=true` in `.env`), then open `/scripts/run-migrate.php?key=<secret>` using the key from `SCRIPT_SECRET_KEY` (or the legacy `MIGRATION_SECRET_KEY`). The script refuses to run unless maintenance mode is enabled; turn maintenance mode off once migrations finish. Ensure the host supports the storage link, writable storage directories, the PHP GD extension (for resized images), queue processing, and a long-running Reverb process if real-time chat is required on the free hosting plan. If the host cannot keep Reverb running, chat needs an external websocket service or a fallback strategy.

The `.agents` directory and `skills-lock.json` are development files. Decide whether to commit them; if they are committed, consider excluding `.agents/**` from the FTP deployment to avoid uploading tooling to production.

## Contributing

1. Create a focused feature branch.
2. Follow the existing Blade, Vue, and Laravel conventions.
3. Add or update Pest tests where appropriate.
4. Run `vendor/bin/pint --dirty` and the relevant tests before opening a pull request.

## License

Bleep is open-sourced under the MIT license.
