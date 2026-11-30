@extends('layout.mainlayout')
@section('content')
	@php
		$canManageCalendarEvents = \App\Support\TenantPermissions::userCan('AttendanceLog', 'write');
	@endphp

    <!-- ========================
        Start Page Content
    ========================= -->

	<div class="page-wrapper">

		<!-- Start Content -->
		<div class="content">
			@if (session('success'))
				<div class="alert alert-success alert-dismissible fade show" role="alert">
					{{ session('success') }}
					<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
				</div>
			@endif

			<!-- Breadcrumb -->
			<div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
				<div class="my-auto mb-2">
					<h2 class="mb-1">Calendar</h2>
					<nav>
						<ol class="breadcrumb mb-0">
							<li class="breadcrumb-item">
								<a href="{{url('dashboard')}}"><i class="ti ti-smart-home"></i></a>
							</li>
							<li class="breadcrumb-item">
								HRM
							</li>
							<li class="breadcrumb-item active" aria-current="page">Calendar</li>
						</ol>
					</nav>
				</div>
				<div class="d-flex my-xl-auto right-content align-items-center flex-wrap">
					@if ($canManageCalendarEvents)
						<div class="mb-2">
							<a href="{{ url('calendar/create') }}"
								class="btn btn-primary d-flex align-items-center"><i
									class="ti ti-circle-plus me-2"></i>Add Event</a>
						</div>
					@endif
					<div class="ms-2 head-icons">
						<a href="javascript:void(0);" class="" data-bs-toggle="tooltip" data-bs-placement="top"
							data-bs-original-title="Collapse" id="collapse-header">
							<i class="ti ti-chevrons-up"></i>
						</a>
					</div>
				</div>
			</div>

			<div class="row">

				<!-- Calendar Sidebar -->
				<div class="col-xxl-3 col-xl-4">
					<div class="card">
						<div class="card-header">
							<div class="d-flex align-items-center justify-content-between">
								<h5 class="mb-0">Calendar Events</h5>
								@if ($canManageCalendarEvents)
									<a href="{{ url('calendar/create') }}" class="link-primary" aria-label="Add event">
										<i class="ti ti-square-rounded-plus-filled fs-16"></i>
									</a>
								@endif
							</div>
						</div>
						<div class="card-body p-3">
							<div class="border-bottom pb-3 mb-3">
								<h6 class="mb-2">Event Types</h6>
								@if ($canManageCalendarEvents)
									<p class="fs-12 text-muted mb-2">Drag an event onto the calendar to schedule it.</p>
									<div id="external-events">
										<div class="fc-event bg-transparent-success mb-1" data-event-type="team_meeting"
											data-event-classname="bg-transparent-success">
											<i class="ti ti-square-rounded text-success me-2"></i>Team Meeting
										</div>
										<div class="fc-event bg-transparent-skyblue mb-1" data-event-type="general_meeting"
											data-event-classname="bg-transparent-skyblue">
											<i class="ti ti-square-rounded text-skyblue me-2"></i>General Meeting
										</div>
										<div class="fc-event bg-transparent-danger mb-0" data-event-type="emergency_meeting"
											data-event-classname="bg-transparent-danger">
											<i class="ti ti-square-rounded text-danger me-2"></i>Emergency Meeting
										</div>
									</div>
								@else
									<p class="fs-12 text-muted mb-0">Events for your team are shown on the calendar.</p>
								@endif
							</div>

							<div>
								<h6 class="mb-2">Quick Links</h6>
								<a href="{{ url('time-management/time-card') }}"
									class="d-flex align-items-center justify-content-between text-dark mb-2">
									<span><i class="ti ti-calendar-event text-primary me-2"></i>Time Card</span>
									<i class="ti ti-chevron-right fs-12"></i>
								</a>
								<a href="{{ url('time-management/leave-applications') }}"
									class="d-flex align-items-center justify-content-between text-dark">
									<span><i class="ti ti-calendar-check text-primary me-2"></i>Leave Applications</span>
									<i class="ti ti-chevron-right fs-12"></i>
								</a>
							</div>
						</div>
					</div>

				</div>
				<!-- /Calendar Sidebar -->

				<div class="col-xxl-9 col-xl-8 theiaStickySidebar">
					<div class="card border-0">
						<div class="card-header d-flex align-items-center justify-content-between flex-wrap row-gap-2">
							<div>
								<h5 class="mb-1">Team Schedule</h5>
								<p class="text-muted mb-0 fs-12">Plan and review your team's upcoming activities.</p>
							</div>
						</div>
						<div class="card-body">
							<div id="calendar"
								data-events-url="{{ url('calendar/events') }}"
								data-save-url="{{ url('calendar') }}"
								@if ($canManageCalendarEvents)
									data-create-url="{{ url('calendar/create') }}"
								@endif
								data-csrf-token="{{ csrf_token() }}"></div>
						</div>
					</div>
				</div>

			</div>

		</div>
		<!-- End Content -->

		@include('partials.footer')

	</div>

    <!-- ========================
        End Page Content
    ========================= -->

@endsection