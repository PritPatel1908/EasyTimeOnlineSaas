<?php

declare(strict_types=1);

namespace App\Jobs\Tenant;

use App\Models\Tenant\OutDutyApplication;
use App\Models\Tenant\Scopes\DataPolicyFilter;
use App\Models\Tenant\User;
use App\Notifications\Tenant\ManualPunchImportExportCompleted;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GenerateOutDutyApplicationExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public ?int $userId, public string $fileName)
    {
        $this->onConnection('database_tenant')->onQueue('export');
    }

    public function handle(): void
    {
        $user = $this->userId !== null
            ? User::query()->withoutGlobalScope(DataPolicyFilter::class)->find($this->userId)
            : null;
        if ($user === null) {
            throw new RuntimeException('The user requesting the OD application export could not be found.');
        }

        Auth::shouldUse('tenant');
        Auth::guard('tenant')->setUser($user);

        $applications = OutDutyApplication::query()
            ->with(['Users', 'approval_statuses'])
            ->orderBy('od_start_date_time')
            ->orderBy('id')
            ->get();
        $handle = fopen('php://temp', 'w+');
        if ($handle === false) {
            $user->notify(new ManualPunchImportExportCompleted(
                'export',
                'Unable to generate the OD application export file.',
                url: '/time-management/out-duty-applications',
                entityName: 'OD application',
            ));

            return;
        }

        fputcsv($handle, OutDutyApplication::IMPORT_EXPORT_COLUMNS);
        foreach ($applications as $application) {
            fputcsv($handle, [
                $application->Users->pluck('code')->filter()->implode(','),
                $this->formatValue($application->od_start_date_time, 'Y-m-d H:i:s'),
                $this->formatValue($application->od_end_date_time, 'Y-m-d H:i:s'),
                $application->reason ?? '',
                $application->overallApprovalStatus(),
            ]);
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);
        $path = 'out-duty-application-exports/'.$this->fileName;
        if ($contents === false || ! Storage::disk('local')->put($path, $contents)) {
            $user->notify(new ManualPunchImportExportCompleted(
                'export',
                'Unable to save the OD application export file.',
                url: '/time-management/out-duty-applications',
                entityName: 'OD application',
            ));

            return;
        }

        try {
            $downloadUrl = route('tenant.time-management.out-duty-applications.download-export', [
                'file' => $this->fileName,
            ]);
        } catch (\Illuminate\Routing\Exceptions\UrlGenerationException) {
            $downloadUrl = '/time-management/out-duty-applications/export/download/'.rawurlencode($this->fileName);
        }

        $user->notify(new ManualPunchImportExportCompleted(
            'export',
            'OD application export is ready for download.',
            $downloadUrl,
            '/time-management/out-duty-applications',
            'OD application',
        ));
    }

    private function formatValue(mixed $value, string $format): string
    {
        return $value instanceof CarbonInterface
            ? $value->format($format)
            : ($value === null ? '' : (string) $value);
    }
}
