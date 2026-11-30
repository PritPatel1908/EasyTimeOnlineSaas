@php
    $calendarEvent = $calendarEvent ?? new \App\Models\Tenant\CalendarEvent();
    $startAt = old(
        'start_at',
        $calendarEvent->exists
            ? $calendarEvent->start_at->format('Y-m-d\TH:i')
            : ($startAt ?? now()->format('Y-m-d\TH:i'))
    );
    $eventTypes = [
        'team_meeting' => 'Team Meeting',
        'general_meeting' => 'General Meeting',
        'emergency_meeting' => 'Emergency Meeting',
    ];
    $savedMasterIds = collect($calendarEvent->master_ids ?? [])
        ->groupBy('type')
        ->map(fn ($selections) => $selections->pluck('id')->map(fn ($id) => (string) $id)->all())
        ->all();
    $selectedMasterIds = collect(old('master_ids', $savedMasterIds))
        ->map(fn ($ids) => array_map('strval', (array) $ids))
        ->all();
@endphp

@if ($errors->any())
    <div class="alert alert-danger" role="alert">Please correct the highlighted fields.</div>
@endif

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label" for="calendar-event-title">Event Name <span class="text-danger">*</span></label>
        <input id="calendar-event-title" type="text" name="title" maxlength="255" required
            class="form-control @error('title') is-invalid @enderror"
            value="{{ old('title', $calendarEvent->title) }}">
        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label" for="calendar-event-type">Event Type <span class="text-danger">*</span></label>
        <select id="calendar-event-type" name="event_type" class="form-control select2 @error('event_type') is-invalid @enderror" required>
            @foreach ($eventTypes as $value => $label)
                <option value="{{ $value }}" @selected(old('event_type', $calendarEvent->event_type ?? 'team_meeting') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('event_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label" for="calendar-event-start">Starts <span class="text-danger">*</span></label>
        <input id="calendar-event-start" type="datetime-local" name="start_at"
            class="form-control @error('start_at') is-invalid @enderror" value="{{ $startAt }}" required>
        @error('start_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label" for="calendar-event-end">Ends</label>
        <input id="calendar-event-end" type="datetime-local" name="end_at"
            class="form-control @error('end_at') is-invalid @enderror"
            value="{{ old('end_at', $calendarEvent->end_at?->format('Y-m-d\TH:i')) }}">
        @error('end_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-12 mb-3">
        <div class="form-check form-check-lg form-switch">
            <input id="calendar-event-all-day" type="checkbox" name="all_day" value="1" role="switch"
                class="form-check-input @error('all_day') is-invalid @enderror"
                @checked(old('all_day', $calendarEvent->all_day ?? false))>
            <label class="form-check-label" for="calendar-event-all-day">All day event</label>
        </div>
        @error('all_day')<div class="text-danger fs-12 mt-1">{{ $message }}</div>@enderror
    </div>
    @foreach ($masterOptions as $type => $masterGroup)
        <div class="col-md-6 mb-3">
            <label class="form-label" for="calendar-master-{{ $type }}">{{ $masterGroup['label'] }}</label>
            <select id="calendar-master-{{ $type }}" name="master_ids[{{ $type }}][]" multiple
                class="form-control js-example-placeholder-multiple @error('master_ids') is-invalid @enderror"
                data-placeholder="Select {{ strtolower($masterGroup['label']) }}">
                @foreach ($masterGroup['records'] as $record)
                    <option value="{{ $record['id'] }}"
                        @selected(in_array((string) $record['id'], $selectedMasterIds[$type] ?? [], true))>
                        {{ $record['name'] }}
                    </option>
                @endforeach
            </select>
        </div>
    @endforeach
    @error('master_ids')<div class="col-12 text-danger fs-12 mb-3">{{ $message }}</div>@enderror
    <div class="col-12 mb-3">
        <label class="form-label" for="calendar-event-description">Description</label>
        <textarea id="calendar-event-description" name="description" rows="4" maxlength="5000"
            class="form-control @error('description') is-invalid @enderror">{{ old('description', $calendarEvent->description) }}</textarea>
        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

<script>
    (function () {
        var allDayToggle = document.getElementById('calendar-event-all-day');
        var endField = document.getElementById('calendar-event-end');

        if (!allDayToggle || !endField) {
            return;
        }

        function syncEndField() {
            endField.disabled = allDayToggle.checked;
        }

        allDayToggle.addEventListener('change', syncEndField);
        syncEndField();
    })();
</script>
