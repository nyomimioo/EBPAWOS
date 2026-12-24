<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MyanmarAdministrativeDivisionsSeeder extends Seeder
{
    private const INSERT_CHUNK_SIZE = 200;

    public function run(): void
    {
        $path = database_path('data/myanmar-administrative-divisions.json');
        if (! is_file($path)) {
            throw new RuntimeException("Myanmar administrative divisions file not found: {$path}");
        }

        $document = json_decode(
            file_get_contents($path),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $data = $document['data'] ?? null;
        foreach (['region', 'district', 'township', 'ward'] as $level) {
            if (! isset($data[$level]) || ! is_array($data[$level])) {
                throw new RuntimeException("Myanmar administrative divisions data is missing [{$level}].");
            }
        }

        $now = now();
        $countryName = $document['meta']['countryName']['en'] ?? 'Myanmar';
        $country = DB::table('countries')
            ->where('country_code', 'MMR')
            ->first(['id']);
        if ($country) {
            DB::table('countries')
                ->where('id', $country->id)
                ->update([
                    'country_name' => $countryName,
                    'updated_at' => $now,
                ]);
            $countryId = (int) $country->id;
        } else {
            $countryId = (int) DB::table('countries')->insertGetId([
                'country_name' => $countryName,
                'country_code' => 'MMR',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $regionRows = [];
        foreach ($data['region'] as $region) {
            $regionRows[] = [
                'country_id' => $countryId,
                'region_name' => $this->name($region, 'region'),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $this->upsert(
            'regions',
            $regionRows,
            ['country_id', 'region_name'],
            ['updated_at']
        );

        $regionIdsByName = DB::table('regions')
            ->where('country_id', $countryId)
            ->pluck('id', 'region_name')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $regionIdsBySourceId = [];
        foreach ($data['region'] as $region) {
            $name = $this->name($region, 'region');
            if (! isset($regionIdsByName[$name])) {
                throw new RuntimeException("Unable to resolve seeded region [{$name}].");
            }
            $regionIdsBySourceId[$region['id']] = $regionIdsByName[$name];
        }

        $cityRows = [];
        $districtParents = [];
        foreach ($data['district'] as $district) {
            $regionSourceId = $this->parentId($district, 'district');
            if (! isset($regionIdsBySourceId[$regionSourceId])) {
                throw new RuntimeException("District [{$district['id']}] references an unknown region.");
            }
            $regionId = $regionIdsBySourceId[$regionSourceId];
            $cityName = $this->name($district, 'district');
            $districtParents[$district['id']] = [$regionId, $cityName];
            $cityRows[] = [
                'region_id' => $regionId,
                'city_name' => $cityName,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $this->upsert('cities', $cityRows, ['region_id', 'city_name'], ['updated_at']);

        $cityIdsByName = DB::table('cities')
            ->whereIn('region_id', array_values($regionIdsBySourceId))
            ->get(['id', 'region_id', 'city_name'])
            ->mapWithKeys(static fn ($city): array => [
                $city->region_id.'|'.$city->city_name => (int) $city->id,
            ])
            ->all();
        $cityIdsByDistrictId = [];
        foreach ($districtParents as $districtSourceId => [$regionId, $cityName]) {
            $key = $regionId.'|'.$cityName;
            if (! isset($cityIdsByName[$key])) {
                throw new RuntimeException("Unable to resolve seeded city [{$cityName}].");
            }
            $cityIdsByDistrictId[$districtSourceId] = $cityIdsByName[$key];
        }

        $townshipRows = [];
        $townshipParents = [];
        foreach ($data['township'] as $township) {
            $districtSourceId = $this->parentId($township, 'township');
            if (! isset($cityIdsByDistrictId[$districtSourceId])) {
                throw new RuntimeException("Township [{$township['id']}] references an unknown district.");
            }
            $cityId = $cityIdsByDistrictId[$districtSourceId];
            $townshipName = $this->name($township, 'township');
            $townshipParents[$township['id']] = [$cityId, $townshipName];
            $townshipRows[] = [
                'city_id' => $cityId,
                'township_name' => $townshipName,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $this->upsert(
            'townships',
            $townshipRows,
            ['city_id', 'township_name'],
            ['updated_at']
        );

        $townshipIdsByName = DB::table('townships')
            ->whereIn('city_id', array_values($cityIdsByDistrictId))
            ->get(['id', 'city_id', 'township_name'])
            ->mapWithKeys(static fn ($township): array => [
                $township->city_id.'|'.$township->township_name => (int) $township->id,
            ])
            ->all();
        $townshipIdsBySourceId = [];
        foreach ($townshipParents as $townshipSourceId => [$cityId, $townshipName]) {
            $key = $cityId.'|'.$townshipName;
            if (! isset($townshipIdsByName[$key])) {
                throw new RuntimeException("Unable to resolve seeded township [{$townshipName}].");
            }
            $townshipIdsBySourceId[$townshipSourceId] = $townshipIdsByName[$key];
        }

        $existingWardKeys = [];
        DB::table('wards')
            ->whereIn('township_id', array_values($townshipIdsBySourceId))
            ->get(['township_id', 'ward_name'])
            ->each(static function ($ward) use (&$existingWardKeys): void {
                $existingWardKeys[$ward->township_id.'|'.$ward->ward_name] = true;
            });

        $wardRows = [];
        foreach ($data['ward'] as $ward) {
            $townshipSourceId = $this->parentId($ward, 'ward');
            if (! isset($townshipIdsBySourceId[$townshipSourceId])) {
                throw new RuntimeException("Ward [{$ward['id']}] references an unknown township.");
            }
            $townshipId = $townshipIdsBySourceId[$townshipSourceId];
            $wardName = $this->name($ward, 'ward');
            $key = $townshipId.'|'.$wardName;
            if (isset($existingWardKeys[$key])) {
                continue;
            }

            $existingWardKeys[$key] = true;
            $wardRows[] = [
                'township_id' => $townshipId,
                'ward_name' => $wardName,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($wardRows, self::INSERT_CHUNK_SIZE) as $chunk) {
            DB::table('wards')->insert($chunk);
        }

        // The source ends at wards; streets, buildings, and user addresses need real address data.
        $this->command?->info(sprintf(
            'Seeded Myanmar: %d regions, %d cities, %d townships, %d wards.',
            count($regionRows),
            count($cityRows),
            count($townshipRows),
            count($wardRows)
        ));
    }

    private function upsert(
        string $table,
        array $rows,
        array $uniqueBy,
        array $update
    ): void {
        foreach (array_chunk($rows, self::INSERT_CHUNK_SIZE) as $chunk) {
            DB::table($table)->upsert($chunk, $uniqueBy, $update);
        }
    }

    private function name(array $record, string $level): string
    {
        $name = trim((string) ($record['name_en'] ?? ''));
        if ($name === '') {
            throw new RuntimeException("Myanmar {$level} record has no English name.");
        }

        return $name;
    }

    private function parentId(array $record, string $level): string
    {
        $parentId = $record['parent_id'] ?? null;
        if (! is_string($parentId) || $parentId === '') {
            throw new RuntimeException("Myanmar {$level} record has no parent ID.");
        }

        return $parentId;
    }
}
