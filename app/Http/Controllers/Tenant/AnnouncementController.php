<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreAnnouncementRequest;
use App\Http\Requests\Tenant\UpdateAnnouncementRequest;
use App\Models\Tenant\Announcement;
use App\Models\Tenant\Department;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('company-structure.announcements.index', [
            'announcements' => $this->paginateClientSide(Announcement::query()
                ->with(['departments', 'user'])
                ->latest('id')),
        ]);
    }

    public function create(): View
    {
        return view('company-structure.announcements.create', [
            'announcement' => new Announcement(),
            'departments' => Department::query()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreAnnouncementRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $departmentIds = $validated['department_ids'];
        $this->ensureDepartmentsAreVisible($departmentIds);
        $file = $request->file('attachment');
        $attachmentPath = $file?->store('announcements', 'local');

        if ($file !== null && $attachmentPath === false) {
            throw new \RuntimeException('The announcement attachment could not be stored.');
        }

        try {
            DB::transaction(function () use ($validated, $departmentIds, $attachmentPath): void {
                $announcement = Announcement::query()->create([
                    'from_date' => $validated['from_date'],
                    'to_date' => $validated['to_date'],
                    'message' => $validated['message'],
                    'attachment' => $attachmentPath,
                    'user_id' => Auth::guard('tenant')->id(),
                ]);
                $announcement->departments()->sync($departmentIds);
            });
        } catch (Throwable $exception) {
            if ($attachmentPath !== null) {
                Storage::disk('local')->delete($attachmentPath);
            }

            throw $exception;
        }

        return redirect(url('company-structure/announcements'))->with('success', 'Announcement created successfully.');
    }

    public function show(Request $request): View
    {
        $announcement = Announcement::query()
            ->with(['departments', 'user'])
            ->findOrFail($request->route('announcement'));

        return view('company-structure.announcements.show', compact('announcement'));
    }

    public function edit(Request $request): View
    {
        $announcement = Announcement::query()
            ->with('departments')
            ->findOrFail($request->route('announcement'));

        return view('company-structure.announcements.edit', [
            'announcement' => $announcement,
            'departments' => Department::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateAnnouncementRequest $request): RedirectResponse
    {
        $announcement = Announcement::query()->findOrFail($request->route('announcement'));
        $validated = $request->validated();
        $departmentIds = $validated['department_ids'];
        $this->ensureDepartmentsAreVisible($departmentIds);

        $file = $request->file('attachment');
        $newAttachmentPath = $file?->store('announcements', 'local');

        if ($file !== null && $newAttachmentPath === false) {
            throw new \RuntimeException('The announcement attachment could not be stored.');
        }

        $oldAttachmentPath = $announcement->attachment;

        try {
            DB::transaction(function () use ($announcement, $validated, $departmentIds, $newAttachmentPath): void {
                $announcement->update([
                    'from_date' => $validated['from_date'],
                    'to_date' => $validated['to_date'],
                    'message' => $validated['message'],
                    'attachment' => $newAttachmentPath ?? $announcement->attachment,
                ]);
                $announcement->departments()->sync($departmentIds);
            });
        } catch (Throwable $exception) {
            if ($newAttachmentPath !== null) {
                Storage::disk('local')->delete($newAttachmentPath);
            }

            throw $exception;
        }

        if ($newAttachmentPath !== null && $oldAttachmentPath !== null) {
            Storage::disk('local')->delete($oldAttachmentPath);
        }

        return redirect(url('company-structure/announcements'))->with('success', 'Announcement updated successfully.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $announcement = Announcement::query()->findOrFail($request->route('announcement'));
        $attachmentPath = $announcement->attachment;

        DB::transaction(function () use ($announcement): void {
            $announcement->departments()->detach();
            $announcement->delete();
        });

        if ($attachmentPath !== null) {
            Storage::disk('local')->delete($attachmentPath);
        }

        return redirect(url('company-structure/announcements'))->with('success', 'Announcement deleted successfully.');
    }

    public function downloadAttachment(Request $request): StreamedResponse
    {
        $announcement = Announcement::query()->findOrFail($request->route('announcement'));
        abort_unless($announcement->attachment !== null && Storage::disk('local')->exists($announcement->attachment), 404);

        return Storage::disk('local')->download(
            $announcement->attachment,
            basename($announcement->attachment),
        );
    }

    /**
     * @param array<int, int|string> $departmentIds
     */
    private function ensureDepartmentsAreVisible(array $departmentIds): void
    {
        $visibleCount = Department::query()->whereKey($departmentIds)->count();

        if ($visibleCount !== count($departmentIds)) {
            throw ValidationException::withMessages([
                'department_ids' => 'One or more selected departments are not available under your data policy.',
            ]);
        }
    }
}
