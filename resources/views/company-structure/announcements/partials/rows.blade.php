@forelse ($announcements as $announcement)
    <tr>
        <td><div class="form-check form-check-md"><input class="form-check-input" type="checkbox"></div></td>
        <td><h6 class="fw-medium fs-14">{{ \Illuminate\Support\Str::limit($announcement->message, 90) }}</h6></td>
        <td>{{ $announcement->departments->pluck('name')->join(', ') }}</td>
        <td>{{ $announcement->from_date?->format('d-m-Y h:i A') }}</td>
        <td>{{ $announcement->to_date?->format('d-m-Y h:i A') }}</td>
        <td>
            @if ($announcement->attachment)
                <a href="{{ url('company-structure/announcements/'.$announcement->id.'/attachment') }}" class="d-inline-flex align-items-center"><i class="ti ti-download me-1"></i>Download</a>
            @else
                <span class="text-muted">—</span>
            @endif
        </td>
        <td>{{ $announcement->user?->name ?? '—' }}</td>
        <td><div class="action-icon d-inline-flex">
            @if (\App\Support\TenantPermissions::userCan('Announcement', 'read'))
                <a href="{{ url('company-structure/announcements/'.$announcement->id) }}" class="me-2" title="View"><i class="ti ti-eye"></i></a>
            @endif
            @if (\App\Support\TenantPermissions::userCan('Announcement', 'write'))
                <a href="{{ url('company-structure/announcements/'.$announcement->id.'/edit') }}" class="me-2" title="Edit"><i class="ti ti-edit"></i></a>
            @endif
            @if (\App\Support\TenantPermissions::userCan('Announcement', 'delete'))
                <a href="javascript:void(0);" class="text-danger delete-announcement-btn" data-url="{{ url('company-structure/announcements/'.$announcement->id) }}" data-message="{{ \Illuminate\Support\Str::limit($announcement->message, 80) }}" data-bs-toggle="modal" data-bs-target="#delete_announcement_modal" title="Delete"><i class="ti ti-trash"></i></a>
            @endif
        </div></td>
    </tr>
@empty
    <tr><td colspan="8" class="text-center py-4 text-muted"><i class="ti ti-speakerphone fs-24 d-block mb-2"></i>No announcements found.</td></tr>
@endforelse
