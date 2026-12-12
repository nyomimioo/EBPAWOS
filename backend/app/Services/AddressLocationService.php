<?php

namespace App\Services;

use App\Contracts\AddressLocationRepositoryInterface;
use Illuminate\Support\Collection;

class AddressLocationService
{
    public function __construct(
        private AddressLocationRepositoryInterface $addressLocationRepository
    ) {}

    public function getCountries(): Collection
    {
        return $this->addressLocationRepository->getCountries();
    }

    public function getRegions(int $countryId): Collection
    {
        return $this->addressLocationRepository->getRegions($countryId);
    }

    public function getCities(int $regionId): Collection
    {
        return $this->addressLocationRepository->getCities($regionId);
    }

    public function getTownships(int $cityId): Collection
    {
        return $this->addressLocationRepository->getTownships($cityId);
    }

    public function getWards(int $townshipId): Collection
    {
        return $this->addressLocationRepository->getWards($townshipId);
    }

    public function getStreets(int $wardId): Collection
    {
        return $this->addressLocationRepository->getStreets($wardId);
    }

    public function getBuildingNumbers(int $streetId): Collection
    {
        return $this->addressLocationRepository->getBuildingNumbers($streetId);
    }
}