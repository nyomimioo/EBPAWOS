<?php

namespace App\Contracts;

use App\Models\RequestType;
use App\Models\User;
use Illuminate\Support\Collection;

interface RequestTypeServiceInterface
{
    public function getRequestTypes(string $search = ''): Collection;

    public function createRequestType(array $data): RequestType;

    public function updateRequestType(RequestType $requestType, array $data): RequestType;

    public function deactivateRequestType(
        RequestType $requestType,
        User $actor,
        string $ipAddress
    ): RequestType;

    public function reactivateRequestType(
        RequestType $requestType,
        User $actor,
        string $ipAddress
    ): RequestType;
}