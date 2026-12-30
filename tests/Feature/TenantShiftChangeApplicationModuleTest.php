<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\Tenant\StoreShiftChangeApplicationRequest;
use App\Jobs\Tenant\CreateShiftChangeApplicationApprovals;
use App\Models\Tenant\ApprovalStatus;
use App\Models\Tenant\ShiftChangeApplication;
use App\Services\Tenant\ShiftChangeApplicationWorkflow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class TenantShiftChangeApplicationModuleTest extends TestCase
{
    public function test_shift_change_application_uses_existing_tables_and_approval_relations(): void
    {
        $application = new ShiftChangeApplication;

        $this->assertSame('shift_change_applications', $application->getTable());
        $this->assertSame(MorphMany::class, get_class($application->approval_statuses()));
        $this->assertSame([
            'employee_codes',
            'shift_type',
            'shifts',
            'shift_rotation_code',
            'from_date',
            'is_forever',
            'to_date',
            'reason',
            'approval_status',
        ], ShiftChangeApplication::IMPORT_EXPORT_COLUMNS);
    }

    public function test_shift_change_application_approval_status_aggregates_flows(): void
    {
        $application = new ShiftChangeApplication;
        $application->setRelation('approval_statuses', collect([
            new ApprovalStatus(['approval_status' => 'approved']),
            new ApprovalStatus(['approval_status' => 'pending']),
        ]));

        $this->assertSame('pending', $application->overallApprovalStatus());

        $application->setRelation('approval_statuses', collect([
            new ApprovalStatus(['approval_status' => 'approved']),
            new ApprovalStatus(['approval_status' => 'rejected']),
        ]));

        $this->assertSame('rejected', $application->overallApprovalStatus());
    }

    public function test_shift_change_application_request_validates_shift_change_fields(): void
    {
        $rules = (new StoreShiftChangeApplicationRequest)->rules();

        $this->assertSame('required', $rules['shift_type'][0]);
        $this->assertArrayHasKey('shift_ids.*', $rules);
        $this->assertArrayHasKey('shift_rotation_id', $rules);
        $this->assertArrayHasKey('employee_filters.department_id.*', $rules);
        $this->assertContains('after_or_equal:from_date', $rules['to_date']);
        $this->assertSame(['nullable', 'boolean'], $rules['is_forever']);
    }

    public function test_auto_shift_change_requires_at_least_two_shifts(): void
    {
        $request = new StoreShiftChangeApplicationRequest;
        $rules = $request->rules();

        $this->assertIsArray($rules['shift_ids']);
        $this->assertContains('min:1', $rules['shift_ids']);
        $this->assertInstanceOf(\Closure::class, $rules['shift_ids'][4]);

        $failure = null;
        $rules['shift_ids'][4](
            'shift_ids',
            [10],
            static function (string $message) use (&$failure): void {
                $failure = $message;
            },
        );

        $this->assertNull($failure);

        $request->merge(['shift_type' => 'auto']);
        $rules = $request->rules();
        $rules['shift_ids'][4](
            'shift_ids',
            [10],
            static function (string $message) use (&$failure): void {
                $failure = $message;
            },
        );

        $this->assertSame('The auto shift type must have at least two shifts.', $failure);
    }

    public function test_shift_change_approval_creation_runs_as_a_queued_job(): void
    {
        $this->assertTrue(is_subclass_of(CreateShiftChangeApplicationApprovals::class, ShouldQueue::class));
    }

    public function test_workflow_rejects_overlapping_pending_or_approved_same_shift_and_allows_editing_itself(): void
    {
        $this->createOverlapTables();

        try {
            DB::table('users')->insert([
                'id' => 101,
                'name' => 'Employee',
                'code' => 'E001',
            ]);
            DB::table('shifts')->insert([
                'id' => 10,
                'name' => 'Morning',
            ]);
            DB::table('shift_change_applications')->insert([
                'id' => 1,
                'shift_type' => 'fixed',
                'from_date' => '2026-10-20',
                'is_forever' => false,
                'to_date' => '2026-10-31',
            ]);
            DB::table('shift_change_application_users')->insert([
                'shift_change_application_id' => 1,
                'user_id' => 101,
            ]);
            DB::table('shift_change_application_shifts')->insert([
                'shift_change_application_id' => 1,
                'shift_id' => 10,
            ]);
            DB::table('approval_statuses')->insert([
                'approvable_id' => 1,
                'approvable_type' => ShiftChangeApplication::class,
                'approval_status' => 'pending',
            ]);

            $workflow = app(ShiftChangeApplicationWorkflow::class);
            $method = new ReflectionMethod($workflow, 'ensureNoOverlappingApplications');
            $method->setAccessible(true);
            $payload = [
                'shift_type' => 'fixed',
                'from_date' => '2026-10-25',
                'is_forever' => false,
                'to_date' => '2026-11-05',
            ];

            try {
                $method->invoke($workflow, $payload, [101], [10]);
                $this->fail('An overlapping pending application should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('from_date', $exception->errors());
            }

            DB::table('approval_statuses')
                ->where('approvable_id', 1)
                ->update(['approval_status' => 'approved']);
            try {
                $method->invoke($workflow, $payload, [101], [10]);
                $this->fail('An overlapping approved application should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('from_date', $exception->errors());
            }

            DB::table('approval_statuses')
                ->where('approvable_id', 1)
                ->update(['approval_status' => 'rejected']);
            $method->invoke($workflow, $payload, [101], [10]);

            $method->invoke($workflow, $payload, [101], [10], 1);
        } finally {
            $this->dropOverlapTables();
        }
    }

    private function createOverlapTables(): void
    {
        Schema::create('users', function ($table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('shifts', function ($table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('shift_change_applications', function ($table): void {
            $table->id();
            $table->string('shift_type');
            $table->unsignedBigInteger('shift_rotation_id')->nullable();
            $table->date('from_date');
            $table->boolean('is_forever')->default(false);
            $table->date('to_date')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('shift_change_application_users', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('shift_change_application_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
        Schema::create('shift_change_application_shifts', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('shift_change_application_id');
            $table->unsignedBigInteger('shift_id');
            $table->timestamps();
        });
        Schema::create('approval_statuses', function ($table): void {
            $table->id();
            $table->morphs('approvable');
            $table->string('approval_status');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    private function dropOverlapTables(): void
    {
        Schema::dropIfExists('approval_statuses');
        Schema::dropIfExists('shift_change_application_shifts');
        Schema::dropIfExists('shift_change_application_users');
        Schema::dropIfExists('shift_change_applications');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('users');
    }
}
