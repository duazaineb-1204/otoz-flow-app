<?php

namespace App\Actions\Comments;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Comment;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Support\Alerts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Post a comment or a reply in a car's chat (PLAN.md 4.7). "@Aiko" or
 * "@Aiko Sato" mentions an active team member (first name or full name,
 * any case); mentions are stored for alerts.
 */
class PostComment
{
    public function handle(Car $car, string $body, ?int $parentId, User $user): Comment
    {
        if ($parentId !== null) {
            $parent = $car->comments()->find($parentId);

            // One level of replies: a reply to a reply joins the same thread.
            if ($parent === null) {
                throw ValidationException::withMessages(['parent_id' => __('comments.no_thread')]);
            }

            $parentId = $parent->parent_id ?? $parent->id;
        }

        return DB::transaction(function () use ($car, $body, $parentId, $user) {
            $comment = $car->comments()->create([
                'parent_id' => $parentId,
                'user_id' => $user->id,
                'body' => $body,
            ]);

            $mentioned = self::mentioned($body)->reject(fn (User $u) => $u->is($user));
            $comment->mentions()->sync($mentioned->pluck('id'));

            Alerts::send('mention', FlowAlert::INFO, 'mention', $car->id, $car->folder_no, [
                'user' => $user->name, 'text' => mb_strimwidth($body, 0, 140, '…'),
            ], $mentioned);

            $car->activityLogs()->create([
                'user_id' => $user->id,
                'type' => ActivityLog::TYPE_COMMENT,
                'field' => $parentId === null ? 'comment.posted' : 'comment.replied',
                'message' => mb_strimwidth($body, 0, 140, '…'),
            ]);

            return $comment;
        });
    }

    /**
     * Active users named after an @ (full name first, then first name).
     *
     * @return Collection<int, User>
     */
    public static function mentioned(string $body): Collection
    {
        if (! str_contains($body, '@')) {
            return collect();
        }

        $text = mb_strtolower($body);

        return User::query()->whereNull('deactivated_at')->get(['id', 'name'])
            ->filter(function (User $u) use ($text) {
                $full = mb_strtolower($u->name);
                $first = strtok($full, ' ');
                // PLAN.md 4.7 handle: the name lowercased, letters and digits only.
                $handle = preg_replace('/[^\p{L}\p{N}]/u', '', $full);

                return collect([$full, $first, $handle])->filter()->contains(
                    fn (string $name) => (bool) preg_match('/@'.preg_quote($name, '/').'(?![\p{L}\p{N}])/u', $text),
                );
            })
            ->values();
    }
}
