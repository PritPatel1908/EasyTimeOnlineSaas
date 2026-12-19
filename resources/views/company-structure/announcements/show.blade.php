@extends('layout.mainlayout')
@section('content')
@php
    $attachmentExists = $announcement->attachment
        && \Illuminate\Support\Facades\Storage::disk('local')->exists($announcement->attachment);
    $attachmentMimeType = $attachmentExists
        ? \Illuminate\Support\Facades\Storage::disk('local')->mimeType($announcement->attachment)
        : null;
@endphp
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
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <h5 class="mb-0"><i class="ti ti-paperclip me-2 text-primary"></i>Attached Document</h5>
                @if ($attachmentExists)
                    <a href="{{ url('company-structure/announcements/'.$announcement->id.'/attachment') }}"
                        class="btn btn-white border btn-sm">
                        <i class="ti ti-download me-1"></i>Download
                    </a>
                @endif
            </div>
            <div class="card-body">
                @if ($attachmentExists)
                    @if ($attachmentMimeType === 'application/pdf')
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                            <span class="text-muted fs-13">PDF document preview</span>
                            <a href="{{ url('company-structure/announcements/'.$announcement->id.'/attachment/preview') }}"
                                target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                                <i class="ti ti-external-link me-1"></i>Open in new tab
                            </a>
                        </div>
                        <iframe
                            src="{{ url('company-structure/announcements/'.$announcement->id.'/attachment/preview') }}"
                            title="Announcement PDF attachment"
                            class="w-100 border rounded"
                            style="height: min(70vh, 680px);"
                            loading="lazy"></iframe>
                    @elseif (in_array($attachmentMimeType, ['image/gif', 'image/jpeg', 'image/png', 'image/webp'], true))
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                            <span class="text-muted fs-13">Image preview</span>
                            <a href="{{ url('company-structure/announcements/'.$announcement->id.'/attachment/preview') }}"
                                target="_blank" rel="noopener noreferrer" class="btn btn-white border btn-sm">
                                <i class="ti ti-external-link me-1"></i>Open in new tab
                            </a>
                        </div>
                        <img
                            src="{{ url('company-structure/announcements/'.$announcement->id.'/attachment/preview') }}"
                            alt="Announcement attachment"
                            class="img-fluid rounded border"
                            style="max-height: 680px;">
                    @else
                        <div class="d-flex align-items-center gap-3 p-3 border border-dashed rounded">
                            <span class="avatar avatar-lg bg-light text-primary">
                                <i class="ti ti-file-description fs-24"></i>
                            </span>
                            <div>
                                <h6 class="mb-1">Announcement document</h6>
                                <p class="text-muted fs-13 mb-0">Download the attachment to open it.</p>
                            </div>
                        </div>
                    @endif
                @else
                    <p class="text-muted mb-0">No document is attached to this announcement.</p>
                @endif
            </div>
        </div>
    </div>
    @include('partials.footer')
</div>
@endsection
