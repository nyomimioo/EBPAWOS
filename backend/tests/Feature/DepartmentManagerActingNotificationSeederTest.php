<?php

namespace Tests\Feature;

use Database\Seeders\DepartmentManagerActingNotificationSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DepartmentManagerActingNotificationSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');

        Schema::create('lookup_categories', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('category_code');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('lookup_values', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('category_id');
            $table->string('value_code');
            $table->string('label')->nullable();
            $table->text('description')->nullable();
            $table->integer('sort_order')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('lookup_categories')->insert([
            'id' => 1,
            'category_code' => 'NOTIFICATION_TYPE',
            'is_active' => true,
        ]);
        DB::table('lookup_values')->insert([
            'id' => 1,
            'category_id' => 1,
            'value_code' => 'TASK_ASSIGNED',
            'label' => 'Task Assigned',
            'is_active' => true,
        ]);
    }

    public function test_seeder_is_narrow_and_idempotent(): void
    {
        $seeder = new DepartmentManagerActingNotificationSeeder;
        $seeder->run();
        $seeder->run();

        $this->assertSame(
            3,
            DB::table('lookup_values')->count()
        );
        $this->assertSame(
            'Task Assigned',
            DB::table('lookup_values')
                ->where('value_code', 'TASK_ASSIGNED')
                ->value('label')
        );
        $this->assertSame(
            1,
            DB::table('lookup_values')
                ->where('value_code', 'DEPARTMENT_MANAGER_ACTING_CREATED')
                ->count()
        );
        $this->assertSame(
            1,
            DB::table('lookup_values')
                ->where('value_code', 'DEPARTMENT_MANAGER_ACTING_REVOKED')
                ->count()
        );
    }
}
