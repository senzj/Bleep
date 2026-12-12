<?php

namespace App\Http\Controllers;

use App\Models\Following;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ranked @mention candidates for comment composers.
 *
 * Order: friends (mutual follow), then mutuals (friends-of-friends), then
 * third-degree connections, then random people to fill a short list.
 */
class MentionController extends Controller
{
    public function suggest(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['data' => []]);
        }

        $term = trim((string) $request->query('q', ''));
        $limit = 8;

        $followingIds = $user->following()->pluck('followed_id')->all();
        $followerIds = $user->followers()->pluck('follower_id')->all();

        $friendIds = array_values(array_intersect($followingIds, $followerIds));

        $mutualIds = Following::query()
            ->whereIn('follower_id', $followingIds)
            ->pluck('followed_id')
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) $user->id
                || in_array((int) $id, array_map('intval', $followingIds), true)
                || in_array((int) $id, array_map('intval', $friendIds), true))
            ->values()
            ->all();

        $thirdIds = Following::query()
            ->whereIn('follower_id', $mutualIds)
            ->pluck('followed_id')
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) $user->id
                || in_array((int) $id, array_map('intval', $followingIds), true)
                || in_array((int) $id, array_map('intval', $friendIds), true)
                || in_array((int) $id, array_map('intval', $mutualIds), true))
            ->values()
            ->all();

        $results = collect();

        foreach ([$friendIds, $mutualIds, $thirdIds] as $tierIds) {
            if ($results->count() >= $limit || $tierIds === []) {
                continue;
            }

            $matched = $this->candidates($user->id, $term)
                ->whereIn('id', $tierIds)
                ->get()
                ->keyBy('id');

            foreach ($tierIds as $id) {
                if ($results->count() >= $limit) {
                    break;
                }

                if ($matched->has($id)) {
                    $results->push($matched->get($id));
                }
            }
        }

        if ($results->count() < $limit) {
            $exclude = $results->pluck('id')->push($user->id)->all();

            $random = $this->candidates($user->id, $term)
                ->whereNotIn('id', $exclude)
                ->inRandomOrder()
                ->limit($limit - $results->count())
                ->get();

            $results = $results->concat($random);
        }

        return response()->json([
            'data' => $results
                ->map(fn (User $candidate) => [
                    'id' => $candidate->id,
                    'username' => $candidate->username,
                    'dname' => $candidate->dname,
                    'profile_picture_url' => $candidate->profile_picture_url,
                ])
                ->values(),
        ]);
    }

    /**
     * @return Builder<User>
     */
    private function candidates(int $viewerId, string $term)
    {
        return User::query()
            ->where('users.id', '!=', $viewerId)
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($inner) use ($term) {
                    $inner->where('username', 'like', "%{$term}%")
                        ->orWhere('dname', 'like', "%{$term}%");
                });
            });
    }
}
