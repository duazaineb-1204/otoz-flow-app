<?php

namespace App\Actions\Documents;

use App\Actions\Tasks\Tasks;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Document;
use App\Models\User;
use App\Support\DocumentCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Documents (PLAN.md 4.6):
 *
 * - upload: one file per type, several for yard pictures, a new version
 *   for Copy BL. Replacing an existing file needs `replace` (the user
 *   confirmed); the old file is removed. The same file (sha256) twice on
 *   one car is refused. An auction sheet or invoice marks the car as
 *   bought at an auction site.
 * - delete: removes the file for good (Copy BL keeps its versions).
 * - cover: one yard picture becomes the car's photo.
 */
class Documents
{
    public function __construct(private Tasks $tasks) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return list<Document>
     */
    public function upload(Car $car, string $type, array $files, bool $replace, User $user): array
    {
        $hashes = array_map(fn (UploadedFile $file) => hash_file('sha256', $file->getRealPath()), $files);

        if (count(array_unique($hashes)) !== count($hashes)) {
            throw ValidationException::withMessages(['files' => __('documents.same_file_twice')]);
        }

        $duplicate = $car->documents()->whereIn('sha256', $hashes)->first();

        if ($duplicate !== null) {
            throw ValidationException::withMessages(['files' => __('documents.duplicate', [
                'type' => __("documents.types.{$duplicate->type}"),
            ])]);
        }

        $existing = $car->documents()->where('type', $type)->get();
        $replacing = $existing->isNotEmpty() && ! DocumentCatalog::multiple($type) && ! DocumentCatalog::versioned($type);

        if ($replacing && ! $replace) {
            throw ValidationException::withMessages(['replace' => __('documents.confirm_replace')]);
        }

        $disk = DocumentCatalog::disk();
        $stored = [];

        try {
            $documents = DB::transaction(function () use ($car, $type, $files, $hashes, $existing, $replacing, $user, $disk, &$stored) {
                $version = DocumentCatalog::versioned($type) ? (int) $existing->max('version') + 1 : 1;
                $created = [];

                foreach ($files as $index => $file) {
                    $path = $file->storeAs("cars/{$car->id}", Str::uuid().'.'.strtolower($file->extension()), $disk);
                    $stored[] = $path;

                    $created[] = $car->documents()->create([
                        'type' => $type,
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime' => $file->getMimeType(),
                        'size' => $file->getSize(),
                        'sha256' => $hashes[$index],
                        'version' => $version,
                        'uploaded_by' => $user->id,
                    ]);
                }

                if ($replacing) {
                    foreach ($existing as $old) {
                        $old->delete();
                    }
                }

                // Auction papers mean the car was bought at an auction site (reference).
                if (in_array($type, ['auction_sheet', 'auction_invoice'], true) && $car->purchase_source !== 'auction_site') {
                    $car->forceFill(['purchase_source' => 'auction_site'])->save();
                }

                // The document a task asked for completes it (PLAN.md 4.6).
                $this->tasks->completeDocumentTasks($car->id, $type, $user);

                $car->activityLogs()->create([
                    'user_id' => $user->id,
                    'type' => ActivityLog::TYPE_DOCUMENT,
                    'field' => $replacing ? 'document.replaced' : 'document.uploaded',
                    'new_value' => $type,
                    'message' => implode(', ', array_map(fn (Document $d) => $d->original_name, $created)),
                ]);

                return $created;
            });
        } catch (\Throwable $e) {
            // Nothing saved: don't leave the new files behind.
            Storage::disk($disk)->delete($stored);

            throw $e;
        }

        // Old files go only once the new ones are safely recorded.
        if ($replacing) {
            foreach ($existing as $old) {
                Storage::disk($old->disk)->delete($old->path);
            }
        }

        return $documents;
    }

    public function delete(Document $document, User $user): void
    {
        if (! DocumentCatalog::deletable($document->type)) {
            throw ValidationException::withMessages(['document' => __('documents.keeps_versions')]);
        }

        DB::transaction(function () use ($document, $user) {
            $document->delete();

            $document->car->activityLogs()->create([
                'user_id' => $user->id,
                'type' => ActivityLog::TYPE_DOCUMENT,
                'field' => 'document.deleted',
                'new_value' => $document->type,
                'message' => $document->original_name,
            ]);
        });

        Storage::disk($document->disk)->delete($document->path);
    }

    public function cover(Document $document): void
    {
        if ($document->type !== 'yard_pictures' || ! $document->isImage()) {
            throw ValidationException::withMessages(['document' => __('documents.cover_photo_only')]);
        }

        DB::transaction(function () use ($document) {
            $document->car->documents()->where('is_cover', true)->update(['is_cover' => false]);
            $document->forceFill(['is_cover' => true])->save();
        });
    }
}
