<?php

use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\API\Auth\ValidationController;
use App\Http\Controllers\Auth\Login;
use App\Http\Controllers\Auth\Logout;
use App\Http\Controllers\Auth\Register;
use App\Http\Controllers\Bleep\BleepAnalyticsController;
use App\Http\Controllers\Bleep\CommentsController;
use App\Http\Controllers\Bleep\CommentsLikesController;
use App\Http\Controllers\Bleep\CommentsRepliesController;
use App\Http\Controllers\Bleep\LikesController;
use App\Http\Controllers\Bleep\RepostController;
use App\Http\Controllers\Bleep\ShareController;
use App\Http\Controllers\BleepController;
use App\Http\Controllers\BlockedUsersController;
use App\Http\Controllers\BulletinController;
use App\Http\Controllers\Chat\ConversationController;
use App\Http\Controllers\Chat\GroupController;
use App\Http\Controllers\Chat\MediaUploadController;
use App\Http\Controllers\Chat\MessageController;
use App\Http\Controllers\Chat\MessageForwardController;
use App\Http\Controllers\Chat\MessagePinController;
use App\Http\Controllers\Chat\MessageReactionController;
use App\Http\Controllers\Chat\PinnedMessageController;
use App\Http\Controllers\Chat\ThemeController;
use App\Http\Controllers\FollowingController;
use App\Http\Controllers\FollowRequestController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MentionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SocialController;
use App\Http\Controllers\SystemCreditsController;
use App\Http\Controllers\UserPreferencesController;
use App\Http\Controllers\Users\ProfileAnalyticsController;
use App\Http\Controllers\Users\ProfileController;
use App\Http\Controllers\WarningsController;
use App\Http\Middleware\EnsureRegistrationIsEnabled;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// php info test
// Route::get('/phpinfo', function() {
//     phpinfo();
// });

// Route::get('/php-memory', function () {
//     return [
//         'memory_limit' => ini_get('memory_limit'),
//         'php_ini' => php_ini_loaded_file(),
//         'current_usage' => memory_get_usage(true),
//         'peak_usage' => memory_get_peak_usage(true),
//     ];
// });

// REGISTER
Route::view('/register', 'auth.register')
    ->middleware(['guest', EnsureRegistrationIsEnabled::class])
    ->name('register');

Route::post('/register', Register::class)
    ->middleware(['guest', EnsureRegistrationIsEnabled::class, 'progressive.lockout:register']);

// LOGIN
Route::view('/login', 'auth.login')
    ->middleware('guest')
    ->name('login');

Route::post('/login', Login::class)
    ->middleware('guest', 'progressive.lockout:login');

// LOGOUT
Route::post('/logout', Logout::class)
    ->middleware('auth')
    ->name('logout');

// LEGAL
Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/cookies', [LegalController::class, 'cookies'])->name('legal.cookies');

// UNLISTED CREDITS
Route::get('/system-credits', [SystemCreditsController::class, 'index'])->name('system.credits');

// PUBLIC ROUTES

// Bleep Home page
Route::get('/', [BleepController::class, 'index'])
    ->name('home');

// Public anonymous bulletin board
Route::prefix('bulletin')->name('bulletin.')->group(function () {
    Route::get('/', [BulletinController::class, 'index'])
        ->name('index');

    Route::get('/posts', [BulletinController::class, 'posts'])
        ->name('posts.index');

    Route::post('/posts', [BulletinController::class, 'store'])
        ->middleware('throttle:bulletin-posts')
        ->name('posts.store');

    Route::post('/identity', [BulletinController::class, 'renameIdentity'])
        ->name('identity.store');

    Route::patch('/posts/{post}', [BulletinController::class, 'update'])
        ->middleware('throttle:bulletin-edits')
        ->name('posts.update');

    Route::delete('/posts/{post}', [BulletinController::class, 'destroy'])
        ->middleware('throttle:bulletin-edits')
        ->name('posts.destroy');

    Route::post('/posts/{post}/reactions', [BulletinController::class, 'react'])
        ->middleware('throttle:bulletin-reactions')
        ->name('posts.reactions.store');

    Route::post('/posts/{post}/reports', [BulletinController::class, 'report'])
        ->middleware('throttle:bulletin-reports')
        ->name('posts.reports.store');
});

// Bleep views
Route::post('/bleeps/{bleep}/view', [BleepController::class, 'recordView'])
    ->name('bleeps.view');

// Bleep Lazy Load
Route::get('/bleeps/lazy-load', [BleepController::class, 'lazyLoad'])
    ->name('bleeps.lazyload');

// Get single bleep data (for modal)
Route::get('/bleeps/{bleep}/data', [BleepController::class, 'show'])
    ->name('bleeps.show');

// Comments
Route::get('/bleeps/comments/{bleep}/comments', [CommentsController::class, 'index']);
Route::get('/bleeps/comments/{bleep}/count', [CommentsController::class, 'count']);

// Comment Replies
Route::get('/bleeps/comments/{comment}/replies', [CommentsRepliesController::class, 'index'])
    ->name('comments.replies.index');

// Shares
Route::post('/bleeps/{bleep}/share', [ShareController::class, 'store']);

Route::get('/s/{token}', [ShareController::class, 'redirect'])->name('shares.redirect');

// Bleep analytics (owner only)
Route::get('/bleeps/{bleep}/analytics', [BleepAnalyticsController::class, 'show'])
    ->middleware('auth')
    ->name('bleeps.analytics');

// Bleep Posts (with soft-deleted support)
Route::get('/bleeps/{id}', [PostController::class, 'index'])
    ->name('post');

Route::get('/bleeps/{id}/comments/load-more', [PostController::class, 'loadMorePostComments'])
    ->name('bleeps.comments.loadmore');

// Profile page
Route::get('/bleeper/{username}', [ProfileController::class, 'index'])
    ->name('user.profile');

// Profile analytics (owner only)
Route::get('/bleeper/{username}/analytics', [ProfileAnalyticsController::class, 'show'])
    ->middleware('auth')
    ->name('profile.analytics');

// Lazy fragments (AJAX)
Route::get('/users/{username}/bleeps', [ProfileController::class, 'bleeps'])->name('user.bleeps');
Route::get('/users/{username}/reposts', [ProfileController::class, 'reposts'])->name('user.reposts');
Route::get('/bleeper/{username}/relationships/{type}', [SocialController::class, 'relationships'])
    ->name('user.relationships');

// Banned User Page (must be outside auth group)
Route::get('/banned', function () {
    if (! Auth::check() || ! Auth::user()->is_banned) {
        return redirect('/');
    }

    return view('pages.banned');
})->middleware('auth')->name('banned');

// Protected Auth Routes
Route::middleware('auth')->group((function () {

    // Bleep Chat/Message Page
    Route::get('/chat', function () {
        return view('chat');
    })->name('messages');

    // Handle specific conversation routes (e.g., /chat/2)
    Route::get('/chat/{conversationId}', function () {
        return view('chat');
    })->where('conversationId', '[0-9]+')->name('chat.conversation');

    Route::get('/chat/conversations', [ConversationController::class, 'index'])
        ->name('chat.conversations.index');
    Route::get('/chat/users', [ConversationController::class, 'users'])
        ->name('chat.users.index');
    Route::post('/chat/conversations/direct', [ConversationController::class, 'createDirect'])
        ->name('chat.conversations.direct');
    Route::post('/chat/conversations/group', [ConversationController::class, 'createGroup'])
        ->name('chat.conversations.group');
    Route::post('/chat/conversations/{conversation}/leave', [ConversationController::class, 'leave'])
        ->name('chat.conversations.leave');
    Route::get('/chat/conversations/{conversation}/messages', [ConversationController::class, 'messages'])
        ->name('chat.conversations.messages');

    // Group settings, membership and invites
    Route::patch('/chat/conversations/{conversation}', [GroupController::class, 'update'])
        ->name('chat.conversations.update');
    Route::post('/chat/conversations/{conversation}/members', [GroupController::class, 'addMember'])
        ->name('chat.conversations.members.add');
    Route::delete('/chat/conversations/{conversation}/members/{user}', [GroupController::class, 'removeMember'])
        ->name('chat.conversations.members.remove');
    Route::post('/chat/conversations/{conversation}/invite-link', [GroupController::class, 'inviteLink'])
        ->name('chat.conversations.invite-link');
    Route::post('/chat/conversations/{conversation}/invites/{invite}/approve', [GroupController::class, 'approveInvite'])
        ->name('chat.conversations.invites.approve');
    Route::post('/chat/conversations/{conversation}/invites/{invite}/decline', [GroupController::class, 'declineInvite'])
        ->name('chat.conversations.invites.decline');
    Route::get('/chat/join/{token}', [GroupController::class, 'join'])
        ->name('chat.join');

    // In-conversation history tools
    Route::get('/chat/conversations/{conversation}/search', [GroupController::class, 'search'])
        ->name('chat.conversations.search');
    Route::get('/chat/conversations/{conversation}/shared', [GroupController::class, 'shared'])
        ->name('chat.conversations.shared');
    Route::get('/chat/conversations/{conversation}/pinned', [PinnedMessageController::class, 'index'])
        ->name('chat.conversations.pinned');

    // Chat themes: personal, shared, copying and uploads
    Route::get('/chat/theme', [ThemeController::class, 'show'])->name('chat.theme.show');
    Route::post('/chat/theme', [ThemeController::class, 'store'])->name('chat.theme.store');
    Route::post('/chat/theme/background', [ThemeController::class, 'uploadBackground'])->name('chat.theme.background');
    Route::post('/chat/conversations/{conversation}/theme', [ThemeController::class, 'applyShared'])
        ->name('chat.conversations.theme.apply');
    Route::post('/chat/conversations/{conversation}/theme/opt-out', [ThemeController::class, 'optOut'])
        ->name('chat.conversations.theme.opt-out');
    Route::post('/chat/conversations/{conversation}/theme/share', [ThemeController::class, 'share'])
        ->name('chat.conversations.theme.share');
    Route::get('/chat/conversations/{conversation}/members/{user}/theme', [ThemeController::class, 'memberTheme'])
        ->name('chat.conversations.members.theme');
    Route::post('/chat/conversations/{conversation}/avatar', [GroupController::class, 'updateAvatar'])
        ->name('chat.conversations.avatar');

    Route::post('/chat/media', [MediaUploadController::class, 'store'])
        ->name('chat.media.store');
    Route::delete('/chat/media', [MediaUploadController::class, 'destroy'])
        ->name('chat.media.destroy');

    Route::post('/messages', [MessageController::class, 'store'])
        ->name('chat.messages.store');
    Route::patch('/messages/{message}', [MessageController::class, 'update'])
        ->name('chat.messages.update');
    Route::delete('/messages/{message}', [MessageController::class, 'destroy'])
        ->name('chat.messages.destroy');
    Route::post('/chat/conversations/{conversation}/read', [MessageController::class, 'markRead'])
        ->name('chat.conversations.read');
    Route::post('/messages/{message}/reactions', [MessageReactionController::class, 'toggle'])
        ->name('chat.messages.reactions.toggle');
    Route::post('/messages/{message}/heard', [MessageController::class, 'markHeard'])
        ->name('chat.messages.heard');
    Route::post('/messages/forward', [MessageForwardController::class, 'store'])
        ->name('chat.messages.forward');
    Route::post('/messages/{message}/pin', [MessagePinController::class, 'store'])
        ->withTrashed()
        ->name('chat.messages.pin');
    Route::delete('/messages/{message}/pin', [MessagePinController::class, 'destroy'])
        ->withTrashed()
        ->name('chat.messages.unpin');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::get('/api/notifications', [NotificationController::class, 'data'])
        ->name('notifications.data');
    Route::get('/api/notifications/inbox', [NotificationController::class, 'inbox'])
        ->name('notifications.inbox');
    Route::get('/api/notifications/unread-count', [NotificationController::class, 'unreadCount'])
        ->name('notifications.unread-count');
    Route::post('/api/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');
    Route::post('/api/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('notifications.read');

    // Ranked @mention candidates for comment composers.
    Route::get('/api/mentions/suggest', [MentionController::class, 'suggest'])
        ->name('api.mentions.suggest');

    // Bleep Resource Routes
    Route::post('/bleeps', [BleepController::class, 'store']);
    Route::match(['put', 'post'], '/bleeps/{bleep}/update', [BleepController::class, 'update']);
    Route::delete('/bleeps/{bleep}/delete', [BleepController::class, 'destroy'])
        ->name('bleeps.destroy');
    Route::post('/bleeps/media/{media}/duration', [BleepController::class, 'mediaDuration'])
        ->name('bleeps.media.duration');

    // Likes Routes (require auth)
    Route::post('/bleeps/{bleep}/like', [LikesController::class, 'toggle']);
    Route::get('/bleeps/{bleep}/likes-count', [LikesController::class, 'count']);

    // Comments Routes
    Route::post('/bleeps/comments/{bleep}/post', [CommentsController::class, 'store'])
        ->middleware('progressive.lockout:comment')
        ->name('comments.store');
    Route::post('/bleeps/comments/{comment}/update', [CommentsController::class, 'update'])
        ->name('comments.update');
    Route::delete('/bleeps/comments/{comment}/delete', [CommentsController::class, 'destroy'])
        ->name('comments.destroy');
    Route::post('/bleeps/comments/{comment}/report', [CommentsController::class, 'report'])
        ->middleware('progressive.lockout:report')
        ->name('comments.report');

    Route::post('/bleeps/comments/{comment}/likes', [CommentsLikesController::class, 'store'])->name('comments.likes.store');
    Route::delete('/bleeps/comments/{comment}/likes', [CommentsLikesController::class, 'destroy'])->name('comments.likes.destroy');

    Route::post('/bleeps/comments/{comment}/replies', [CommentsRepliesController::class, 'store'])
        ->name('comments.replies.store');

    // Reposts
    Route::post('/bleeps/{bleep}/repost', [RepostController::class, 'store'])->name('bleeps.repost.store');
    Route::delete('/bleeps/{bleep}/repost', [RepostController::class, 'destroy'])->name('bleeps.repost.destroy');

    // Follow/Unfollow Routes
    Route::post('/bleeper/{user}/follow', [FollowingController::class, 'toggle']);

    // Socials Routes
    // Social Page
    Route::get('/people', [SocialController::class, 'peoplePage'])
        ->name('social.people');
    // Search users for people suggestions
    Route::get('/api/users/search', [SocialController::class, 'searchUsers'])
        ->name('api.users.search');

    // Follow Request Routes
    Route::get('/requests', [FollowRequestController::class, 'index'])
        ->name('follow.requests');
    Route::post('/api/follow-requests', [FollowRequestController::class, 'store'])
        ->name('follow.requests.store');
    Route::delete('/api/follow-requests/user/{user}', [FollowRequestController::class, 'cancelByUserId'])
        ->name('follow.requests.cancel-by-user');
    Route::post('/api/follow-requests/{request}/accept', [FollowRequestController::class, 'accept'])
        ->name('follow.requests.accept');
    Route::post('/api/follow-requests/{request}/reject', [FollowRequestController::class, 'reject'])
        ->name('follow.requests.reject');
    Route::delete('/api/follow-requests/{request}', [FollowRequestController::class, 'cancel'])
        ->name('follow.requests.cancel');

    // Blocked Users Routes
    Route::get('/blocked', [BlockedUsersController::class, 'index'])
        ->name('blocked.users');
    Route::post('/blocked/{user}/block', [BlockedUsersController::class, 'store'])
        ->name('blocked.users.block');
    Route::delete('/blocked/{user}/unblock', [BlockedUsersController::class, 'destroy'])
        ->name('blocked.users.unblock');

    // Settings Routes
    Route::get('/settings', fn () => redirect()->route('settings.profile'))
        ->name('settings');

    Route::get('/settings/profile', [SettingsController::class, 'editProfile'])
        ->name('settings.profile');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])
        ->name('settings.profile.update');

    Route::get('/settings/preferences', [SettingsController::class, 'showPreferences'])
        ->name('settings.preferences');

    // User Preferences API routes
    Route::get('/api/preferences', [UserPreferencesController::class, 'index'])
        ->name('api.preferences.index');
    Route::post('/api/preferences/update', [UserPreferencesController::class, 'update'])
        ->name('api.preferences.update');
    Route::post('/api/preferences/batch', [UserPreferencesController::class, 'batchUpdate'])
        ->name('api.preferences.batch');
    Route::post('/api/preferences/sounds/upload', [UserPreferencesController::class, 'uploadSound'])
        ->name('api.preferences.sounds.upload');

    Route::get('/settings/password', [SettingsController::class, 'editPassword'])
        ->name('settings.password');
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])
        ->middleware('progressive.lockout:password-change')
        ->name('settings.password.update');

    Route::get('/settings/devices', [SettingsController::class, 'devices'])
        ->name('settings.devices');
    Route::delete('/settings/devices/{sessionId}/revoke/session', [SettingsController::class, 'revokeSession'])
        ->name('/settings.devices.revoke');
    Route::delete('/settings/devices/{device}/revoke/device', [SettingsController::class, 'revokeDevice'])
        ->name('settings.devices.device.revoke');

    Route::get('/settings/logs', [SettingsController::class, 'logs'])
        ->name('settings.logs');

    Route::get('/settings/system', [SettingsController::class, 'system'])
        ->name('settings.system');

    // User report submission
    Route::post('/reports', [ReportsController::class, 'store'])
        ->middleware('progressive.lockout:report')
        ->name('reports.store');

    // Admin/Mod routes
    Route::middleware('can:is_admin')->group(function () {
        // Admin Dashboard
        Route::get('/admin/dashboard', [AdminController::class, 'index'])
            ->name('admin.dashboard');

        Route::get('/admin/dashboard/chart-data', [AdminController::class, 'dashboardChartData'])
            ->name('admin.dashboard.chart-data');

        // Reports Dashboard
        Route::get('/admin/reports', [ReportsController::class, 'index'])
            ->name('admin.reports');

        Route::post('/admin/reports/{report}/mark-reviewed', [ReportsController::class, 'markReviewed'])
            ->name('admin.reports.markReviewed');

        Route::post('/admin/reports/{report}/delete-bleep', [ReportsController::class, 'deleteBleep'])
            ->name('admin.reports.deleteBleep');

        Route::post('/admin/reports/{report}/ban-reporter', [ReportsController::class, 'banReporter'])
            ->name('admin.reports.banReporter');

        Route::post('/admin/reports/{report}/dismiss', [ReportsController::class, 'dismiss'])
            ->name('admin.reports.dismiss');

        Route::post('/admin/reports/{report}/delete-comment', [ReportsController::class, 'deleteComment'])
            ->name('admin.reports.deleteComment');

        Route::post('/admin/reports/{report}/warn', [WarningsController::class, 'store'])
            ->name('admin.reports.warn');

        // Warnings
        Route::get('/admin/users/{user}/warnings', [WarningsController::class, 'index'])
            ->name('admin.users.warnings');

        Route::post('/admin/warnings/{warning}/revoke', [WarningsController::class, 'revoke'])
            ->name('admin.warnings.revoke');

        // Users Management
        Route::get('/admin/users', [AdminController::class, 'users'])
            ->name('admin.users');

        Route::post('/admin/users/{user}/update', [AdminController::class, 'updateUsers'])
            ->name('admin.users.update');

        // Devices and Sessions Management
        Route::get('/admin/devices', [AdminController::class, 'devices'])
            ->name('admin.devices');

        Route::delete('/admin/devices/{sessionId}/revoke', [AdminController::class, 'revokeSession'])
            ->name('admin.devices.revoke');

        Route::delete('/admin/devices/device/{device}/revoke', [AdminController::class, 'revokeDevice'])
            ->name('admin.devices.device.revoke');

        // System Logs
        Route::get('/admin/logs', [AdminController::class, 'logs'])
            ->name('admin.logs');

        // System Visits
        Route::get('/admin/visits', [AdminController::class, 'visits'])
            ->name('admin.visits');

        Route::get('/admin/visits/data', [AdminController::class, 'visitsData'])
            ->name('admin.visits.data');

        // Server information, health statuses, and system configuration
        Route::get('/admin/system', [SystemController::class, 'index'])
            ->name('admin.system');

        Route::get('/admin/system/logs', [SystemController::class, 'logs'])
            ->name('admin.system.logs');

        Route::get('/admin/system/attacks', [SystemController::class, 'attacks'])
            ->name('admin.system.attacks');

        Route::get('/admin/system/schedule', [SystemController::class, 'schedule'])
            ->name('admin.system.schedule');

        Route::post('/admin/system/health-check', [SystemController::class, 'runHealthCheck'])
            ->name('admin.system.health');

        Route::post('/admin/system', [SystemController::class, 'update'])
            ->name('admin.system.update');

        Route::post('/admin/system/apply-defaults', [SystemController::class, 'applyDefaults'])
            ->name('admin.system.defaults');

    });
}));

/*
|--------------------------------------------------------------------------
| API Routes for Validation
|--------------------------------------------------------------------------
*/

// REGISTRATION Routes
// Check username availability
Route::post('/check-username', [ValidationController::class, 'checkUsername'])
    ->middleware(['throttle:60,1', 'guest'])
    ->name('check.username');

// Check email availability
Route::post('/check-email', [ValidationController::class, 'checkEmail'])
    ->middleware(['throttle:60,1', 'guest'])
    ->name('check.email');

// Generate random username
Route::post('/generate-username', [ValidationController::class, 'generateRandomUsername'])
    ->middleware(['throttle:60,1', 'guest'])
    ->name('generate.username');

// Resumable (chunked) media uploads
require __DIR__.'/upload.php';
