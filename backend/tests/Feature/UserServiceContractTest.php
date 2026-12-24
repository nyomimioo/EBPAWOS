<?php

namespace Tests\Feature;

use App\Contracts\UserServiceInterface;
use App\Services\UserService;
use Tests\TestCase;

class UserServiceContractTest extends TestCase
{
    public function test_user_service_contract_resolves_for_user_management(): void
    {
        $this->assertInstanceOf(
            UserService::class,
            app(UserServiceInterface::class)
        );
    }
}
