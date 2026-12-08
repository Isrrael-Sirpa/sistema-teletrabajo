<?php

namespace App\Http\Controllers;

use App\Models\ActivityFile;
use App\Models\WorkActivity;
use App\Services\WorkActivityFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class WorkActivityFileController extends Controller
{
    public function store(Request $request, WorkActivity $activity, WorkActivityFileService $files): RedirectResponse
    {
        Gate::authorize('attachFile', $activity);
        $maxKb = (int) config('documents.uploads.max_size_kb', 20_480);
        $maxFiles = (int) config('documents.uploads.max_files_per_request', 10);
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', "max:{$maxFiles}"],
            'files.*' => ['file', "max:{$maxKb}"],
        ]);
        $files->store($request->user(), $activity, $data['files']);

        return back()->with('status', 'Archivo adjuntado a la actividad.');
    }

    public function download(WorkActivity $activity, ActivityFile $activityFile)
    {
        Gate::authorize('view', $activity);
        abort_unless($activityFile->activity_id === $activity->getKey(), 404);
        abort_unless(Storage::disk($activityFile->disk)->exists($activityFile->path), 404);

        return Storage::disk($activityFile->disk)->download(
            $activityFile->path,
            $this->safeDownloadName($activityFile->original_name),
            [
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ],
        );
    }

    public function preview(WorkActivity $activity, ActivityFile $activityFile)
    {
        Gate::authorize('view', $activity);
        abort_unless($activityFile->activity_id === $activity->getKey(), 404);
        abort_unless(in_array($activityFile->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true), 404);
        abort_unless(Storage::disk($activityFile->disk)->exists($activityFile->path), 404);

        return Storage::disk($activityFile->disk)->response(
            $activityFile->path,
            $this->safeDownloadName($activityFile->original_name),
            [
                'Content-Type' => $activityFile->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ],
            'inline',
        );
    }

    private function safeDownloadName(string $name): string
    {
        $sanitized = preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/', '_', $name);

        return is_string($sanitized) && $sanitized !== '' ? $sanitized : 'archivo';
    }

    public function destroy(Request $request, WorkActivity $activity, ActivityFile $activityFile): RedirectResponse
    {
        Gate::authorize('deleteOwnFile', $activity);
        abort_unless($activityFile->activity_id === $activity->getKey(), 404);
        abort_unless($activityFile->uploaded_by === $request->user()->getKey(), 403);
        Storage::disk($activityFile->disk)->delete($activityFile->path);
        $activityFile->delete();

        return back()->with('status', 'Archivo retirado de la actividad.');
    }
}
