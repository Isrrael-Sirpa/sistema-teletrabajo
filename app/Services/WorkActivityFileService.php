<?php

namespace App\Services;

use App\Models\ActivityFile;
use App\Models\User;
use App\Models\WorkActivity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class WorkActivityFileService
{
    /** @param array<int, UploadedFile> $files */
    public function store(User $actor, WorkActivity $activity, array $files): void
    {
        $maxFiles = (int) config('documents.uploads.max_files_per_request', 10);
        if ($files === [] || count($files) > $maxFiles) {
            throw ValidationException::withMessages([
                'files' => "Seleccione entre 1 y {$maxFiles} archivos.",
            ]);
        }

        $preparedFiles = array_map(
            fn (UploadedFile $file): array => $this->validateAndDescribe($file),
            $files,
        );
        $disk = (string) config('documents.disk');
        $storedPaths = [];

        try {
            DB::transaction(function () use ($actor, $activity, $preparedFiles, $disk, &$storedPaths): void {
                foreach ($preparedFiles as $prepared) {
                    $storedName = Str::uuid()->toString().'.'.$prepared['extension'];
                    $path = Storage::disk($disk)->putFileAs('activities/'.$activity->public_id, $prepared['file'], $storedName);

                    if (! is_string($path) || $path === '') {
                        throw new RuntimeException('No fue posible almacenar el archivo en el disco privado.');
                    }

                    $storedPaths[] = $path;
                    ActivityFile::query()->create([
                        'activity_id' => $activity->getKey(),
                        'uploaded_by' => $actor->getKey(),
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => $prepared['original_name'],
                        'mime_type' => $prepared['detected_mime_type'],
                        'size_bytes' => Storage::disk($disk)->size($path),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                try {
                    Storage::disk($disk)->delete($path);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $exception;
        }
    }

    /** @return array{file: UploadedFile, original_name: string, extension: string, detected_mime_type: string} */
    private function validateAndDescribe(UploadedFile $file): array
    {
        $originalName = $file->getClientOriginalName();

        if ($originalName === ''
            || str_contains($originalName, '/')
            || str_contains($originalName, '\\')
            || preg_match('/[\x00-\x1F\x7F]/u', $originalName)
            || mb_strlen($originalName) > 255) {
            throw ValidationException::withMessages([
                'files' => 'Uno de los archivos tiene un nombre no permitido.',
            ]);
        }

        $extension = Str::lower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = config('documents.uploads.extensions', []);

        if (! in_array($extension, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                'files' => "El formato .{$extension} no está permitido.",
            ]);
        }

        $size = $file->getSize();
        $maxBytes = (int) config('documents.uploads.max_size_kb', 20_480) * 1024;

        if (! is_int($size) || $size <= 0 || $size > $maxBytes) {
            throw ValidationException::withMessages([
                'files' => 'El archivo está vacío o supera el tamaño máximo permitido.',
            ]);
        }

        $detectedMime = Str::lower((string) $file->getMimeType());
        $allowedMimes = config("documents.uploads.mime_types_by_extension.{$extension}", []);

        if ($detectedMime === 'application/octet-stream'
            || ! in_array($detectedMime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'files' => "El contenido de {$originalName} no coincide con su formato.",
            ]);
        }

        return [
            'file' => $file,
            'original_name' => $originalName,
            'extension' => $extension,
            'detected_mime_type' => $detectedMime,
        ];
    }
}
