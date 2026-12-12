<?php

namespace App\Repositories;

use App\Contracts\AddressLocationRepositoryInterface;
use App\Models\BuildingNumber;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\Street;
use App\Models\Township;
use App\Models\Ward;
use Illuminate\Support\Collection;

class AddressLocationRepository implements AddressLocationRepositoryInterface
{
    public function getCountries(): Collection
    {
        return Country::query()
            ->select('id', 'country_name as name')
            ->orderBy('country_name')
            ->get();
    }

    public function getRegions(int $countryId): Collection
    {
        return Region::query()
            ->where('country_id', $countryId)
            ->select('id', 'region_name as name')
            ->orderBy('region_name')
            ->get();
    }

    public function getCities(int $regionId): Collection
    {
        return City::query()
            ->where('region_id', $regionId)
            ->select('id', 'city_name as name')
            ->orderBy('city_name')
            ->get();
    }

    public function getTownships(int $cityId): Collection
    {
        return Township::query()
            ->where('city_id', $cityId)
            ->select('id', 'township_name as name')
            ->orderBy('township_name')
            ->get();
    }

    public function getWards(int $townshipId): Collection
    {
        return Ward::query()
            ->where('township_id', $townshipId)
            ->select('id', 'ward_name as name')
            ->orderBy('ward_name')
            ->get();
    }

    public function getStreets(int $wardId): Collection
    {
        return Street::query()
            ->where('ward_id', $wardId)
            ->select('id', 'street_name as name')
            ->orderBy('street_name')
            ->get();
    }

    public function getBuildingNumbers(int $streetId): Collection
    {
        return BuildingNumber::query()
            ->where('street_id', $streetId)
            ->select('id', 'building_number as name')
            ->orderBy('building_number')
            ->get();
    }
}