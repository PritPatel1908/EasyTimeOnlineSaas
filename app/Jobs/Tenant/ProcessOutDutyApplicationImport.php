<?php

declare(strict_types=1);

namespace App\Jobs\Tenant;

use App\Models\Tenant\OutDutyApplication;
use App\Models\Tenant\User;
use App\Notifications\Tenant\ManualPunchImportExportCompleted;
use App\Services\Tenant\OutDutyApplicationWorkflow;
use App\Support\CsvImportTemplate;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProcessOutDutyApplicationImport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public ?int $userId, public string $filePath)
    {
        $this->onConnection('database_tenant')->onQueue('import');
    }

    public function handle(): void
    {
        if ($this->userId === null) {
            throw new RuntimeException('A user is required to process the OD application import.');
        }

        $user = User::query()->find($this->userId);
        if ($user === null) {
            throw new RuntimeException('The user requesting the OD application import could not be found.');
        }

        Auth::shouldUse('tenant');
        Auth::guard('tenant')->setUser($user);

        if (! Storage::disk('local')->exists($this->filePath)) {
            $user->notify(new ManualPunchImportExportCompleted(
                'import',
                'The uploaded OD application import file could not be found.',
                url: '/time-management/out-duty-applications',
                entityName: 'OD application',
            ));

            return;
        }

        $rows = $this->parseCsv(Storage::disk('local')->path($this->filePath));
        if ($rows === null) {
            Storage::disk('local')->delete($this->filePath);
            $user->notify(new ManualPunchImportExportCompleted(
                'import',
                'The OD application import file is empty, invalid, or missing required columns.',
                url: '/time-management/out-duty-applications',
                entityName: 'OD application',
            ));

            return;
        }

        $created = 0;
        $errors = [];
        foreach ($rows as $lineNumber => $row) {
            if (collect(array_values($row))->every(static fn (string $value): bool => trim($value) === '')) {
                continue;
            }

            [$payload, $userIds, $validationErrors] = $this->resolveRow($row);
            if ($validationErrors !== []) {
                $errors[] = 'Row '.$lineNumber.': '.implode(', ', $validationErrors);

                continue;
            }

            try {
                app(OutDutyApplicationWorkflow::class)->create(
                    $payload,
                    $userIds,
                    (int) $this->userId,
                );
                $created++;
            } catch (ValidationException $exception) {
                $errors[] = 'Row '.$lineNumber.': '.collect($exception->errors())->flatten()->implode(', ');
            }
        }

        Storage::disk('local')->delete($this->filePath);
        $message = $errors === []
            ? 'Imported '.$created.' OD application(s) submitted for approval.'
            : 'Import completed with '.count($errors).' error(s). '.implode(' | ', array_slice($errors, 0, 5));
        $user->notify(new ManualPunchImportExportCompleted(
            'import',
            $message,
            url: '/time-management/out-duty-applications',
            entityName: 'OD application',
        ));
    }

    /**
     * @return array<int, array<string, string>>|null
     */
    private function parseCsv(string $path): ?array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return null;
        }

        $headers = fgetcsv($handle);
        if ($headers === false || $headers === []) {
            fclose($handle);

            return null;
        }

        $headers = array_map(
            static fn (mixed $header): string => CsvImportTemplate::normalizeHeader((string) $header),
            $headers,
        );
        if (array_diff(['employee_codes', 'od_start_date_time', 'od_end_date_time'], $headers) !== []) {
            fclose($handle);

            return null;
        }

        $rows = [];
        $lineNumber = 1;
        while (($row = fgetcsv($handle)) !== false) {
            $lineNumber++;
            if (CsvImportTemplate::isHintRow($row)) {
                continue;
            }

            $normalized = [];
            foreach ($headers as $index => $header) {
                $normalized[$header] = trim((string) ($row[$index] ?? ''));
            }
            $rows[$lineNumber] = $normalized;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<string, string>  $row
     * @return array{0: array<string, mixed>, 1: array<int, int>, 2: array<int, string>}
     */
    private function resolveRow(array $row): array
    {
        $errors = [];
        $employeeCodes = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[;,]/', $row['employee_codes'] ?? '') ?: []),
            static fn (string $code): bool => $code !== '',
        )));
        if ($employeeCodes === []) {
            $errors[] = 'employee_codes is required';
        }
        $users = User::query()->whereIn('code', $employeeCodes)->get(['id', 'code'])->keyBy('code');
        if ($users->count() !== count($employeeCodes)) {
            $errors[] = 'one or more employee codes could not be found';
        }

        $values = [
            'od_start_date_time' => trim($row['od_start_date_time'] ?? ''),
            'od_end_date_time' => trim($row['od_end_date_time'] ?? ''),
            'reason' => trim($row['reason'] ?? ''),
        ];
        $validator = Validator::make($values, [
            'od_start_date_time' => ['required', 'date'],
            'od_end_date_time' => ['required', 'date', 'after:od_start_date_time'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $errors = array_merge($errors, $validator->errors()->all());

        $startDateTime = $values['od_start_date_time'];
        $endDateTime = $values['od_end_date_time'];
        if (! $validator->errors()->has('od_start_date_time')
            && ! $validator->errors()->has('od_end_date_time')) {
            $startDateTime = Carbon::parse($startDateTime)->format('Y-m-d H:i:s');
            $endDateTime = Carbon::parse($endDateTime)->format('Y-m-d H:i:s');
        }

        return [[
            'od_start_date_time' => $startDateTime,
            'od_end_date_time' => $endDateTime,
            'reason' => $values['reason'] !== '' ? $values['reason'] : null,
        ], $users->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all(), $errors];
    }
}
