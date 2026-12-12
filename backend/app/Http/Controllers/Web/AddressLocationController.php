<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AddressLocationService;
use Illuminate\Http\JsonResponse;

class AddressLocationController extends Controller
{
    public function __construct(
        private AddressLocationService $addressLocationService
    ) {}

    public function countries(): JsonResponse
    {
        return response()->json(
            $this->addressLocationService->getCountries()
        );
    }

    public function regions(int $country): JsonResponse
    {
        return response()->json(
            $this->addressLocationService->getRegions($country)
        );
    }

    public function cities(int $region): JsonResponse
    {
        return response()->json(
            $this->addressLocationService->getCities($region)
        );
    }

    public function townships(int $city): JsonResponse
    {
        return response()->json(
            $this->addressLocationService->getTownships($city)
        );
    }

    public function wards(int $township): JsonResponse
    {
        return response()->json(
            $this->addressLocationService->getWards($township)
        );
    }

    public function streets(int $ward): JsonResponse
    {
        return response()->json(
            $this->addressLocationService->getStreets($ward)
        );
    }

    public function buildingNumbers(int $street): JsonResponse
    {
        return response()->json(
            $this->addressLocationService->getBuildingNumbers($street)
        );
    }
}