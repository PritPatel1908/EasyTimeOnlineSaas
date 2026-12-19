@php
    $selectedDepartmentIds = old('department_ids', $announcement->exists ? $announcement->departments->modelKeys() : []);
    $selectedDepartmentIds = array_map('strval', (array) $selectedDepartmentIds);
@endphp

@if ($errors->any())<div class="alert alert-danger mb-3">Please correct the highlighted fields.</div>@endif
<div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Basic Information</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="announcement_from_date" class="form-label">From Date &amp; Time <span class="text-danger">*</span></label>
                <input id="announcement_from_date" type="datetime-local" step="1" name="from_date" value="{{ old('from_date', $announcement->from_date?->format('Y-m-d\TH:i:s')) }}" class="form-control @error('from_date') is-invalid @enderror" required>
                <div class="form-text">The announcement becomes visible at this time.</div>
                <x-validation-error field="from_date" />
            </div>
            <div class="col-md-6 mb-3">
                <label for="announcement_to_date" class="form-label">To Date &amp; Time <span class="text-danger">*</span></label>
                <input id="announcement_to_date" type="datetime-local" step="1" name="to_date" value="{{ old('to_date', $announcement->to_date?->format('Y-m-d\TH:i:s')) }}" class="form-control @error('to_date') is-invalid @enderror" required>
                <div class="form-text">For a full-day announcement, set the end time to 11:59:59 PM.</div>
                <x-validation-error field="to_date" />
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Department Assignment</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-12 mb-3">
                <label for="announcement_departments" class="form-label">Departments <span class="text-danger">*</span></label>
                <select id="announcement_departments" name="department_ids[]" class="form-control select2 js-example-placeholder-multiple js-states @error('department_ids') is-invalid @enderror" data-placeholder="Select departments" multiple required>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected(in_array((string) $department->id, $selectedDepartmentIds, true))>{{ $department->name }}</option>
                    @endforeach
                </select>
                <div class="form-text">Select one or more departments.</div>
                <x-validation-error field="department_ids" />
                <x-validation-error field="department_ids.*" />
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Announcement Message</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-12 mb-3">
                <label for="announcement_message" class="form-label">Message <span class="text-danger">*</span></label>
                <textarea id="announcement_message" name="message" rows="5" class="form-control @error('message') is-invalid @enderror" required>{{ old('message', $announcement->message) }}</textarea>
                <x-validation-error field="message" />
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Attachment</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-12 mb-3">
                <label for="announcement_attachment" class="form-label">Attachment</label>
                <input id="announcement_attachment" type="file" name="attachment" class="form-control @error('attachment') is-invalid @enderror" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.webp,.zip">
                <div class="form-text">PDF, Office documents, text, CSV, images, or ZIP; maximum 10 MB.</div>
                <x-validation-error field="attachment" />
                @if ($announcement->attachment)
                    <div class="mt-2">
                        <a href="{{ url('company-structure/announcements/'.$announcement->id.'/attachment') }}"><i class="ti ti-download me-1"></i>Download current attachment</a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
