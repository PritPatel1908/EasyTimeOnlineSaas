@extends('layout.mainlayout')
@section('content')
@php
    $canCreateAnnouncement = \App\Support\TenantPermissions::userCan('Announcement', 'create');
    $canWriteAnnouncement = \App\Support\TenantPermissions::userCan('Announcement', 'write');
    $canDeleteAnnouncement = \App\Support\TenantPermissions::userCan('Announcement', 'delete');
@endphp
<div class="page-wrapper"><div class="content">
    @include('partials.flash-alerts')
    <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
        <div class="my-auto mb-2">
            <h2 class="mb-1">Announcements</h2>
            <nav><ol class="breadcrumb mb-0"><li class="breadcrumb-item"><a href="{{ url('index') }}"><i class="ti ti-smart-home"></i></a></li><li class="breadcrumb-item">Company Structure</li><li class="breadcrumb-item active">Announcements</li></ol></nav>
        </div>
        @if ($canCreateAnnouncement)<div class="mb-2"><a href="{{ url('company-structure/announcements/create') }}" class="btn btn-primary d-flex align-items-center"><i class="ti ti-circle-plus me-2"></i>Add Announcement</a></div>@endif
    </div>
    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap row-gap-3"><h5 class="mb-0">Announcement List</h5></div>
        <div class="card-body p-0">
            <div class="custom-datatable-filter table-responsive">
                <table class="table datatable">
                    <thead class="thead-light">
                        <tr>
                            <th class="no-sort"><div class="form-check form-check-md"><input class="form-check-input datatable-select-all" type="checkbox" id="select-all"></div></th>
                            <th>Message</th>
                            <th>Departments</th>
                            <th>From Date &amp; Time</th>
                            <th>To Date &amp; Time</th>
                            <th>Attachment</th>
                            <th>Created By</th>
                            <th class="no-sort"></th>
                        </tr>
                    </thead>
                    <tbody>@include('company-structure.announcements.partials.rows', ['announcements' => $announcements])</tbody>
                </table>
            </div>
        </div>
        @if ($announcements->hasPages())
            <div class="card-footer d-flex align-items-center justify-content-between flex-wrap row-gap-2">
                <p class="mb-0 text-muted fs-13">Showing {{ $announcements->firstItem() }}–{{ $announcements->lastItem() }} of {{ $announcements->total() }} announcements</p>
                {{ $announcements->links() }}
            </div>
        @endif
    </div>
</div>@include('partials.footer')</div>
<div class="modal fade" id="delete_announcement_modal"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-body text-center"><span class="avatar avatar-xl bg-transparent-danger text-danger mb-3"><i class="ti ti-trash-x fs-36"></i></span><h4 class="mb-1">Confirm Delete</h4><p class="mb-3 text-muted" id="delete_announcement_message">Are you sure you want to delete this announcement?</p><form id="delete_announcement_form" method="POST">@csrf @method('DELETE')<button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger"><i class="ti ti-trash me-1"></i>Yes, Delete</button></form></div></div></div></div>
@push('scripts')
<script>
    document.addEventListener('click', function (event) {
        var button = event.target.closest('.delete-announcement-btn');

        if (!button) {
            return;
        }

        document.getElementById('delete_announcement_form').action = button.dataset.url;
        document.getElementById('delete_announcement_message').textContent =
            'Are you sure you want to delete "' + button.dataset.message + '"? This action cannot be undone.';
    }, true);
</script>
@endpush
@endsection
