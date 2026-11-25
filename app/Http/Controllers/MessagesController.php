<?php

namespace App\Http\Controllers;

use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\User;
use App\Notifications\FlowAlert;
use App\Support\Alerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Team → Messages (PLAN.md 2.2): the four channels and direct messages.
 * A direct message alerts the other person.
 */
class MessagesController extends Controller
{
    public function index(Request $request, ?ChatChannel $channel = null): Response
    {
        $user = $request->user();
        $channel ??= ChatChannel::query()->where('key', 'general')->first();
        abort_unless($channel === null || $channel->canSee($user), 403);

        $direct = ChatChannel::query()->where('kind', ChatChannel::DIRECT)
            ->whereHas('members', fn ($q) => $q->whereKey($user->id))
            ->with('members:id,name')->get()
            ->map(fn (ChatChannel $c) => ['id' => $c->id, 'with' => $c->members->firstWhere('id', '!=', $user->id)?->name]);

        return Inertia::render('team/Messages', [
            'channels' => ChatChannel::query()->where('kind', ChatChannel::CHANNEL)->orderBy('id')->get(['id', 'key']),
            'direct' => $direct->values(),
            'people' => User::query()->whereNull('deactivated_at')->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name']),
            'active' => $channel === null ? null : [
                'id' => $channel->id,
                'key' => $channel->key,
                'with' => $channel->kind === ChatChannel::DIRECT
                    ? $channel->members()->whereKeyNot($user->id)->value('name') : null,
            ],
            'messages' => $channel === null ? [] : $channel->messages()->with('user:id,name')->latest('id')->limit(100)->get()
                ->reverse()->map(fn (ChatMessage $m) => [
                    'id' => $m->id,
                    'userId' => $m->user_id,
                    'user' => $m->user?->name,
                    'body' => $m->body,
                    'at' => $m->created_at->toIso8601String(),
                ])->values(),
        ]);
    }

    public function store(Request $request, ChatChannel $channel): RedirectResponse
    {
        $user = $request->user();
        abort_unless($channel->canSee($user), 403);

        $validated = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $channel->messages()->create(['user_id' => $user->id, 'body' => trim($validated['body'])]);
        $channel->touch();

        if ($channel->kind === ChatChannel::DIRECT) {
            Alerts::send('direct_message', FlowAlert::INFO, 'mention', params: [
                'user' => $user->name, 'text' => mb_strimwidth($validated['body'], 0, 140, '…'),
            ], to: $channel->members()->whereKeyNot($user->id)->get());
        }

        return back();
    }

    /**
     * Open (or start) the direct conversation with a person.
     */
    public function direct(Request $request, User $person): RedirectResponse
    {
        $user = $request->user();
        abort_if($person->is($user) || $person->deactivated_at !== null, 404);

        $channel = ChatChannel::query()->where('kind', ChatChannel::DIRECT)
            ->whereHas('members', fn ($q) => $q->whereKey($user->id))
            ->whereHas('members', fn ($q) => $q->whereKey($person->id))
            ->first();

        $channel ??= DB::transaction(function () use ($user, $person) {
            $channel = ChatChannel::query()->create(['kind' => ChatChannel::DIRECT]);
            $channel->members()->attach([$user->id, $person->id]);

            return $channel;
        });

        return to_route('messages', $channel);
    }
}
