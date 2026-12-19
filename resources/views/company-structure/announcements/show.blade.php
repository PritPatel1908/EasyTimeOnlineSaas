@extends('layout.mainlayout')
@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">View Announcement</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ url('index') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item">Company Structure</li>
                        <li class="breadcrumb-item"><a href="{{ url('company-structure/announcements') }}">Announcements</a></li>
                        <li class="breadcrumb-item active" aria-current="page">{{ \Illuminate\Support\Str::limit($announcement->message, 50) }}</li>
                    </ol>
                </nav>
            </div>
            <div class="d-flex align-items-center gap-2">
                @if (\App\Support\TenantPermissions::userCan('Announcement', 'write'))
                    <a href="{{ url('company-structure/announcements/'.$announcement->id.'/edit') }}" class="btn btn-primary"><i class="ti ti-edit me-1"></i>Edit</a>
                @endif
                <a href="{{ url('company-structure/announcements') }}" class="btn btn-light"><i class="ti ti-arrow-left me-1"></i>Back</a>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0"><i class="ti ti-speakerphone me-2 text-primary"></i>Basic Information</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3"><small class="text-muted d-block">From Date</small><span>{{ $announcement->from_date?->format('d-m-Y') ?? '-' }}</span></div>
                    <div class="col-md-6 mb-3"><small class="text-muted d-block">To Date</small><span>{{ $announcement->to_date?->format('d-m-Y') ?? '-' }}</span></div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0">Organization</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3"><small class="text-muted d-block">Departments</small><span>{{ $announcement->departments->pluck('name')->join(', ') ?: '-' }}</span></div>
                    <div class="col-md-6 mb-3"><small class="text-muted d-block">Created By</small><span>{{ $announcement->user?->name ?? '-' }}</span></div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h5 class="mb-0">Announcement Message</h5></div>
            <div class="card-body">
                <div class="text-break">{!! nl2br(e($announcement->message)) !!}</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="mb-0">Attachment</h5></div>
            <div class="card-body">
                @if ($announcement->attachment)
                    <a href="{{ url('company-structure/announcements/'.$announcement->id.'/attachment') }}"><i class="ti ti-download me-1"></i>Download attachment</a>
                @else
                    <span>-</span>
                @endif
            </div>
        </div>
    </div>
    @include('partials.footer')
</div>
@endsection
