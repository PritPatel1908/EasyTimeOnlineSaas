@php $selectedCompanies=old('company_id',$category?->company_id??[]);$selectedLocations=old('location_id',$category?->location_id??[]);$selectedLeaveTypes=old('leave_type_id',$category?->leave_type_id??[]);$selectedCompanies=is_array($selectedCompanies)?$selectedCompanies:[$selectedCompanies];$selectedLocations=is_array($selectedLocations)?$selectedLocations:[$selectedLocations];$selectedLeaveTypes=is_array($selectedLeaveTypes)?$selectedLeaveTypes:[$selectedLeaveTypes];$boolFields=['is_eligible_for_c_off'=>'Eligible For C-Off','need_approval_for_overtime'=>'Need Approval For Overtime','regular_ot_on_wo'=>'Regular OT On Week Off','is_holiday_paid'=>'Holiday Paid','is_week_off_paid'=>'Week Off Paid','single_punch_allowed_present'=>'Single Punch Allowed Present','single_punch_allowed_half_day'=>'Single Punch Allowed Half Day','bypass_timing_rule'=>'Bypass Timing Rule','ignore_before_after_shift_punch'=>'Ignore Before/After Shift Punch','fix_work_hours'=>'Fix Work Hours','fix_work_hours_as_per_shift'=>'Fix Work Hours As Per Shift','ignore_break_in_attendance'=>'Ignore Break In Attendance','reset_halfday_rule_cycle'=>'Reset Halfday Rule Cycle','give_double_ot_in_public_holiday'=>'Double OT On Public Holiday','give_double_coff_in_public_holiday'=>'Double C-Off On Public Holiday'];$numberFields=['max_short_leave_minutes_per_month'=>'Max Short Leave Minutes Per Month','max_short_leave_minutes_per_application'=>'Max Short Leave Minutes Per Application','max_occurance_of_short_leave_in_month'=>'Max Occurrence Of Short Leave In Month'];$isEligibleForCoff=(bool) old('is_eligible_for_c_off',$category?->is_eligible_for_c_off??false); @endphp
@if($errors->any())<div class="alert alert-danger mb-3">Please correct the highlighted fields.<ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@include('employee-structure.categories.partials.c-off-ot-slabs')
<div class="card mb-4"><div class="card-header"><h5 class="mb-0">Basic Information</h5></div><div class="card-body"><div class="row"><div class="col-md-6 mb-3"><label class="form-label" for="category_name">Category Name <span class="text-danger" aria-hidden="true">*</span></label><input id="category_name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name',$category?->name) }}" required><x-validation-error field="name" /></div><div class="col-md-6 mb-3"><label class="form-label" for="category_code">Category Code <span class="text-danger" aria-hidden="true">*</span></label><input id="category_code" name="code" class="form-control @error('code') is-invalid @enderror" value="{{ old('code',$category?->code) }}" required><x-validation-error field="code" /></div><div class="col-md-12 mb-3"><label class="form-label" for="category_email">Email</label><input id="category_email" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email',$category?->email) }}"><x-validation-error field="email" /></div><div class="col-md-6 mb-3"><label class="form-label" for="canteen_break_limit">Canteen Break Limit</label><input id="canteen_break_limit" name="canteen_break_limit" class="form-control @error('canteen_break_limit') is-invalid @enderror" value="{{ old('canteen_break_limit',$category?->canteen_break_limit) }}"><x-validation-error field="canteen_break_limit" /></div><div class="col-md-6 mb-3"><label class="form-label" for="skip_overtime">Skip Overtime</label><input id="skip_overtime" type="text" inputmode="numeric" maxlength="5" name="skip_overtime" class="form-control @error('skip_overtime') is-invalid @enderror" value="{{ !empty(old('skip_overtime',$category?->skip_overtime)) ? \Carbon\Carbon::parse(old('skip_overtime',$category?->skip_overtime))->format('H:i') : '' }}" placeholder="HH:MM" oninput="this.value=this.value.replace(/\D/g,'').slice(0,4).replace(/^(\d{2})(?=\d)/,'$1:');if(this.value.length===2&&event.inputType!=='deleteContentBackward')this.value+=':'"><x-validation-error field="skip_overtime" /></div></div></div></div>
<div class="card mb-4"><div class="card-header"><h5 class="mb-0">Organization</h5></div><div class="card-body"><div class="row"><div class="col-md-6 mb-3"><label class="form-label" for="category_companies">Companies</label><select id="category_companies" name="company_id[]" class="form-control select2 @error('company_id') is-invalid @enderror" multiple>@foreach($companies as $company)<option value="{{ $company->id }}" @selected(in_array($company->id,$selectedCompanies))>{{ $company->name }}</option>@endforeach</select><x-validation-error field="company_id" /></div><div class="col-md-6 mb-3"><label class="form-label" for="category_locations">Locations</label><select id="category_locations" name="location_id[]" class="form-control select2 @error('location_id') is-invalid @enderror" multiple>@foreach($locations as $location)<option value="{{ $location->id }}" @selected(in_array($location->id,$selectedLocations))>{{ $location->name }}</option>@endforeach</select><x-validation-error field="location_id" /></div></div></div></div>
<div class="card mb-4"><div class="card-header"><h5 class="mb-0">Attendance Rules</h5></div><div class="card-body"><div class="row">@foreach($boolFields as $field=>$label)<div class="col-md-6 mb-3 {{ $field === 'fix_work_hours_as_per_shift' ? 'fix-work-hours-as-per-shift-field' : '' }}"><label class="form-label d-block" for="{{ $field }}">{{ $label }}?</label><div class="form-check form-switch"><input type="hidden" name="{{ $field }}" value="0"><input class="form-check-input" type="checkbox" role="switch" name="{{ $field }}" value="1" id="{{ $field }}" @checked(old($field,$category?->{$field}??false))></div></div>@if($field === 'fix_work_hours_as_per_shift')<div class="col-md-6 mb-3 fix-work-hours-value-field"><label class="form-label" for="fix_work_hours_value">Fix Work Hours Value</label><input name="fix_work_hours_value" id="fix_work_hours_value" class="form-control @error('fix_work_hours_value') is-invalid @enderror" value="{{ old('fix_work_hours_value',$category?->fix_work_hours_value) }}" placeholder="HH:MM or decimal hours"><x-validation-error field="fix_work_hours_value" /></div>@endif @endforeach</div></div></div>
<div class="card mb-4 c-off-settings-card {{ $isEligibleForCoff ? '' : 'd-none' }}"><div class="card-header"><h5 class="mb-0">C-Off Settings</h5></div><div class="card-body"><div class="row"><div class="col-md-6 mb-3"><label class="form-label" for="c_off_lapse_in_days">C-Off Lapse In Days</label><input type="number" min="0" name="c_off_lapse_in_days" id="c_off_lapse_in_days" class="form-control" value="{{ old('c_off_lapse_in_days',$category?->c_off_lapse_in_days) }}"></div><div class="col-md-6 mb-3"><label class="form-label d-block" for="allow_halfday_c_off">Allow Halfday C-Off?</label><div class="form-check form-switch"><input type="hidden" name="allow_halfday_c_off" value="0"><input class="form-check-input" type="checkbox" role="switch" name="allow_halfday_c_off" value="1" id="allow_halfday_c_off" @checked(old('allow_halfday_c_off',$category?->allow_halfday_c_off??false))></div></div><div class="col-md-6 mb-3"><label class="form-label d-block" for="allow_backdated_leave">Allow Backdated Leave?</label><div class="form-check form-switch"><input type="hidden" name="allow_backdated_leave" value="0"><input class="form-check-input" type="checkbox" role="switch" name="allow_backdated_leave" value="1" id="allow_backdated_leave" @checked(old('allow_backdated_leave',$category?->allow_backdated_leave??false))></div></div><div class="col-md-6 mb-3 backdated-day-limit-field"><label class="form-label" for="backdated_day_limit">Backdated Day Limit</label><input type="number" min="0" name="backdated_day_limit" id="backdated_day_limit" class="form-control" value="{{ old('backdated_day_limit',$category?->backdated_day_limit) }}"></div><div class="col-md-6 mb-3"><label class="form-label" for="advance_day_limit">Advance Day Limit</label><input type="number" min="0" name="advance_day_limit" id="advance_day_limit" class="form-control" value="{{ old('advance_day_limit',$category?->advance_day_limit) }}"></div><div class="col-md-6 mb-3"><label class="form-label" for="maximum_accumulation">Maximum Accumulation</label><input type="number" min="0" name="maximum_accumulation" id="maximum_accumulation" class="form-control" value="{{ old('maximum_accumulation',$category?->maximum_accumulation) }}"></div><div class="col-md-6 mb-3"><label class="form-label" for="maximum_request_in_a_month">Maximum Requests In A Month</label><input type="number" min="0" name="maximum_request_in_a_month" id="maximum_request_in_a_month" class="form-control" value="{{ old('maximum_request_in_a_month',$category?->maximum_request_in_a_month) }}"></div><div class="col-md-6 mb-3"><label class="form-label" for="maximum_request_in_a_year">Maximum Requests In A Year</label><input type="number" min="0" name="maximum_request_in_a_year" id="maximum_request_in_a_year" class="form-control" value="{{ old('maximum_request_in_a_year',$category?->maximum_request_in_a_year) }}"></div><div class="col-md-6 mb-3"><label class="form-label" for="leave_type_id">Leave not to be clubbed with multi leave selection</label><select name="leave_type_id[]" id="leave_type_id" class="form-control select2" multiple>@foreach($leaveTypes as $leaveType)<option value="{{ $leaveType->id }}" @selected(in_array($leaveType->id,$selectedLeaveTypes))>{{ $leaveType->code }} - {{ $leaveType->description }}</option>@endforeach</select></div><div class="col-md-6 mb-3"><label class="form-label" for="min_avail">Min Avail</label><input type="number" step="0.01" min="0" name="min_avail" id="min_avail" class="form-control" value="{{ old('min_avail',$category?->min_avail) }}"></div><div class="col-md-6 mb-3"><label class="form-label" for="max_avail">Max Avail</label><input type="number" step="0.01" min="0" name="max_avail" id="max_avail" class="form-control" value="{{ old('max_avail',$category?->max_avail) }}"></div>@include('employee-structure.categories.partials.c-off-slabs')</div></div></div>
<style>
.short-leave-option-column .short-leave-switch {
	clear: both;
	display: block;
	min-height: 1.5rem;
}
.short-leave-option-column .short-leave-limit-field {
	clear: both;
	display: block;
	margin-top: 0.75rem;
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
	const canteenBreakLimit = document.querySelector('[name="canteen_break_limit"]');
	if (canteenBreakLimit) {
		canteenBreakLimit.type = 'text';
		canteenBreakLimit.inputMode = 'numeric';
		canteenBreakLimit.maxLength = 5;
		canteenBreakLimit.placeholder = 'HH:MM';
		canteenBreakLimit.oninput = function (event) {
			this.value = this.value.replace(/\D/g, '').slice(0, 4).replace(/^(\d{2})(?=\d)/, '$1:');
			if (this.value.length === 2 && event.inputType !== 'deleteContentBackward') this.value += ':';
		};
	}
	const eligibleForCoff = document.getElementById('is_eligible_for_c_off');
	const cOffSettingsCard = document.querySelector('.c-off-settings-card');
	const allowBackdatedLeave = document.getElementById('allow_backdated_leave');
	const backdatedDayLimitField = document.querySelector('.backdated-day-limit-field');
	const allowBackdatedShortLeave = document.getElementById('allow_backdated_short_leave');
	const backdatedShortLeaveLimitField = document.querySelector('.backdated-short-leave-limit-field');
	const allowAdvancedShortLeave = document.getElementById('allow_advanced_short_leave');
	const advancedShortLeaveLimitField = document.querySelector('.advanced-short-leave-limit-field');
	const addFemaleExtraLimit = document.getElementById('add_extra_limit_for_female_employees');
	const femaleShortLeaveExtraFields = document.querySelector('.female-short-leave-extra-fields');
	const fixWorkHours = document.getElementById('fix_work_hours');
	const fixWorkHoursAsPerShift = document.getElementById('fix_work_hours_as_per_shift');
	const asPerShiftField = document.querySelector('.fix-work-hours-as-per-shift-field');
	const valueField = document.querySelector('.fix-work-hours-value-field');

	function updateFixWorkHoursFields() {
		const useFixWorkHours = fixWorkHours?.checked;
		const useShiftHours = fixWorkHoursAsPerShift?.checked;
		if (asPerShiftField) asPerShiftField.classList.toggle('d-none', !useFixWorkHours);
		if (valueField) valueField.classList.toggle('d-none', !useFixWorkHours || useShiftHours);
	}

	function updateCoffFields() {
		if (cOffSettingsCard) cOffSettingsCard.classList.toggle('d-none', !eligibleForCoff?.checked);
		if (backdatedDayLimitField) backdatedDayLimitField.classList.toggle('d-none', !allowBackdatedLeave?.checked);
	}

	function updateShortLeaveFields() {
		if (backdatedShortLeaveLimitField) backdatedShortLeaveLimitField.classList.toggle('d-none', !allowBackdatedShortLeave?.checked);
		if (advancedShortLeaveLimitField) advancedShortLeaveLimitField.classList.toggle('d-none', !allowAdvancedShortLeave?.checked);
		if (femaleShortLeaveExtraFields) {
			const enabled = addFemaleExtraLimit?.checked ?? false;
			femaleShortLeaveExtraFields.classList.toggle('d-none', !enabled);
			femaleShortLeaveExtraFields.querySelectorAll('input').forEach(function (field) {
				field.required = enabled;
			});
		}
	}

	eligibleForCoff?.addEventListener('change', updateCoffFields);
	allowBackdatedLeave?.addEventListener('change', updateCoffFields);
	allowBackdatedShortLeave?.addEventListener('change', updateShortLeaveFields);
	allowAdvancedShortLeave?.addEventListener('change', updateShortLeaveFields);
	addFemaleExtraLimit?.addEventListener('change', updateShortLeaveFields);
	fixWorkHours?.addEventListener('change', updateFixWorkHoursFields);
	fixWorkHoursAsPerShift?.addEventListener('change', updateFixWorkHoursFields);
	updateCoffFields();
	updateShortLeaveFields();
	updateFixWorkHoursFields();
});
</script>
@push('scripts')
<script>
document.querySelectorAll('.category-form').forEach(function (form) {
    function validationErrorFor(field) {
        var error = Array.from(form.querySelectorAll('[data-validation-error-for]')).find(function (node) {
            return node.dataset.validationErrorFor === field.name;
        });

        if (!error) {
            error = document.createElement('div');
            error.dataset.validationErrorFor = field.name;
            error.className = 'text-danger mt-1 mb-2';
            error.setAttribute('role', 'alert');
            error.setAttribute('aria-live', 'polite');
            error.hidden = true;
            field.insertAdjacentElement('afterend', error);
        }

        return error;
    }

    form.addEventListener('submit', function (event) {
        var invalidFields = Array.from(form.elements).filter(function (field) {
            return field.willValidate && !field.validity.valid;
        });

        if (invalidFields.length === 0) {
            return;
        }

        event.preventDefault();

        invalidFields.forEach(function (field) {
            var error = validationErrorFor(field);
            error.textContent = field.validity.valueMissing ? 'This field is required.' : field.validationMessage;
            error.hidden = false;
            field.classList.add('is-invalid');
            field.setAttribute('aria-invalid', 'true');
        });

        invalidFields[0].focus();
    });

    function clearCategoryFieldError(event) {
        var field = event.target;

        if (!field.validity || !field.validity.valid) {
            return;
        }

        var error = validationErrorFor(field);
        error.textContent = '';
        error.hidden = true;
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
    }

    form.addEventListener('input', clearCategoryFieldError);
    form.addEventListener('change', clearCategoryFieldError);
});
</script>
@endpush
<div class="card mb-4"><div class="card-header"><h5 class="mb-0">Leave Rules</h5></div><div class="card-body"><div class="row">@foreach($numberFields as $field=>$label)<div class="col-md-4 mb-3"><label class="form-label">{{ $label }}</label><input type="number" min="0" name="{{ $field }}" class="form-control" value="{{ old($field,$category?->{$field}) }}"></div>@endforeach</div><hr><h5 class="mb-3">Short Leave Configuration</h5><div class="row"><div class="col-md-6 mb-3 short-leave-option-column"><label class="form-label d-block" for="allow_backdated_short_leave">Allow Backdated Short Leave?</label><div class="form-check form-switch short-leave-switch"><input type="hidden" name="allow_backdated_short_leave" value="0"><input class="form-check-input" type="checkbox" role="switch" name="allow_backdated_short_leave" value="1" id="allow_backdated_short_leave" @checked(old('allow_backdated_short_leave',$category?->allow_backdated_short_leave??false))></div><div class="short-leave-limit-field backdated-short-leave-limit-field"><label class="form-label" for="backdated_short_leave_day_limit">Backdated Day Limit</label><input type="number" min="0" name="backdated_short_leave_day_limit" id="backdated_short_leave_day_limit" class="form-control" value="{{ old('backdated_short_leave_day_limit',$category?->backdated_short_leave_day_limit) }}"></div></div><div class="col-md-6 mb-3 short-leave-option-column"><label class="form-label d-block" for="allow_advanced_short_leave">Allow Advanced Short Leave?</label><div class="form-check form-switch short-leave-switch"><input type="hidden" name="allow_advanced_short_leave" value="0"><input class="form-check-input" type="checkbox" role="switch" name="allow_advanced_short_leave" value="1" id="allow_advanced_short_leave" @checked(old('allow_advanced_short_leave',$category?->allow_advanced_short_leave??true))></div><div class="short-leave-limit-field advanced-short-leave-limit-field"><label class="form-label" for="advance_short_leave_application">Advance Day Limit</label><input type="number" min="0" name="advance_short_leave_application" id="advance_short_leave_application" class="form-control" value="{{ old('advance_short_leave_application',$category?->advance_short_leave_application) }}"></div></div><div class="col-md-6 mb-3"><label class="form-label d-block" for="add_extra_limit_for_female_employees">Add Extra Limit For Female Employees?</label><div class="form-check form-switch"><input type="hidden" name="add_extra_limit_for_female_employees" value="0"><input class="form-check-input" type="checkbox" role="switch" name="add_extra_limit_for_female_employees" value="1" id="add_extra_limit_for_female_employees" @checked(old('add_extra_limit_for_female_employees',$category?->add_extra_limit_for_female_employees??false))></div></div><div class="w-100 female-short-leave-extra-fields"><div class="row"><div class="col-md-4 mb-3"><label class="form-label" for="extra_maximum_hours_of_short_leaves">Extra Maximum Hours Of Short Leaves</label><input type="number" min="0" step="0.01" name="extra_maximum_hours_of_short_leaves" id="extra_maximum_hours_of_short_leaves" class="form-control" value="{{ old('extra_maximum_hours_of_short_leaves',$category?->extra_maximum_hours_of_short_leaves) }}"></div><div class="col-md-4 mb-3"><label class="form-label" for="extra_maximum_hours_of_short_leaves_allowed_per_application">Extra Maximum Hours Of Short Leaves Allowed Per Application</label><input type="number" min="0" step="0.01" name="extra_maximum_hours_of_short_leaves_allowed_per_application" id="extra_maximum_hours_of_short_leaves_allowed_per_application" class="form-control" value="{{ old('extra_maximum_hours_of_short_leaves_allowed_per_application',$category?->extra_maximum_hours_of_short_leaves_allowed_per_application) }}"></div><div class="col-md-4 mb-3"><label class="form-label" for="extra_maximum_occurrence_of_short_leave_in_a_month">Extra Maximum Occurrence Of Short Leave In A Month</label><input type="number" min="0" name="extra_maximum_occurrence_of_short_leave_in_a_month" id="extra_maximum_occurrence_of_short_leave_in_a_month" class="form-control" value="{{ old('extra_maximum_occurrence_of_short_leave_in_a_month',$category?->extra_maximum_occurrence_of_short_leave_in_a_month) }}"></div></div></div></div></div></div>
<div class="card mb-4"><div class="card-header"><h5 class="mb-0">Configuration</h5></div><div class="card-body"><label class="form-label" for="category_status">Status <span class="text-danger" aria-hidden="true">*</span></label><select id="category_status" name="status" class="form-control select @error('status') is-invalid @enderror" required><option value="1" @selected(old('status',$category?->status??1)==1)>Active</option><option value="0" @selected(old('status',$category?->status??1)==0)>Inactive</option></select><x-validation-error field="status" /></div></div>
