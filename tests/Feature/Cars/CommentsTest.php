<?php

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Umar Khan']);
    $this->aiko = User::factory()->create(['name' => 'Aiko Sato']);
    $this->car = Car::factory()->create();
});

function comment(array $data)
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->post(route('cars.comments.store', test()->car), $data);
}

it('posts a comment and logs it', function () {
    comment(['body' => '  Has the EC been received?  '])->assertSessionHasNoErrors();

    expect(Comment::sole()->only('user_id', 'parent_id', 'body'))
        ->toBe(['user_id' => $this->user->id, 'parent_id' => null, 'body' => 'Has the EC been received?'])
        ->and(ActivityLog::where('type', 'comment')->sole()->only('field', 'message'))
        ->toBe(['field' => 'comment.posted', 'message' => 'Has the EC been received?']);
});

it('records @mentions by first or full name, never the writer', function () {
    $deactivated = User::factory()->create(['name' => 'Ken Ito', 'deactivated_at' => now()]);

    comment(['body' => '@aiko please check, cc @Umar and @Ken Ito']);

    expect(Comment::sole()->mentions->pluck('id')->all())->toBe([$this->aiko->id]);
});

it('threads replies one level deep', function () {
    comment(['body' => 'Is payment confirmed?']);
    $thread = Comment::sole();

    comment(['body' => 'Yes, today.', 'parent_id' => $thread->id])->assertSessionHasNoErrors();
    $reply = Comment::latest('id')->first();
    comment(['body' => 'Thanks', 'parent_id' => $reply->id]);

    expect(Comment::whereNotNull('parent_id')->pluck('parent_id')->unique()->all())->toBe([$thread->id]);
});

it('refuses replies to another car’s comment, and empty or long comments', function () {
    $foreign = Car::factory()->create()->comments()->create(['body' => 'elsewhere', 'user_id' => $this->aiko->id]);

    comment(['body' => 'hi', 'parent_id' => $foreign->id])->assertSessionHasErrors('parent_id');
    comment(['body' => ''])->assertSessionHasErrors('body');
    comment(['body' => str_repeat('x', 2001)])->assertSessionHasErrors('body');

    expect($this->car->comments()->count())->toBe(0);
});

it('works on closed cars too', function () {
    $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();

    comment(['body' => 'Why was this cancelled?'])->assertSessionHasNoErrors();
});

it('gives the drawer the threads with replies and the people', function () {
    comment(['body' => 'First']);
    comment(['body' => 'Reply', 'parent_id' => Comment::sole()->id]);

    $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('drawer.comments.threads.0.body', 'First')
            ->where('drawer.comments.threads.0.user', 'Umar Khan')
            ->where('drawer.comments.threads.0.replies.0.body', 'Reply')
            ->where('drawer.comments.people', ['Aiko Sato', 'Umar Khan']));
});
