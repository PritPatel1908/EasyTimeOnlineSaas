<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\AnnouncementController;
use App\Http\Requests\Tenant\StoreAnnouncementRequest;
use App\Http\Requests\Tenant\UpdateAnnouncementRequest;
use App\Models\Tenant\Announcement;
use App\Models\Tenant\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class AnnouncementModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->text('message');
            $table->string('attachment')->nullable();
            $table->dateTime('from_date');
            $table->dateTime('to_date');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
        $migration = require base_path('database/migrations/tenant/2026_12_18_000000_add_soft_deletes_to_announcements_table.php');
        $migration->up();
        Schema::create('announcement_department', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->unsignedBigInteger('department_id');
            $table->timestamps();
        });

        DB::table('departments')->insert([
            ['id' => 10, 'name' => 'Operations', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 20, 'name' => 'Finance', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $admin = new User();
        $admin->id = 1;
        Auth::guard('tenant')->setUser($admin);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('announcement_department');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('departments');

        parent::tearDown();
    }

    public function test_announcement_routes_have_expected_permissions(): void
    {
        $expectedMiddleware = [
            'tenant.company-structure.announcements.index' => 'tenant.permission:Announcement,read',
            'tenant.company-structure.announcements.store' => 'tenant.permission:Announcement,create',
            'tenant.company-structure.announcements.update' => 'tenant.permission:Announcement,write',
            'tenant.company-structure.announcements.destroy' => 'tenant.permission:Announcement,delete',
            'tenant.company-structure.announcements.download-attachment' => 'tenant.permission:Announcement,read',
            'tenant.company-structure.announcements.preview-attachment' => 'tenant.permission:Announcement,read',
            'tenant.company-structure.announcements.dashboard-modal' => 'tenant.permission:Announcement,read',
        ];

        foreach ($expectedMiddleware as $routeName => $middleware) {
            $this->assertTrue(Route::has($routeName), $routeName);
            $this->assertContains($middleware, Route::getRoutes()->getByName($routeName)->gatherMiddleware());
        }
    }

    public function test_announcement_list_uses_location_style_row_actions(): void
    {
        $announcement = Announcement::query()->create([
            'from_date' => '2026-03-01',
            'to_date' => '2026-03-10',
            'message' => 'Office maintenance notice',
        ]);
        $announcement->departments()->sync([10]);

        $listView = app(AnnouncementController::class)->index();
        $html = view('company-structure.announcements.partials.rows', [
            'announcements' => $listView->getData()['announcements'],
        ])->render();

        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('action-icon d-inline-flex', $html);
        $this->assertStringContainsString('delete-announcement-btn', $html);
        $this->assertStringContainsString('Office maintenance notice', $html);
    }

    public function test_announcement_form_uses_location_style_section_cards(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        $html = view('company-structure.announcements.partials.form-fields', [
            'announcement' => new Announcement(),
            'departments' => collect(),
        ])->render();

        $this->assertSame(4, substr_count($html, 'class="card mb-4"'));
        $this->assertStringContainsString('Basic Information', $html);
        $this->assertStringContainsString('Department Assignment', $html);
        $this->assertStringContainsString('Announcement Message', $html);
        $this->assertStringContainsString('Attachment', $html);
        $this->assertSame(2, substr_count($html, 'type="datetime-local"'));
    }

    public function test_store_update_and_delete_sync_departments_and_private_attachment(): void
    {
        $this->assertTrue(Schema::hasColumn('announcements', 'deleted_at'));

        $storeRequest = $this->resolveRequest(StoreAnnouncementRequest::create(
            '/company-structure/announcements',
            'POST',
            [
                'from_date' => '2026-03-01T09:30:15',
                'to_date' => '2026-03-10T18:45:00',
                'department_ids' => [10, 20],
                'message' => 'Office maintenance notice',
            ],
            [],
            ['attachment' => UploadedFile::fake()->createWithContent('notice.pdf', '%PDF-1.4 announcement')],
        ));

        $storeResponse = app(AnnouncementController::class)->store($storeRequest);
        $announcement = DB::table('announcements')->first();

        $this->assertSame(302, $storeResponse->getStatusCode());
        $this->assertNotNull($announcement);
        $this->assertSame('Office maintenance notice', $announcement->message);
        $this->assertSame('2026-03-01 09:30:15', $announcement->from_date);
        $this->assertSame('2026-03-10 18:45:00', $announcement->to_date);
        $this->assertCount(2, DB::table('announcement_department')->where('announcement_id', $announcement->id)->get());
        Storage::disk('local')->assertExists($announcement->attachment);

        $previewRequest = UpdateAnnouncementRequest::create(
            '/company-structure/announcements/' . $announcement->id . '/attachment/preview',
            'GET',
        );
        $previewRequest->setRouteResolver(fn() => new class((int) $announcement->id)
        {
            public function __construct(private int $announcementId)
            {
            }

            public function parameter(string $key, mixed $default = null): mixed
            {
                return $key === 'announcement' ? $this->announcementId : $default;
            }
        });
        $previewResponse = app(AnnouncementController::class)->previewAttachment($previewRequest);
        $this->assertSame(200, $previewResponse->getStatusCode());
        $this->assertStringContainsString('inline', $previewResponse->headers->get('content-disposition'));

        $oldAttachment = $announcement->attachment;
        $updateRequest = $this->resolveRequest(UpdateAnnouncementRequest::create(
            '/company-structure/announcements/' . $announcement->id,
            'PUT',
            [
                'from_date' => '2026-03-02',
                'to_date' => '2026-03-12',
                'department_ids' => [20],
                'message' => 'Updated notice',
            ],
        ));
        $updateRequest->setRouteResolver(fn() => new class((int) $announcement->id)
        {
            public function __construct(private int $announcementId)
            {
            }

            public function parameter(string $key, mixed $default = null): mixed
            {
                return $key === 'announcement' ? $this->announcementId : $default;
            }
        });

        $updateResponse = app(AnnouncementController::class)->update($updateRequest);

        $this->assertSame(302, $updateResponse->getStatusCode());
        $this->assertSame('Updated notice', DB::table('announcements')->value('message'));
        $this->assertSame('2026-03-02 00:00:00', DB::table('announcements')->value('from_date'));
        $this->assertSame('2026-03-12 23:59:59', DB::table('announcements')->value('to_date'));
        $this->assertSame($oldAttachment, DB::table('announcements')->value('attachment'));
        $this->assertSame([20], DB::table('announcement_department')->where('announcement_id', $announcement->id)->pluck('department_id')->all());
        Storage::disk('local')->assertExists($oldAttachment);

        $deleteRequest = UpdateAnnouncementRequest::create('/company-structure/announcements/' . $announcement->id, 'DELETE');
        $deleteRequest->setRouteResolver(fn() => new class((int) $announcement->id)
        {
            public function __construct(private int $announcementId)
            {
            }

            public function parameter(string $key, mixed $default = null): mixed
            {
                return $key === 'announcement' ? $this->announcementId : $default;
            }
        });

        $deleteResponse = app(AnnouncementController::class)->destroy($deleteRequest);

        $this->assertSame(302, $deleteResponse->getStatusCode());
        $this->assertNotNull(DB::table('announcements')->where('id', $announcement->id)->value('deleted_at'));
        Storage::disk('local')->assertMissing($oldAttachment);
    }

    public function test_store_rejects_a_department_hidden_by_the_users_data_policy(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->id = 2;
        $user->shouldReceive('hasRole')->with('super_admin')->andReturnFalse();
        $user->shouldReceive('data_policy')->andReturn(new class
        {
            public function first(): object
            {
                return (object) ['self_only' => true];
            }
        });
        $user->shouldReceive('getRawOriginal')->with('department_id')->andReturn(null);
        Auth::guard('tenant')->setUser($user);

        $request = $this->resolveRequest(StoreAnnouncementRequest::create(
            '/company-structure/announcements',
            'POST',
            [
                'from_date' => '2026-03-01',
                'to_date' => '2026-03-10',
                'department_ids' => [20],
                'message' => 'Restricted notice',
            ],
        ));

        $this->expectException(ValidationException::class);
        app(AnnouncementController::class)->store($request);
    }

    public function test_announcement_queries_are_limited_to_allowed_departments_except_for_super_admins(): void
    {
        $allowedAnnouncement = Announcement::query()->create([
            'from_date' => '2026-03-01',
            'to_date' => '2026-03-10',
            'message' => 'Operations notice',
        ]);
        $allowedAnnouncement->departments()->sync([10]);

        $restrictedAnnouncement = Announcement::query()->create([
            'from_date' => '2026-03-01',
            'to_date' => '2026-03-10',
            'message' => 'Finance notice',
        ]);
        $restrictedAnnouncement->departments()->sync([20]);

        $user = Mockery::mock(User::class)->makePartial();
        $user->id = 2;
        $user->shouldReceive('hasRole')->with('super_admin')->andReturnFalse();
        $user->shouldReceive('data_policy')->andReturn(new class
        {
            public function first(): object
            {
                return new class
                {
                    public bool $self_only = false;
                    public bool $all_departments = false;

                    public function departments(): object
                    {
                        return new class
                        {
                            public function withoutGlobalScopes(array $scopes): self
                            {
                                return $this;
                            }

                            public function pluck(string $column): \Illuminate\Support\Collection
                            {
                                return collect([10]);
                            }
                        };
                    }
                };
            }
        });

        $this->assertSame(
            ['Operations notice'],
            Announcement::query()->visibleTo($user)->orderBy('message')->pluck('message')->all(),
        );
        $this->assertSame(
            ['Finance notice', 'Operations notice'],
            Announcement::query()->visibleTo(Auth::guard('tenant')->user())->orderBy('message')->pluck('message')->all(),
        );

        $this->expectException(ModelNotFoundException::class);
        Announcement::query()->visibleTo($user)->findOrFail($restrictedAnnouncement->id);
    }

    public function test_migration_extends_legacy_date_only_end_times_through_the_full_day(): void
    {
        Announcement::query()->create([
            'from_date' => '2026-03-01 00:00:00',
            'to_date' => '2026-03-10 00:00:00',
            'message' => 'Legacy date-only announcement',
        ]);

        $migration = require base_path('database/migrations/tenant/2026_12_19_150851_adjust_announcement_to_date_end_of_day.php');
        $migration->up();

        $this->assertSame('2026-03-10 23:59:59', DB::table('announcements')->value('to_date'));
    }

    private function resolveRequest(FormRequest $request): FormRequest
    {
        $request->setContainer($this->app);
        $request->setRedirector($this->app['redirect']);
        $request->validateResolved();

        return $request;
    }
}
