<?php

namespace Tests\Feature;

use Database\Seeders\MyanmarAdministrativeDivisionsSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MyanmarAdministrativeDivisionsSeederTest extends TestCase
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

        Schema::create('countries', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('country_name', 150)->unique();
            $table->string('country_code', 3)->unique();
            $table->timestamps();
        });
        Schema::create('regions', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('country_id');
            $table->string('region_name', 150);
            $table->timestamps();
            $table->unique(['country_id', 'region_name']);
        });
        Schema::create('cities', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('region_id');
            $table->string('city_name', 150);
            $table->timestamps();
            $table->unique(['region_id', 'city_name']);
        });
        Schema::create('townships', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('city_id');
            $table->string('township_name', 150);
            $table->timestamps();
            $table->unique(['city_id', 'township_name']);
        });
        Schema::create('wards', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('township_id');
            $table->string('ward_name', 150);
            $table->timestamps();
            $table->index(['township_id', 'ward_name']);
        });
        Schema::create('streets', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('ward_id');
            $table->string('street_name', 150);
            $table->timestamps();
        });
        Schema::create('building_numbers', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('street_id');
            $table->string('building_number', 50);
            $table->timestamps();
        });
        Schema::create('addresses', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedInteger('building_number_id');
            $table->timestamps();
        });
    }

    public function test_it_seeds_myanmar_geography_idempotently_using_parent_relationships(): void
    {
        $seeder = app(MyanmarAdministrativeDivisionsSeeder::class);
        $seeder->run();

        $this->assertDatabaseHas('countries', [
            'country_name' => 'Myanmar',
            'country_code' => 'MMR',
        ]);
        $this->assertSame(15, DB::table('regions')->count());
        $this->assertSame(77, DB::table('cities')->count());
        $this->assertSame(491, DB::table('townships')->count());
        $this->assertSame(17016, DB::table('wards')->count());

        $this->assertDatabaseHas('regions', ['region_name' => 'Ayeyarwady']);
        $regionId = DB::table('regions')->where('region_name', 'Ayeyarwady')->value('id');
        $cityId = DB::table('cities')
            ->where('region_id', $regionId)
            ->where('city_name', 'Pyapon')
            ->value('id');
        $townshipId = DB::table('townships')
            ->where('city_id', $cityId)
            ->where('township_name', 'Bogale')
            ->value('id');
        $this->assertDatabaseHas('wards', [
            'township_id' => $townshipId,
            'ward_name' => 'No (1) Quarter',
        ]);

        $seeder->run();

        $this->assertSame(1, DB::table('countries')->count());
        $this->assertSame(15, DB::table('regions')->count());
        $this->assertSame(77, DB::table('cities')->count());
        $this->assertSame(491, DB::table('townships')->count());
        $this->assertSame(17016, DB::table('wards')->count());
        $this->assertSame(0, DB::table('streets')->count());
        $this->assertSame(0, DB::table('building_numbers')->count());
        $this->assertSame(0, DB::table('addresses')->count());
    }
}
