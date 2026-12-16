<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToUser;
use App\Models\Activity;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ActivityMediaController extends Controller
{
    use ScopesToUser;

    public function store(Request $request, Activity $activity)
    {
        $this->authorizeActivityManagement();
        $this->authorizeOwnership($activity);

        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'collection' => ['required', Rule::in(array_keys(Activity::MEDIA_COLLECTIONS))],
        ]);

        $activity->addMediaFromRequest('file')
            ->usingFileName($request->file('file')->getClientOriginalName())
            ->toMediaCollection($request->collection);

        if ($request->collection === 'proof' && $activity->completeIfEvidenceSubmitted()) {
            $activity->save();
            app(NotificationService::class)->markActivityDueActioned($activity);
        }

        return back()->with('success', 'Media berhasil diunggah.');
    }

    public function destroy(Activity $activity, Media $media)
    {
        $this->authorizeActivityManagement();
        $this->authorizeOwnership($activity);

        if ($media->model_type !== Activity::class || (string) $media->model_id !== (string) $activity->id) {
            abort(404);
        }

        if (! in_array($media->collection_name, array_keys(Activity::MEDIA_COLLECTIONS), true)) {
            abort(404);
        }

        if ($media->collection_name === 'proof'
            && $activity->completionEvidenceIsRequired()
            && $activity->getMedia('proof')->count() <= 1) {
            return back()->with('error', 'Bukti wajib tetap tersedia setelah waktu activity selesai.');
        }

        $media->delete();

        return back()->with('success', 'Media berhasil dihapus.');
    }

    protected function authorizeOwnership(Activity $activity): void
    {
        if (! $this->isAdmin() && ! auth()->user()?->isFinance() && $activity->assigned_to !== auth()->id() && $activity->created_by !== auth()->id()) {
            abort(403, 'You do not have access to this activity.');
        }
    }

    protected function authorizeActivityManagement(): void
    {
        abort_if(auth()->user()?->isFinance(), 403, 'Finance hanya dapat melihat activity.');
    }
}
