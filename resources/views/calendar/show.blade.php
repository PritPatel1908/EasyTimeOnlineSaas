@extends('layout.mainlayout')
@section('content')
<div class="page-wrapper">
    <div class="content">
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Calendar Event</h2>
                <nav><ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ url('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                    <li class="breadcrumb-item">HRM</li>
                    <li class="breadcrumb-item"><a href="{{ url('calendar') }}">Calendar</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $calendarEvent->title }}</li>
                </ol></nav>
            </div>
            <div class="d-flex align-items-center gap-2">
                @if (\App\Support\TenantPermissions::userCan('AttendanceLog', 'write'))
                    <a href="{{ url('calendar/'.$calendarEvent->id.'/edit') }}" class="btn btn-primary"><i class="ti ti-edit me-1"></i>Edit</a>
                @endif
                <a href="{{ url('calendar') }}" class="btn btn-light"><i class="ti ti-arrow-left me-1"></i>Back to Calendar</a>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><i class="ti ti-calendar-event me-2 text-primary"></i>{{ $calendarEvent->title }}</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Event Type</small>
                        <span>{{ \Illuminate\Support\Str::headline($calendarEvent->event_type) }}</span>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">All Day</small>
                        <span>{{ $calendarEvent->all_day ? 'Yes' : 'No' }}</span>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Starts</small>
                        <span>{{ $calendarEvent->start_at->format($calendarEvent->all_day ? 'M j, Y' : 'M j, Y g:i A') }}</span>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Ends</small>
                        <span>{{ $calendarEvent->end_at?->format($calendarEvent->all_day ? 'M j, Y' : 'M j, Y g:i A') ?? '—' }}</span>
                    </div>
                    <div class="col-12 mb-3">
                        <small class="text-muted d-block">Master Records</small>
                        @forelse ($masterSelections as $selection)
                            <span class="badge badge-light text-dark me-1 mb-1">{{ $selection['type'] }}: {{ $selection['name'] }}</span>
                        @empty
                            <span>—</span>
                        @endforelse
                    </div>
                    <div class="col-12 mb-0">
                        <small class="text-muted d-block">Description</small>
                        <span>{{ $calendarEvent->description ?: '—' }}</span>
                    </div>
                </div>
            </div>
            @if ($jitsiBaseUrl && $calendarEvent->jitsi_room)
                <div class="card">
                    <div class="card-header"><h5 class="mb-0"><i class="ti ti-video me-2 text-primary"></i>Jitsi Meeting</h5></div>
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <button type="button" class="btn btn-primary" id="join-jitsi-meeting">
                                <i class="ti ti-video me-1"></i>Join Meeting
                            </button>
                            <a class="btn btn-light" href="{{ $jitsiBaseUrl.'/'.$calendarEvent->jitsi_room }}"
                                target="_blank" rel="noopener noreferrer">
                                <i class="ti ti-external-link me-1"></i>Open in New Tab
                            </a>
                        </div>
                        <div id="jitsi-insecure-origin-warning" class="alert alert-warning d-none" role="alert">
                            Embedded meetings need this application to use HTTPS so your browser can enable WebRTC.
                            Configure a trusted HTTPS certificate and use a publicly reachable HTTPS Jitsi URL.
                            You can try opening the meeting in a new tab meanwhile.
                        </div>
                        <div id="jitsi-meeting-error" class="alert alert-danger d-none" role="alert"></div>
                        <div id="jitsi-meeting-frame" class="d-none" style="min-height: 640px;"></div>
                    </div>
                </div>
                <script src="{{ $jitsiBaseUrl }}/external_api.js"></script>
                <script>
                    (function () {
                        var joinButton = document.getElementById('join-jitsi-meeting');
                        var meetingFrame = document.getElementById('jitsi-meeting-frame');
                        var insecureOriginWarning = document.getElementById('jitsi-insecure-origin-warning');
                        var errorMessage = document.getElementById('jitsi-meeting-error');

                        if (!window.isSecureContext) {
                            joinButton.disabled = true;
                            insecureOriginWarning.classList.remove('d-none');
                        }

                        joinButton.addEventListener('click', function () {
                            if (typeof window.JitsiMeetExternalAPI !== 'function') {
                                errorMessage.textContent = 'The Jitsi API did not load. Check the Jitsi server URL and browser certificate.';
                                errorMessage.classList.remove('d-none');
                                return;
                            }

                            try {
                                var jitsiUrl = new URL(@json($jitsiBaseUrl));
                                new window.JitsiMeetExternalAPI(jitsiUrl.host, {
                                    roomName: @json($calendarEvent->jitsi_room),
                                    parentNode: meetingFrame,
                                    width: '100%',
                                    height: 640,
                                    userInfo: {
                                        displayName: @json(\Illuminate\Support\Facades\Auth::guard('tenant')->user()?->name ?? 'Participant')
                                    }
                                });

                                meetingFrame.classList.remove('d-none');
                                joinButton.disabled = true;
                                joinButton.textContent = 'Meeting opened';
                            } catch (error) {
                                console.error('Unable to open the Jitsi meeting.', error);
                                errorMessage.textContent = 'Unable to open the meeting. Check the Jitsi server URL and browser certificate.';
                                errorMessage.classList.remove('d-none');
                            }
                        });
                    })();
                </script>
            @else
                <div class="alert alert-warning">Jitsi is not configured for this application.</div>
            @endif
        </div>
    </div>
    @include('partials.footer')
</div>
@endsection
