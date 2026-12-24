<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    private int $activeStatusId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        $this->createSchema();
        $this->activeStatusId = (int) DB::table('lookup_values')->insertGetId([
            'category_id' => 1,
            'value_code' => 'ACTIVE',
            'label' => 'Active',
            'is_active' => true,
        ]);
        DB::table('lookup_values')->insert([
            'category_id' => 1,
            'value_code' => 'INACTIVE',
            'label' => 'Inactive',
            'is_active' => true,
        ]);
    }

    public function test_active_company_email_receives_a_reset_link_and_can_reset_password_once(): void
    {
        Notification::fake();
        $user = $this->createUser('it.officer@example.test');

        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'), [
            'company_email' => 'IT.Officer@Example.Test',
        ])->assertSessionHas(
            'status',
            'Request submitted successfully. If an active account matches that company email, password reset instructions will be sent. Please check your inbox.'
        );

        $token = null;
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            }
        );
        $this->assertSame('it.officer@example.test', $user->getEmailForPasswordReset());
        $this->assertSame('it.officer@example.test', $user->routeNotificationFor('mail'));

        $this->get(route('password.reset', [
            'token' => $token,
            'email' => $user->company_email,
        ]))->assertOk();

        $this->post(route('password.update'), [
            'token' => $token,
            'company_email' => $user->company_email,
            'password' => 'Strong-New-Password-92!',
            'password_confirmation' => 'Strong-New-Password-92!',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('Strong-New-Password-92!', $user->password));
        $this->assertSame(0, DB::table('password_reset_tokens')->count());

        $this->post(route('password.update'), [
            'token' => $token,
            'company_email' => $user->company_email,
            'password' => 'Another-Password-92!',
            'password_confirmation' => 'Another-Password-92!',
        ])->assertSessionHasErrors('token');

        $this->assertTrue(Hash::check('Strong-New-Password-92!', $user->fresh()->password));
    }

    public function test_unknown_or_inactive_accounts_receive_the_same_generic_response_without_mail(): void
    {
        Notification::fake();
        $inactiveStatusId = (int) DB::table('lookup_values')
            ->where('value_code', 'INACTIVE')
            ->value('id');
        $this->createUser('inactive@example.test', $inactiveStatusId);

        $response = $this->post(route('password.email'), [
            'company_email' => 'missing@example.test',
        ]);
        $response->assertSessionHas(
            'status',
            'Request submitted successfully. If an active account matches that company email, password reset instructions will be sent. Please check your inbox.'
        );
        $unknownStatus = session('status');

        $response = $this->post(route('password.email'), [
            'company_email' => 'inactive@example.test',
        ]);
        $response->assertSessionHas('status');
        $this->assertSame($unknownStatus, session('status'));
        Notification::assertNothingSent();
    }

    private function createUser(string $companyEmail, ?int $accountStatusId = null): User
    {
        return User::query()->create([
            'name' => 'Test Officer',
            'company_email' => $companyEmail,
            'account_status_id' => $accountStatusId ?? $this->activeStatusId,
            'password' => 'Old-Password-92!',
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('category_code')->unique();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('lookup_categories');
            $table->string('value_code');
            $table->string('label');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('company_email')->unique();
            $table->foreignId('account_status_id')->nullable();
            $table->string('password');
            $table->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        DB::table('lookup_categories')->insert([
            'id' => 1,
            'category_code' => 'ACCOUNT_STATUS',
            'is_active' => true,
        ]);
    }
}
