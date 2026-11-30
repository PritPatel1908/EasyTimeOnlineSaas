<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Tenant\CalendarEventController;
use App\Models\Tenant\CalendarEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CalendarEventPersistenceTest extends TestCase
{
    private string $connection = 'calendar_event_test';

    private string $originalDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefaultConnection = config('database.default');
        config([
            'database.connections.'.$this->connection => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => $this->connection,
        ]);
        DB::purge($this->connection);

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->string('user_type')->nullable();
            $table->string('status')->nullable();
            $table->softDeletes();
        });

        foreach ([
            'companies',
            'locations',
            'departments',
            'sub_departments',
            'units',
            'teams',
            'canteen_facilities',
            'areas',
            'machines',
            'categories',
            'designations',
        ] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->integer('status')->nullable();
                $table->softDeletes();
            });
        }

        $migration = require base_path('database/migrations/tenant/2026_11_30_155534_create_events_table.php');
        $migration->up();
        $masterIdsMigration = require base_path('database/migrations/tenant/2026_11_30_172400_add_master_ids_to_events_table.php');
        $masterIdsMigration->up();
        $jitsiRoomMigration = require base_path('database/migrations/tenant/2026_11_30_181600_add_jitsi_room_to_events_table.php');
        $jitsiRoomMigration->up();
    }

    protected function tearDown(): void
    {
        DB::disconnect($this->connection);
        DB::purge($this->connection);
        config(['database.default' => $this->originalDefaultConnection]);

        parent::tearDown();
    }

    public function test_calendar_event_is_saved_and_returned_in_fullcalendar_format(): void
    {
        DB::table('companies')->insert(['id' => 1, 'name' => 'Acme']);
        DB::table('users')->insert(['id' => 2, 'name' => 'Asha Patel', 'code' => 'E002', 'user_type' => 'employee']);
        $request = Request::create('/calendar', 'POST', [
            'title' => 'Team review',
            'event_type' => 'team_meeting',
            'start_at' => '2026-11-30T10:30',
            'end_at' => '2026-11-30T11:30',
            'master_ids' => ['company' => [1], 'employee' => [2]],
            'description' => 'Review the weekly plan.',
        ]);

        $response = app(CalendarEventController::class)->store($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertDatabaseHas('events', [
            'title' => 'Team review',
            'event_type' => 'team_meeting',
            'description' => 'Review the weekly plan.',
        ], $this->connection);
        $savedEvent = CalendarEvent::query()->where('title', 'Team review')->firstOrFail();
        $this->assertMatchesRegularExpression('/^easytime-[a-z0-9]{32}$/', $savedEvent->jitsi_room);
        $this->assertSame([
            ['type' => 'company', 'id' => 1],
            ['type' => 'employee', 'id' => 2],
        ], $savedEvent->master_ids);
        $eventView = app(CalendarEventController::class)->show('indinf', (string) $savedEvent->id);
        $this->assertSame([
            ['type' => 'Company', 'name' => 'Acme'],
            ['type' => 'Employee', 'name' => 'Asha Patel'],
        ], $eventView->getData()['masterSelections']);

        $eventsRequest = Request::create('/calendar/events', 'GET', [
            'start' => '2026-11-30',
            'end' => '2026-12-01',
        ]);
        $events = app(CalendarEventController::class)->events($eventsRequest)->getData(true);

        $this->assertCount(1, $events);
        $this->assertSame('Team review', $events[0]['title']);
        $this->assertSame('team_meeting', $events[0]['extendedProps']['event_type']);
        $this->assertSame([
            ['type' => 'company', 'id' => 1],
            ['type' => 'employee', 'id' => 2],
        ], $events[0]['extendedProps']['master_ids']);
        $this->assertSame($savedEvent->jitsi_room, $events[0]['extendedProps']['jitsi_room']);
    }

    public function test_dropping_an_event_saves_and_returns_json(): void
    {
        $request = Request::create('/calendar', 'POST', [
            'title' => 'Emergency Meeting',
            'event_type' => 'emergency_meeting',
            'start_at' => '2026-12-25',
            'all_day' => true,
        ]);
        $request->headers->set('Accept', 'application/json');

        $response = app(CalendarEventController::class)->store($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('2026-12-25', $response->getData(true)['start']);
        $this->assertTrue($response->getData(true)['allDay']);
        $this->assertMatchesRegularExpression('/^easytime-[a-z0-9]{32}$/', $response->getData(true)['extendedProps']['jitsi_room']);
        $this->assertDatabaseHas('events', [
            'title' => 'Emergency Meeting',
            'event_type' => 'emergency_meeting',
            'all_day' => true,
        ], $this->connection);
    }

    public function test_calendar_event_can_be_updated_from_its_edit_page(): void
    {
        DB::table('companies')->insert(['id' => 3, 'name' => 'Acme']);
        $event = CalendarEvent::query()->create([
            'title' => 'Old title',
            'event_type' => 'team_meeting',
            'start_at' => '2026-11-30 10:30:00',
        ]);
        $request = Request::create('/calendar/'.$event->id, 'PUT', [
            'title' => 'Updated title',
            'event_type' => 'general_meeting',
            'start_at' => '2026-11-30T12:00',
            'end_at' => '2026-11-30T13:00',
            'all_day' => false,
            'master_ids' => ['company' => [3]],
            'description' => 'Updated event details.',
        ]);

        $response = app(CalendarEventController::class)->update($request, 'indinf', (string) $event->id);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(url('calendar/'.$event->id), $response->getTargetUrl());
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Updated title',
            'event_type' => 'general_meeting',
            'description' => 'Updated event details.',
        ], $this->connection);
        $this->assertSame([['type' => 'company', 'id' => 3]], $event->fresh()->master_ids);
    }

    public function test_only_the_three_meeting_types_are_accepted_for_new_events(): void
    {
        foreach (['general_meeting', 'emergency_meeting'] as $eventType) {
            $request = Request::create('/calendar', 'POST', [
                'title' => 'Scheduled meeting',
                'event_type' => $eventType,
                'start_at' => '2026-11-30T10:30',
            ]);

            app(CalendarEventController::class)->store($request);
        }

        $this->assertDatabaseCount('events', 2, $this->connection);

        $this->expectException(ValidationException::class);
        app(CalendarEventController::class)->store(Request::create('/calendar', 'POST', [
            'title' => 'Old event type',
            'event_type' => 'leave',
            'start_at' => '2026-11-30T10:30',
        ]));
    }

    public function test_add_edit_and_view_actions_use_separate_pages(): void
    {
        $controller = app(CalendarEventController::class);
        $event = CalendarEvent::query()->create([
            'title' => 'Team review',
            'event_type' => 'team_meeting',
            'start_at' => '2026-11-30 10:30:00',
        ]);

        $createView = $controller->create(Request::create('/calendar/create'));
        $this->assertSame('calendar.create', $createView->name());
        $this->assertSame([
            'company',
            'location',
            'department',
            'sub_department',
            'unit',
            'team',
            'canteen_facility',
            'area',
            'machine',
            'category',
            'designation',
            'employee',
        ], array_keys($createView->getData()['masterOptions']));
        $this->assertSame([
            'Company',
            'Location',
            'Department',
            'Sub Department',
            'Unit (Mill)',
            'Team',
            'Canteen Facility',
            'Area',
            'Machine',
            'Category',
            'Designation',
            'Employee',
        ], array_column($createView->getData()['masterOptions'], 'label'));
        $this->assertSame('calendar.edit', $controller->edit('indinf', (string) $event->id)->name());
        $this->assertSame('calendar.show', $controller->show('indinf', (string) $event->id)->name());
    }
}
