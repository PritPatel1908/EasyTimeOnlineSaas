@extends('layout.mainlayout')
@section('content')
@php
    $canWriteAnnouncement = \App\Support\TenantPermissions::userCan('Announcement', 'write');
@endphp
<div class="page-wrapper"><div class="content">
    <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3"><div class="my-auto mb-2"><h2 class="mb-1">Announcement</h2><nav><ol class="breadcrumb mb-0"><li class="breadcrumb-item"><a href="{{ url('index') }}"><i class="ti ti-smart-home"></i></a></li><li class="breadcrumb-item">Company Structure</li><li class="breadcrumb-item"><a href="{{ url('company-structure/announcements') }}">Announcements</a></li><li class="breadcrumb-item active">Details</li></ol></nav></div>@if ($canWriteAnnouncement)<a href="{{ url('company-structure/announcements/'.$announcement->id.'/edit') }}" class="btn btn-primary mb-2"><i class="ti ti-edit me-1"></i>Edit Announcement</a>@endif</div>
    <div class="card"><div class="card-header"><h5 class="mb-0">Announcement Details</h5></div><div class="card-body">
        <div class="row">
            <div class="col-md-6 mb-3"><div class="text-muted mb-1">From Date</div><div>{{ $announcement->from_date?->format('d-m-Y') }}</div></div>
            <div class="col-md-6 mb-3"><div class="text-muted mb-1">To Date</div><div>{{ $announcement->to_date?->format('d-m-Y') }}</div></div>
            <div class="col-12 mb-3"><div class="text-muted mb-1">Departments</div><div>{{ $announcement->departments->pluck('name')->join(', ') }}</div></div>
            <div class="col-12 mb-3"><div class="text-muted mb-1">Message</div><div class="text-break">{!! nl2br(e($announcement->message)) !!}</div></div>
            <div class="col-md-6 mb-3"><div class="text-muted mb-1">Created By</div><div>{{ $announcement->user?->name ?? '—' }}</div></div>
            <div class="col-md-6 mb-3"><div class="text-muted mb-1">Attachment</div>@if ($announcement->attachment)<a href="{{ url('company-structure/announcements/'.$announcement->id.'/attachment') }}"><i class="ti ti-download me-1"></i>Download attachment</a>@else<span>—</span>@endif</div>
        </div>
    </div></div>
</div>@include('partials.footer')</div>
@endsection
