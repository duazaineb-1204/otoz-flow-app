<?php

namespace App\Http\Controllers;

use App\Actions\Comments\PostComment;
use App\Models\Car;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The car drawer's Chat tab. Any active user may talk about any car,
 * closed ones included.
 */
class CommentController extends Controller
{
    public function store(Request $request, Car $car, PostComment $post): RedirectResponse
    {
        Gate::authorize('view', $car);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $post->handle($car, trim($validated['body']), $validated['parent_id'] ?? null, $request->user());

        return back();
    }
}
