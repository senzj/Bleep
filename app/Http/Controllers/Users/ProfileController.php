<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\Repost;
use App\Models\User;
use App\Services\Profiles\ProfileVisitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProfileController extends Controller
{
    public function __construct(private ProfileVisitService $profileVisits) {}

    // user profile page
    public function index($username)
    {
        $user = User::where('username', $username)->with('preferences')->firstOrFail();
        $authUser = Auth::user();

        // Check if this is the current user's profile
        $isOwnProfile = Auth::check() && Auth::id() === $user->id;

        // Check if current user follows this profile
        $isFollowing = Auth::check() ? $authUser->isFollowing($user) : false;

        // Check friendship (mutual follow)
        $isFriend = ! $isOwnProfile && Auth::check() && $authUser->isFriend($user);

        // Privacy flags from preferences
        $isPrivate = ! $isOwnProfile && ($user->preferences?->private_profile ?? false);
        $blockNewFollows = $user->preferences?->block_new_followers ?? false;
        $hideOnlineStatus = $user->preferences?->hide_online_status ?? false;

        $isBlockedByCurrentUser = Auth::check() && $authUser->hasBlocked($user);
        $isBlockedByUser = Auth::check() && $authUser->isBlockedBy($user);
        $hasBlockingRelationship = $isBlockedByCurrentUser || $isBlockedByUser;

        // Can view content: own profile, or not private, or already following; but never if blocked either direction
        $canViewContent = ! $hasBlockingRelationship && ($isOwnProfile || ! $isPrivate || $isFollowing);

        // Online status: hidden from non-friends if hide_online_status is on
        $canSeeOnlineStatus = $isOwnProfile || ! $hideOnlineStatus || $isFriend;

        // Can follow: not own profile, logged in, not already following, and block_new_followers is off
        // Friends (mutual) are exempt from block_new_followers
        $canFollow = ! $isOwnProfile
            && Auth::check()
            && ! $isFollowing
            && ! $hasBlockingRelationship
            && (! $blockNewFollows || $isFriend);

        // Only the HTML profile page counts as a visit; the JSON pagination
        // endpoints below are follow-up requests, not new arrivals.
        if ($authUser && ! $isOwnProfile && ! $hasBlockingRelationship) {
            $this->profileVisits->record($user, $authUser);
        }

        if ($canViewContent) {
            $bleeps = $user->bleeps()
                ->withCardStats($authUser)
                ->visibleTo($authUser)
                ->where('is_anonymous', false)
                ->latest()
                ->paginate(20);

            Repost::attachVisibleTo($bleeps->getCollection(), $authUser?->id);

            $reposts = Repost::where('user_id', $user->id)
                ->whereHas('bleep', fn ($query) => $query->visibleTo($authUser))
                ->with(['bleep' => fn ($query) => $query->withCardStats($authUser)])
                ->latest()
                ->paginate(20);

            Repost::attachVisibleTo(
                $reposts->getCollection()->pluck('bleep')->filter(),
                $authUser?->id
            );
        } else {
            $bleeps = null;
            $reposts = null;
        }

        $followersCount = $user->followers()->count();
        $followingCount = $user->following()->count();
        $canViewFollowLists = $user->canViewFollowerLists($authUser);

        return view('pages.users.profile', [
            'user' => $user,
            'bleeps' => $bleeps,
            'reposts' => $reposts,
            'followersCount' => $followersCount,
            'followingCount' => $followingCount,
            'canViewFollowLists' => $canViewFollowLists,
            'isFollowing' => $isFollowing,
            'isOwnProfile' => $isOwnProfile,
            'isFriend' => $isFriend,
            'isPrivate' => $isPrivate,
            'isBlocked' => $isBlockedByUser,
            'isBlockedByUser' => $isBlockedByUser,
            'isBlockedByCurrentUser' => $isBlockedByCurrentUser,
            'canViewContent' => $canViewContent,
            'canFollow' => $canFollow,
            'canSeeOnlineStatus' => $canSeeOnlineStatus,
        ]);
    }

    public function bleeps(Request $request, $username)
    {
        $user = User::where('username', $username)->with('preferences')->firstOrFail();
        $authUser = Auth::user();
        $isOwnProfile = Auth::check() && Auth::id() === $user->id;
        $isFollowing = Auth::check() ? $authUser->isFollowing($user) : false;
        $isPrivate = ! $isOwnProfile && ($user->preferences?->private_profile ?? false);
        $hasBlockingRelationship = Auth::check() && $authUser->isBlockedOrHasBlocked($user);

        abort_if($hasBlockingRelationship || ($isPrivate && ! $isFollowing && ! $isOwnProfile), 403);

        $bleeps = $user->bleeps()
            ->withCardStats($authUser)
            ->visibleTo($authUser)
            ->where('is_anonymous', false)
            ->latest()
            ->paginate(20);

        Repost::attachVisibleTo($bleeps->getCollection(), $authUser?->id);

        return response()->json([
            'html' => view('components.subcomponents.profile.bleeps', ['bleeps' => $bleeps])->render(),
            'next_page_url' => $bleeps->hasMorePages()
                ? route('user.bleeps', ['username' => $user->username, 'page' => $bleeps->currentPage() + 1])
                : null,
        ]);
    }

    public function reposts(Request $request, $username)
    {
        $user = User::where('username', $username)->with('preferences')->firstOrFail();
        $authUser = Auth::user();
        $isOwnProfile = Auth::check() && Auth::id() === $user->id;
        $isFollowing = Auth::check() ? $authUser->isFollowing($user) : false;
        $isPrivate = ! $isOwnProfile && ($user->preferences?->private_profile ?? false);
        $hasBlockingRelationship = Auth::check() && $authUser->isBlockedOrHasBlocked($user);

        abort_if($hasBlockingRelationship || ($isPrivate && ! $isFollowing && ! $isOwnProfile), 403);

        $reposts = Repost::where('user_id', $user->id)
            ->whereHas('bleep', fn ($query) => $query->visibleTo($authUser))
            ->with(['bleep' => fn ($query) => $query->withCardStats($authUser)])
            ->latest()
            ->paginate(20);

        Repost::attachVisibleTo(
            $reposts->getCollection()->pluck('bleep')->filter(),
            $authUser?->id
        );

        return response()->json([
            'html' => view('components.subcomponents.profile.reposts', ['reposts' => $reposts, 'user' => $user])->render(),
            'next_page_url' => $reposts->hasMorePages()
                ? route('user.reposts', ['username' => $user->username, 'page' => $reposts->currentPage() + 1])
                : null,
        ]);
    }
}
