<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Area;
use App\Models\Tenant\CanteenFacility;
use App\Models\Tenant\Category;
use App\Models\Tenant\CalendarEvent;
use App\Models\Tenant\Company;
use App\Models\Tenant\Department;
use App\Models\Tenant\Designation;
use App\Models\Tenant\Location;
use App\Models\Tenant\Machine;
use App\Models\Tenant\SubDepartment;
use App\Models\Tenant\Team;
use App\Models\Tenant\Unit;
use App\Models\Tenant\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CalendarEventController extends Controller
{
    private const MASTER_SOURCES = [
        'company' => ['label' => 'Company', 'model' => Company::class],
        'location' => ['label' => 'Location', 'model' => Location::class],
        'department' => ['label' => 'Department', 'model' => Department::class],
        'sub_department' => ['label' => 'Sub Department', 'model' => SubDepartment::class],
        'unit' => ['label' => 'Unit (Mill)', 'model' => Unit::class],
        'team' => ['label' => 'Team', 'model' => Team::class],
        'canteen_facility' => ['label' => 'Canteen Facility', 'model' => CanteenFacility::class],
        'area' => ['label' => 'Area', 'model' => Area::class],
        'machine' => ['label' => 'Machine', 'model' => Machine::class],
        'category' => ['label' => 'Category', 'model' => Category::class],
        'designation' => ['label' => 'Designation', 'model' => Designation::class],
        'employee' => ['label' => 'Employee', 'model' => User::class],
    ];

    private const EVENT_TYPES = [
        'team_meeting' => 'Team Meeting',
        'general_meeting' => 'General Meeting',
        'emergency_meeting' => 'Emergency Meeting',
    ];

    private const EVENT_COLORS = [
        'team_meeting' => ['background' => '#d1f3e0', 'border' => '#16a34a', 'text' => '#166534'],
        'general_meeting' => ['background' => '#dbeafe', 'border' => '#3b82f6', 'text' => '#1e40af'],
        'emergency_meeting' => ['background' => '#ffd6d6', 'border' => '#ef4444', 'text' => '#991b1b'],
        // Keep existing saved events renderable after limiting new event types.
        'leave' => ['background' => '#fff2cc', 'border' => '#eab308', 'text' => '#854d0e'],
        'holiday' => ['background' => '#ffd6d6', 'border' => '#ef4444', 'text' => '#991b1b'],
        'attendance' => ['background' => '#cffafe', 'border' => '#06b6d4', 'text' => '#155e75'],
        'shift' => ['background' => '#f3e8ff', 'border' => '#a855f7', 'text' => '#6b21a8'],
        'training' => ['background' => '#dbeafe', 'border' => '#3b82f6', 'text' => '#1e40af'],
    ];

    public function index(): View
    {
        return view('calendar');
    }

    public function create(Request $request): View
    {
        $filters = $request->validate([
            'start' => ['sometimes', 'date'],
        ]);
        $startAt = isset($filters['start'])
            ? Carbon::parse($filters['start'])->format(strlen($filters['start']) === 10 ? 'Y-m-d\T09:00' : 'Y-m-d\TH:i')
            : now()->format('Y-m-d\TH:i');

        return view('calendar.create', [
            'calendarEvent' => new CalendarEvent(),
            'startAt' => $startAt,
            'masterOptions' => $this->masterOptions(),
        ]);
    }

    public function show(string $tenant, string $calendarEvent): View
    {
        $calendarEvent = CalendarEvent::query()->findOrFail($calendarEvent);

        return view('calendar.show', [
            'calendarEvent' => $calendarEvent,
            'jitsiBaseUrl' => rtrim((string) config('services.jitsi.base_url'), '/'),
            'masterSelections' => $this->masterSelectionLabels($calendarEvent->master_ids ?? []),
        ]);
    }

    public function edit(string $tenant, string $calendarEvent): View
    {
        $calendarEvent = CalendarEvent::query()->findOrFail($calendarEvent);

        return view('calendar.edit', [
            'calendarEvent' => $calendarEvent,
            'masterOptions' => $this->masterOptions(),
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'start' => ['sometimes', 'date'],
            'end' => ['sometimes', 'date', 'after:start'],
        ]);

        $query = CalendarEvent::query()->orderBy('start_at');
        if (isset($filters['start'], $filters['end'])) {
            $start = Carbon::parse($filters['start']);
            $end = Carbon::parse($filters['end']);

            $query->where('start_at', '<', $end)
                ->where(function ($query) use ($start): void {
                    $query->where('end_at', '>', $start)
                        ->orWhere(function ($query) use ($start): void {
                            $query->whereNull('end_at')->where('start_at', '>=', $start);
                        });
                });
        }

        return response()->json(
            $query->get()->map(fn (CalendarEvent $event): array => $this->toCalendarEvent($event))->values(),
        );
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validatedEventData($request);

        $event = CalendarEvent::query()->create([
            ...$data,
            'created_by' => Auth::guard('tenant')->id(),
            'jitsi_room' => 'easytime-'.Str::lower(Str::random(32)),
        ]);

        if ($request->expectsJson()) {
            return response()->json($this->toCalendarEvent($event), 201);
        }

        return redirect()->to(url('calendar'))->with('success', 'Event created successfully.');
    }

    public function update(Request $request, string $tenant, string $calendarEvent): RedirectResponse
    {
        $event = CalendarEvent::query()->findOrFail($calendarEvent);
        $event->update($this->validatedEventData($request));

        return redirect()->to(url('calendar/'.$event->id))
            ->with('success', 'Event updated successfully.');
    }

    private function validatedEventData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'event_type' => ['required', 'string', Rule::in(array_keys(self::EVENT_TYPES))],
            'start_at' => ['required', 'date'],
            'end_at' => ['nullable', 'date', 'after:start_at'],
            'all_day' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        return [
            'title' => $data['title'],
            'event_type' => $data['event_type'],
            'start_at' => Carbon::parse($data['start_at']),
            'end_at' => isset($data['end_at']) ? Carbon::parse($data['end_at']) : null,
            'all_day' => $data['all_day'] ?? false,
            'master_ids' => $this->validatedMasterIds($request),
            'description' => $data['description'] ?? null,
        ];
    }

    private function masterOptions(): array
    {
        $options = [];

        foreach (self::MASTER_SOURCES as $type => $source) {
            $model = $source['model'];
            $query = $model::query();

            if ($type === 'employee') {
                $query->where('user_type', 'employee');
            }

            $options[$type] = [
                'label' => $source['label'],
                'records' => $query
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (Model $record): array => [
                        'id' => $record->id,
                        'name' => $record->name,
                    ])
                    ->all(),
            ];
        }

        return $options;
    }

    private function validatedMasterIds(Request $request): array
    {
        $values = $request->validate([
            'master_ids' => ['sometimes', 'nullable', 'array'],
            'master_ids.*' => ['array'],
            'master_ids.*.*' => ['required', 'integer', 'min:1'],
        ])['master_ids'] ?? [];
        $masterIds = [];

        foreach ($values as $type => $ids) {
            $source = self::MASTER_SOURCES[$type] ?? null;

            if ($source === null) {
                throw ValidationException::withMessages([
                    'master_ids' => 'One or more selected master records are invalid.',
                ]);
            }

            $ids = array_values(array_unique(array_map('intval', $ids)));
            if ($ids === []) {
                continue;
            }

            $model = $source['model'];
            $query = $model::query()->whereIn('id', $ids);
            if ($type === 'employee') {
                $query->where('user_type', 'employee');
            }

            $availableIds = $query->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            if (array_diff($ids, $availableIds) !== []) {
                throw ValidationException::withMessages([
                    'master_ids' => 'One or more selected master records are no longer available.',
                ]);
            }

            foreach ($ids as $id) {
                $masterIds[] = ['type' => $type, 'id' => $id];
            }
        }

        return $masterIds;
    }

    private function masterSelectionLabels(array $masterIds): array
    {
        $recordsByType = [];

        foreach (collect($masterIds)->groupBy('type') as $type => $selections) {
            $source = self::MASTER_SOURCES[$type] ?? null;
            if ($source === null) {
                continue;
            }

            $model = $source['model'];
            $query = $model::query();
            if ($type === 'employee') {
                $query->where('user_type', 'employee');
            }

            $recordsByType[$type] = $query
                ->whereIn('id', $selections->pluck('id'))
                ->get(['id', 'name'])
                ->keyBy('id');
        }

        return collect($masterIds)
            ->map(function (array $selection) use ($recordsByType): array {
                $type = $selection['type'];
                $source = self::MASTER_SOURCES[$type] ?? null;
                $record = $source === null
                    ? null
                    : ($recordsByType[$type]->get($selection['id'] ?? null) ?? null);

                return [
                    'type' => $source['label'] ?? 'Master',
                    'name' => $record?->name ?? 'Unavailable record #'.($selection['id'] ?? ''),
                ];
            })
            ->all();
    }

    private function toCalendarEvent(CalendarEvent $event): array
    {
        $colors = self::EVENT_COLORS[$event->event_type];

        return [
            'id' => (string) $event->id,
            'title' => $event->title,
            'url' => url('calendar/'.$event->id),
            'start' => $event->all_day
                ? $event->start_at->toDateString()
                : $event->start_at->toIso8601String(),
            'end' => $event->end_at === null
                ? null
                : ($event->all_day ? $event->end_at->toDateString() : $event->end_at->toIso8601String()),
            'allDay' => $event->all_day,
            'backgroundColor' => $colors['background'],
            'borderColor' => $colors['border'],
            'textColor' => $colors['text'],
            'extendedProps' => [
                'event_type' => $event->event_type,
                'location' => $event->location,
                'master_ids' => $event->master_ids ?? [],
                'jitsi_room' => $event->jitsi_room,
                'description' => $event->description,
            ],
        ];
    }
}
