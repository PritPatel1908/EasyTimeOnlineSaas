@php
    $application = $application ?? null;
    $toIds = static function ($value) {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = json_last_error() === JSON_ERROR_NONE ? $decoded : [$value];
        }

        return array_map('strval', (array) $value);
    };
    $selectedUsers = array_map('strval', (array) old('users', $application?->Users->pluck('id')->all() ?? []));
    $selectedLocations = $toIds(old('location_ids', []));
    $selectedCompanies = $toIds(old('company_ids', []));
    $employeeFilterFields = [
        'department_id' => ['label' => 'Department', 'options' => $departments],
        'sub_department_id' => ['label' => 'Sub Department', 'options' => $subDepartments],
        'category_id' => ['label' => 'Category', 'options' => $categories],
        'sub_category_id' => ['label' => 'Sub Category', 'options' => $subCategories],
        'designation_id' => ['label' => 'Designation', 'options' => $designations],
        'grade_id' => ['label' => 'Grade', 'options' => $grades],
        'unit_id' => ['label' => 'Unit', 'options' => $units],
        'bus_route_id' => ['label' => 'Bus Route', 'options' => $busRoutes],
    ];
@endphp

@if ($errors->any())
    <div class="alert alert-danger mb-3">Please correct the highlighted fields.</div>
@endif

<div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">OD Information</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label" for="od_start_date_time">OD Start Date &amp; Time <span class="text-danger">*</span></label>
                <input id="od_start_date_time" name="od_start_date_time" type="datetime-local" required
                    class="form-control @error('od_start_date_time') is-invalid @enderror"
                    value="{{ old('od_start_date_time', $application?->od_start_date_time?->format('Y-m-d\TH:i')) }}">
                <x-validation-error field="od_start_date_time" />
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label" for="od_end_date_time">OD End Date &amp; Time <span class="text-danger">*</span></label>
                <input id="od_end_date_time" name="od_end_date_time" type="datetime-local" required
                    class="form-control @error('od_end_date_time') is-invalid @enderror"
                    value="{{ old('od_end_date_time', $application?->od_end_date_time?->format('Y-m-d\TH:i')) }}">
                <x-validation-error field="od_end_date_time" />
            </div>
            <div class="col-12 mb-3">
                <label class="form-label" for="out_duty_reason">Reason</label>
                <textarea id="out_duty_reason" name="reason" rows="2" maxlength="255"
                    class="form-control @error('reason') is-invalid @enderror">{{ old('reason', $application?->reason) }}</textarea>
                <x-validation-error field="reason" />
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Filtration and Employees</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label" for="out_duty_companies">Companies</label>
                <select id="out_duty_companies" name="company_ids[]" class="form-control select2 @error('company_ids') is-invalid @enderror" multiple>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected(in_array((string) $company->id, $selectedCompanies, true))>
                            {{ $company->name }}{{ $company->code ? ' ('.$company->code.')' : '' }}
                        </option>
                    @endforeach
                </select>
                <small class="form-text text-muted">Used to filter employees.</small>
                <x-validation-error field="company_ids" />
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label" for="out_duty_locations">Locations</label>
                <select id="out_duty_locations" name="location_ids[]" class="form-control select2 @error('location_ids') is-invalid @enderror" multiple>
                    @foreach ($locations as $location)
                        <option value="{{ $location->id }}" @selected(in_array((string) $location->id, $selectedLocations, true))>
                            {{ $location->name }}{{ $location->code ? ' ('.$location->code.')' : '' }}
                        </option>
                    @endforeach
                </select>
                <small class="form-text text-muted">Used to filter employees.</small>
                <x-validation-error field="location_ids" />
            </div>
            @foreach ($employeeFilterFields as $field => $filter)
                @php($selectedFilterIds = array_map('strval', (array) old('employee_filters.'.$field, [])))
                <div class="col-md-3 mb-3">
                    <label class="form-label" for="out_duty_filter_{{ $field }}">{{ $filter['label'] }}</label>
                    <select id="out_duty_filter_{{ $field }}" name="employee_filters[{{ $field }}][]"
                        class="form-control select2 out-duty-employee-filter" multiple>
                        @foreach ($filter['options'] as $option)
                            <option value="{{ $option->id }}" @selected(in_array((string) $option->id, $selectedFilterIds, true))>
                                {{ $option->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-12 mb-3">
                <label class="form-label" for="out_duty_users">Employees</label>
                <select id="out_duty_users" name="users[]" class="form-control select2 @error('users') is-invalid @enderror" multiple>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}"
                            data-company-ids="{{ implode(',', $toIds($user->company_id)) }}"
                            data-location-ids="{{ implode(',', $toIds($user->location_id)) }}"
                            data-department-ids="{{ implode(',', $toIds($user->department_id)) }}"
                            data-sub-department-ids="{{ implode(',', $toIds($user->sub_department_id)) }}"
                            data-category-ids="{{ implode(',', $toIds($user->category_id)) }}"
                            data-sub-category-ids="{{ implode(',', $toIds($user->sub_category_id)) }}"
                            data-designation-ids="{{ implode(',', $toIds($user->designation_id)) }}"
                            data-grade-ids="{{ implode(',', $toIds($user->grade_id)) }}"
                            data-unit-ids="{{ implode(',', $toIds($user->unit_id)) }}"
                            data-bus-route-ids="{{ implode(',', $toIds($user->bus_route_id)) }}"
                            @selected(in_array((string) $user->id, $selectedUsers, true))>
                            {{ $user->name }}{{ $user->code ? ' ('.$user->code.')' : '' }}
                        </option>
                    @endforeach
                </select>
                <small class="form-text text-muted">Select employees directly, or leave empty to assign all employees matching the selected filters. Each selected employee must have an OD approval flow assigned.</small>
                <x-validation-error field="users" />
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const employeeSelect = document.getElementById('out_duty_users');
            const filters = [
                { selector: '#out_duty_companies', attribute: 'companyIds' },
                { selector: '#out_duty_locations', attribute: 'locationIds' },
                { selector: '#out_duty_filter_department_id', attribute: 'departmentIds' },
                { selector: '#out_duty_filter_sub_department_id', attribute: 'subDepartmentIds' },
                { selector: '#out_duty_filter_category_id', attribute: 'categoryIds' },
                { selector: '#out_duty_filter_sub_category_id', attribute: 'subCategoryIds' },
                { selector: '#out_duty_filter_designation_id', attribute: 'designationIds' },
                { selector: '#out_duty_filter_grade_id', attribute: 'gradeIds' },
                { selector: '#out_duty_filter_unit_id', attribute: 'unitIds' },
                { selector: '#out_duty_filter_bus_route_id', attribute: 'busRouteIds' },
            ];

            if (!employeeSelect) {
                return;
            }

            const applyEmployeeFilters = function () {
                const employeeTomSelect = employeeSelect.tomselect;
                const activeFilters = filters
                    .map(function (filter) {
                        const select = document.querySelector(filter.selector);
                        return {
                            attribute: filter.attribute,
                            values: select ? Array.from(select.selectedOptions).map(function (option) {
                                return option.value;
                            }) : [],
                        };
                    })
                    .filter(function (filter) {
                        return filter.values.length > 0;
                    });

                Array.from(employeeSelect.options).forEach(function (option) {
                    const matches = activeFilters.every(function (filter) {
                        const employeeIds = (option.dataset[filter.attribute] || '').split(',').filter(Boolean);
                        return filter.values.some(function (value) {
                            return employeeIds.includes(value);
                        });
                    });

                    option.hidden = !matches && !option.selected;
                    option.disabled = !matches && !option.selected;

                    if (employeeTomSelect && employeeTomSelect.options[option.value]) {
                        employeeTomSelect.updateOption(option.value, {
                            ...employeeTomSelect.options[option.value],
                            disabled: option.disabled,
                        });
                    }
                });

                if (employeeTomSelect) {
                    employeeTomSelect.refreshOptions(false);
                }
            };

            const syncFiltersWithEmployees = function () {
                const selectedEmployees = Array.from(employeeSelect.selectedOptions);

                if (selectedEmployees.length === 0) {
                    applyEmployeeFilters();
                    return;
                }

                filters.forEach(function (filter) {
                    const select = document.querySelector(filter.selector);
                    if (!select) {
                        return;
                    }

                    const values = new Set();
                    selectedEmployees.forEach(function (employee) {
                        (employee.dataset[filter.attribute] || '')
                            .split(',')
                            .filter(Boolean)
                            .forEach(function (value) {
                                values.add(value);
                            });
                    });

                    if (select.tomselect) {
                        select.tomselect.setValue(Array.from(values), true);
                    } else {
                        Array.from(select.options).forEach(function (option) {
                            option.selected = values.has(option.value);
                        });
                    }
                });

                applyEmployeeFilters();
            };

            filters.forEach(function (filter) {
                const select = document.querySelector(filter.selector);
                if (select) {
                    select.addEventListener('change', applyEmployeeFilters);
                }
            });

            employeeSelect.addEventListener('change', syncFiltersWithEmployees);
            syncFiltersWithEmployees();
        });
    </script>
@endpush
