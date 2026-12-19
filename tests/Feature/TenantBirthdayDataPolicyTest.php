<?php

namespace Tests\Feature;

use App\Models\Tenant\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantBirthdayDataPolicyTest extends TestCase
{
    public function test_birthday_employees_respect_the_current_users_self_only_data_policy(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('user_type');
            $table->date('dob')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->softDeletes();
        });

        DB::table('users')->insert([
            ['id' => 10, 'user_type' => 'employee', 'dob' => today()->toDateString(), 'created_by' => null],
            ['id' => 11, 'user_type' => 'employee', 'dob' => today()->toDateString(), 'created_by' => null],
            ['id' => 12, 'user_type' => 'admin', 'dob' => today()->toDateString(), 'created_by' => 10],
        ]);

        $policy = (object) ['self_only' => true];
        $policyRelation = new class($policy)
        {
            public function __construct(private object $policy)
            {
            }

            public function first(): object
            {
                return $this->policy;
            }
        };
        $areasRelation = new class
        {
            public function withoutGlobalScopes(array $scopes): self
            {
                return $this;
            }

            public function pluck(string $column)
            {
                return collect();
            }
        };

        $user = $this->getMockBuilder(User::class)
            ->onlyMethods(['hasRole', 'data_policy', 'areas'])
            ->getMock();
        $user->forceFill(['id' => 10]);
        $user->method('hasRole')->with('super_admin')->willReturn(false);
        $user->method('data_policy')->willReturn($policyRelation);
        $user->method('areas')->willReturn($areasRelation);
        Auth::guard('tenant')->setUser($user);

        $visibleBirthdays = User::query()
            ->where('user_type', 'employee')
            ->whereDate('dob', today())
            ->pluck('id')
            ->all();

        $this->assertSame([10], $visibleBirthdays);
    }
}
