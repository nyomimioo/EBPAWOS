<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemMessage;
use App\Models\SystemMessageTranslation;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\SystemMessageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SystemMessageFeatureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.locale' => 'en',
            'app.fallback_locale' => 'en',
            'system_messages.supported_locales' => ['en', 'my'],
        ]);
        DB::purge('sqlite');
        Cache::flush();

        $this->createSchema();
    }

    public function test_message_lookup_uses_requested_locale_then_fallback_and_interpolates_parameters(): void
    {
        $message = $this->createMessage('GREETING');
        $this->createTranslation($message, 'en', 'Hello :name');
        $this->createTranslation($message, 'my', 'မင်္ဂလာပါ :name');

        $service = app(SystemMessageService::class);

        $this->assertSame(
            'မင်္ဂလာပါ May',
            $service->getMessageByCode('GREETING', ['name' => 'May'], 'my')->message
        );
        $this->assertSame(
            'Hello May',
            $service->getMessageByCode('GREETING', ['name' => 'May'], 'fr')->message
        );
        $fallback = $this->createMessage('FALLBACK_ONLY');
        $this->createTranslation($fallback, 'en', 'Fallback locale text');
        $this->assertSame(
            'Fallback locale text',
            $service->getMessageByCode('FALLBACK_ONLY', [], 'my')->message
        );
        $this->assertSame('SUCCESS', $service->getMessageByCode('GREETING')->type);
    }

    public function test_missing_and_inactive_messages_return_only_the_safe_generic_fallback(): void
    {
        $inactive = $this->createMessage('PRIVATE_MESSAGE', false);
        $this->createTranslation($inactive, 'en', 'Sensitive inactive content');

        $service = app(SystemMessageService::class);

        $this->assertSame(
            config('system_messages.generic_fallback'),
            $service->getMessageByCode('PRIVATE_MESSAGE')->message
        );
        $this->assertSame(
            config('system_messages.generic_fallback'),
            $service->getMessageByCode('UNKNOWN_CODE')->message
        );
        $this->assertFalse($service->isActive('PRIVATE_MESSAGE'));
        $this->assertTrue($service->getMessageByCode('PRIVATE_MESSAGE')->fallback);
    }

    public function test_translation_updates_invalidate_cached_resolutions(): void
    {
        $message = $this->createMessage('CACHE_TEST');
        $translation = $this->createTranslation($message, 'en', 'Before');
        $service = app(SystemMessageService::class);

        $this->assertSame('Before', $service->getMessageByCode('CACHE_TEST')->message);

        $translation->update(['message' => 'After']);

        $this->assertSame('After', $service->getMessageByCode('CACHE_TEST')->message);
        $message->update(['is_active' => false]);
        $this->assertSame(
            config('system_messages.generic_fallback'),
            $service->getMessageByCode('CACHE_TEST')->message
        );
    }

    public function test_notification_text_is_stored_by_code_and_resolved_for_the_recipient_locale(): void
    {
        $message = $this->createMessage('TASK_ASSIGNED');
        $this->createTranslation($message, 'en', 'Request :reference requires review.');
        $this->createTranslation($message, 'my', 'တောင်းဆိုမှု :reference ကို စစ်ဆေးရန်လိုသည်။');
        $recipient = $this->createUser();
        $categoryId = DB::table('lookup_categories')->insertGetId([
            'category_code' => 'NOTIFICATION_TYPE',
            'is_active' => true,
        ]);
        DB::table('lookup_values')->insert([
            'category_id' => $categoryId,
            'value_code' => 'TASK_ASSIGNED',
            'label' => 'Task assigned',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($recipient)->withSession(['locale' => 'my']);
        $notification = app(NotificationService::class)->createForUserWithSystemMessage(
            $recipient,
            'TASK_ASSIGNED',
            'TASK_ASSIGNED',
            ['reference' => 'REQ-4']
        );

        $this->assertSame($message->id, $notification->system_message_id);
        $this->assertSame(['reference' => 'REQ-4'], $notification->message_parameters);
        $this->assertSame(
            'တောင်းဆိုမှု REQ-4 ကို စစ်ဆေးရန်လိုသည်။',
            app(NotificationService::class)
                ->getNotificationsForUser($recipient->id)
                ->first()
                ->message
        );
    }

    public function test_selected_system_administrator_can_manage_messages_and_changes_are_audited(): void
    {
        $admin = $this->createUser();
        $role = $this->assignRole($admin, 'System Administrator', [
            'system-messages.view',
            'system-messages.create',
            'system-messages.update',
        ]);
        $this->actingAs($admin)->withSession(['selected_role_id' => $role->id]);

        $this->assertFalse($admin->hasPermission('approvals.approve'));
        $this->get(route('system-messages.index'))->assertOk();
        $this->get(route('system-messages.create'))->assertOk()->assertSee('Translations');
        $this->post(route('system-messages.store'), [
            'message_code' => 'ADMIN_CREATED',
            'message_type' => 'SUCCESS',
            'category' => 'tests',
            'is_active' => '1',
            'translations' => [
                'en' => ['title' => 'Created', 'message' => 'Created message.'],
            ],
        ])->assertRedirect(route('system-messages.index'))
            ->assertSessionHas('system_message_type', 'info');

        $message = SystemMessage::query()->where('message_code', 'ADMIN_CREATED')->firstOrFail();
        $this->get(route('system-messages.edit', $message))
            ->assertOk()
            ->assertSee('ADMIN_CREATED')
            ->assertSee('Created message.');
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SYSTEM_MESSAGE_CREATED',
            'target_id' => $message->id,
        ]);

        $this->put(route('system-messages.update', $message), [
            'message_type' => 'WARNING',
            'category' => 'tests',
            'is_active' => '0',
            'translations' => [
                'en' => ['title' => 'Updated', 'message' => 'Updated message.'],
            ],
        ])->assertRedirect(route('system-messages.index'));

        $this->assertFalse($message->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SYSTEM_MESSAGE_UPDATED',
            'target_id' => $message->id,
        ]);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('system-messages.destroy'));
    }

    public function test_non_administrator_cannot_manage_messages_even_with_the_permission(): void
    {
        $user = $this->createUser();
        $role = $this->assignRole($user, 'Department Manager', [
            'system-messages.view',
            'system-messages.create',
        ]);

        $this->actingAs($user)->withSession(['selected_role_id' => $role->id]);
        $this->get(route('system-messages.index'))->assertForbidden();
        $this->post(route('system-messages.store'), [])->assertForbidden();
    }

    public function test_multi_role_access_changes_immediately_with_the_selected_role(): void
    {
        $user = $this->createUser();
        $manager = $this->assignRole($user, 'Department Manager', ['system-messages.view']);
        $admin = $this->assignRole($user, 'System Administrator', ['system-messages.view']);

        $this->actingAs($user)->withSession(['selected_role_id' => $manager->id]);
        $this->get(route('system-messages.index'))->assertForbidden();

        $this->post(route('role-context.store'), ['role_id' => $admin->id])
            ->assertRedirect(route('role-context.show'))
            ->assertSessionHas('selected_role_id', $admin->id);
        $this->get(route('system-messages.index'))->assertOk();
    }

    public function test_javascript_message_renderer_uses_text_nodes_for_untrusted_content(): void
    {
        $source = file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString('heading.textContent = String(title)', $source);
        $this->assertStringContainsString('body.textContent = String(message)', $source);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('company_email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('role_name');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('user_id');
            $table->timestamp('assigned_at')->nullable();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('permission_name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
        });
        Schema::create('system_messages', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('message_code')->unique();
            $table->string('message_type', 20)->default('INFO');
            $table->string('category', 100)->default('general');
            $table->boolean('is_active')->default(true);
            $table->string('title')->nullable();
            $table->text('message_template')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::create('system_message_translations', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('system_message_id');
            $table->string('locale', 20);
            $table->string('title')->nullable();
            $table->text('message');
            $table->timestamps();
            $table->unique(['system_message_id', 'locale']);
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('action', 100);
            $table->string('module', 100);
            $table->text('description')->nullable();
            $table->string('target_type', 100)->nullable();
            $table->unsignedInteger('target_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('notification_type_id');
            $table->unsignedInteger('system_message_id')->nullable();
            $table->json('message_parameters')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('related_type', 100)->nullable();
            $table->unsignedInteger('related_id')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    private function createMessage(string $code, bool $active = true): SystemMessage
    {
        return SystemMessage::query()->create([
            'message_code' => $code,
            'message_type' => 'SUCCESS',
            'category' => 'tests',
            'is_active' => $active,
        ]);
    }

    private function createTranslation(
        SystemMessage $message,
        string $locale,
        string $text
    ): SystemMessageTranslation {
        return $message->translations()->create([
            'locale' => $locale,
            'message' => $text,
        ]);
    }

    private function createUser(): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'company_email' => 'test@example.test',
            'password' => 'password',
        ]);
    }

    private function assignRole(User $user, string $name, array $permissionNames): Role
    {
        $role = Role::query()->create([
            'role_name' => $name,
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id, ['assigned_at' => now()]);

        foreach ($permissionNames as $permissionName) {
            $permission = Permission::query()->firstOrCreate([
                'permission_name' => $permissionName,
            ]);
            $role->permissions()->attach($permission->id);
        }

        return $role;
    }
}
