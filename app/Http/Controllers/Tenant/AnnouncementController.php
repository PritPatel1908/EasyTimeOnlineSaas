<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreAnnouncementRequest;
use App\Http\Requests\Tenant\UpdateAnnouncementRequest;
use App\Models\Tenant\Announcement;
use App\Models\Tenant\Department;
use App\Models\Tenant\Scopes\DataPolicyFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
        $visibleDepartmentIds = Announcement::visibleDepartmentIdsFor(Auth::guard('tenant')->user());

        return view('company-structure.announcements.index', [
            'announcements' => $this->paginateClientSide($this->visibleAnnouncements()
                ->with([
                    'departments' => function (BelongsToMany $query) use ($visibleDepartmentIds): void {
                        $this->constrainVisibleDepartments($query, $visibleDepartmentIds);
                    },
                    'user',
                ])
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
        $validated['from_date'] = $this->normalizeAnnouncementDateTime($validated['from_date'], false);
        $validated['to_date'] = $this->normalizeAnnouncementDateTime($validated['to_date'], true);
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
        $announcement = $this->visibleAnnouncementDetails($request->route('announcement'));

        return view('company-structure.announcements.show', compact('announcement'));
    }

    public function dashboardModal(Request $request): View
    {
        $announcement = $this->visibleAnnouncementDetails($request->route('announcement'));

        return view('company-structure.announcements.partials.detail-content', compact('announcement'));
    }

    public function edit(Request $request): View
    {
        $visibleDepartmentIds = Announcement::visibleDepartmentIdsFor(Auth::guard('tenant')->user());
        $announcement = $this->visibleAnnouncements()
            ->with([
                'departments' => function (BelongsToMany $query) use ($visibleDepartmentIds): void {
                    $this->constrainVisibleDepartments($query, $visibleDepartmentIds);
                },
            ])
            ->findOrFail($request->route('announcement'));

        return view('company-structure.announcements.edit', [
            'announcement' => $announcement,
            'departments' => Department::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateAnnouncementRequest $request): RedirectResponse
    {
        $announcement = $this->visibleAnnouncements()->findOrFail($request->route('announcement'));
        $validated = $request->validated();
        $validated['from_date'] = $this->normalizeAnnouncementDateTime($validated['from_date'], false);
        $validated['to_date'] = $this->normalizeAnnouncementDateTime($validated['to_date'], true);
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
        $announcement = $this->visibleAnnouncements()->findOrFail($request->route('announcement'));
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
        $announcement = $this->visibleAnnouncements()->findOrFail($request->route('announcement'));
        abort_unless($announcement->attachment !== null && Storage::disk('local')->exists($announcement->attachment), 404);

        return Storage::disk('local')->download(
            $announcement->attachment,
            basename($announcement->attachment),
        );
    }

    public function previewAttachment(Request $request): StreamedResponse
    {
        $announcement = $this->visibleAnnouncements()->findOrFail($request->route('announcement'));
        $attachmentPath = $announcement->attachment;
        abort_unless($attachmentPath !== null && Storage::disk('local')->exists($attachmentPath), 404);
        $mimeType = Storage::disk('local')->mimeType($attachmentPath);
        abort_unless(in_array($mimeType, [
            'application/pdf',
            'image/gif',
            'image/jpeg',
            'image/png',
            'image/webp',
        ], true), 404);

        return Storage::disk('local')->response(
            $attachmentPath,
            basename($attachmentPath),
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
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

    private function normalizeAnnouncementDateTime(string $value, bool $isEnd): string
    {
        $dateTime = Carbon::parse($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $dateTime = $isEnd ? $dateTime->endOfDay() : $dateTime->startOfDay();
        }

        return $dateTime->format('Y-m-d H:i:s');
    }

    private function visibleAnnouncements(): Builder
    {
        return Announcement::query()->visibleTo(Auth::guard('tenant')->user());
    }

    private function visibleAnnouncementDetails(int|string $announcementId): Announcement
    {
        $visibleDepartmentIds = Announcement::visibleDepartmentIdsFor(Auth::guard('tenant')->user());

        return $this->visibleAnnouncements()
            ->with([
                'departments' => function (BelongsToMany $query) use ($visibleDepartmentIds): void {
                    $this->constrainVisibleDepartments($query, $visibleDepartmentIds);
                },
                'user',
            ])
            ->findOrFail($announcementId);
    }

    /**
     * @param array<int, int>|null $visibleDepartmentIds
     */
    private function constrainVisibleDepartments(BelongsToMany $query, ?array $visibleDepartmentIds): void
    {
        if ($visibleDepartmentIds !== null) {
            $query
                ->withoutGlobalScopes([DataPolicyFilter::class])
                ->whereIn('departments.id', $visibleDepartmentIds);
        }
    }
}
