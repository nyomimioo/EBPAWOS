<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class FriendlyErrorPageTest extends TestCase
{
    public function test_not_found_response_shows_a_friendly_message(): void
    {
        $this->get('/page-that-does-not-exist')
            ->assertNotFound()
            ->assertSee('We could not find that page')
            ->assertDontSee('404');
    }

    public function test_unexpected_error_does_not_expose_exception_details(): void
    {
        Route::get('/test/friendly-server-error', static function () {
            throw new RuntimeException('Sensitive internal exception detail');
        });

        $this->get('/test/friendly-server-error')
            ->assertServerError()
            ->assertSee('Something went wrong')
            ->assertDontSee('Sensitive internal exception detail')
            ->assertDontSee('Stack trace');
    }

    public function test_forbidden_response_shows_a_friendly_message(): void
    {
        Route::get('/test/friendly-forbidden', static fn () => abort(403));

        $this->get('/test/friendly-forbidden')
            ->assertForbidden()
            ->assertSee('You do not have access to this page')
            ->assertDontSee('403');
    }
}
