<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface AddressLocationRepositoryInterface
{
    public function getCountries(): Collection;
    public function getRegions(int $countryId): Collection;
    public function getCities(int $regionId): Collection;
    public function getTownships(int $cityId): Collection;
    public function getWards(int $townshipId): Collection;
    public function getStreets(int $wardId): Collection;
    public function getBuildingNumbers(int $streetId): Collection;
}