<?php

namespace App\Http\Controllers;

use App\Actions\Documents\Documents;
use App\Models\Car;
use App\Models\Document;
use App\Support\DocumentCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents tab: upload, view (served only through here, never from a
 * public URL), delete, and the cover photo.
 */
class DocumentController extends Controller
{
    public function __construct(private Documents $documents) {}

    public function store(Request $request, Car $car): RedirectResponse
    {
        Gate::authorize('update', $car);

        $type = (string) $request->input('type');
        $validated = $request->validate([
            'type' => ['required', Rule::in(DocumentCatalog::types())],
            'files' => ['required', 'array', 'min:1', 'max:'.(DocumentCatalog::multiple($type) ? 20 : 1)],
            'files.*' => ['file', 'max:'.config('flow.upload_max_kilobytes'), 'mimes:'.implode(',', config('flow.upload_mimes'))],
            'replace' => ['sometimes', 'boolean'],
        ]);

        $this->documents->upload($car, $validated['type'], $validated['files'], (bool) ($validated['replace'] ?? false), $request->user());

        return back()->with('toast', ['key' => 'documents.toast.uploaded', 'params' => ['folder' => $car->folder_no]]);
    }

    public function show(Car $car, Document $document): StreamedResponse
    {
        Gate::authorize('view', $car);

        return Storage::disk($document->disk)->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=300',
        ], 'inline');
    }

    public function destroy(Request $request, Car $car, Document $document): RedirectResponse
    {
        Gate::authorize('update', $car);

        $this->documents->delete($document, $request->user());

        return back()->with('toast', ['key' => 'documents.toast.deleted', 'params' => ['folder' => $car->folder_no]]);
    }

    public function cover(Car $car, Document $document): RedirectResponse
    {
        Gate::authorize('update', $car);

        $this->documents->cover($document);

        return back()->with('toast', ['key' => 'documents.toast.cover', 'params' => ['folder' => $car->folder_no]]);
    }
}
