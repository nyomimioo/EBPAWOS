<?php

namespace Tests\Feature;

use App\Services\RecaptchaVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LoginRecaptchaTest extends TestCase
{
    public function test_login_requires_a_recaptcha_response_before_authenticating(): void
    {
        Http::fake();

        $this->post(route('login.store'), [
            'company_email' => 'user@example.test',
            'password' => 'test-password',
        ])->assertSessionHasErrors('g-recaptcha-response');

        Http::assertNothingSent();
    }

    public function test_recaptcha_token_is_not_passed_as_a_login_credential(): void
    {
        config(['services.recaptcha.secret_key' => 'test-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => true,
                'score' => 0.9,
                'action' => 'login',
            ]),
        ]);
        $authGuard = Auth::guard();
        Auth::shouldReceive('guard')->andReturn($authGuard);
        Auth::shouldReceive('attempt')
            ->once()
            ->with([
                'company_email' => 'user@example.test',
                'password' => 'test-password',
            ], false)
            ->andReturnFalse();

        $this->post(route('login.store'), [
            'company_email' => 'user@example.test',
            'password' => 'test-password',
            'g-recaptcha-response' => 'test-token',
        ])->assertSessionHasErrors('company_email');
    }

    public function test_it_verifies_the_token_with_google_using_the_server_secret(): void
    {
        config(['services.recaptcha.secret_key' => 'test-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => true,
                'score' => 0.9,
                'action' => 'login',
            ]),
        ]);

        $this->assertTrue(app(RecaptchaVerifier::class)->verify('test-token'));

        Http::assertSent(fn (Request $request): bool => $request->url()
            === 'https://www.google.com/recaptcha/api/siteverify'
            && $request['secret'] === 'test-secret'
            && $request['response'] === 'test-token');
    }

    public function test_it_rejects_an_unsuccessful_google_verification(): void
    {
        config(['services.recaptcha.secret_key' => 'test-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        $this->assertFalse(app(RecaptchaVerifier::class)->verify('invalid-token'));
    }

    public function test_it_rejects_low_scores_and_non_login_actions(): void
    {
        config(['services.recaptcha.secret_key' => 'test-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::sequence()
                ->push(['success' => true, 'score' => 0.2, 'action' => 'login'])
                ->push(['success' => true, 'score' => 0.9, 'action' => 'register']),
        ]);

        $verifier = app(RecaptchaVerifier::class);

        $this->assertFalse($verifier->verify('low-score-token'));
        $this->assertFalse($verifier->verify('wrong-action-token'));
    }

    public function test_it_fails_closed_when_google_cannot_be_reached(): void
    {
        config(['services.recaptcha.secret_key' => 'test-secret']);
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => function () {
                throw new ConnectionException('Connection failed.');
            },
        ]);

        $this->assertFalse(app(RecaptchaVerifier::class)->verify('test-token'));
    }

    public function test_it_fails_closed_when_the_secret_is_not_configured(): void
    {
        config(['services.recaptcha.secret_key' => null]);

        $this->assertFalse(app(RecaptchaVerifier::class)->verify('test-token'));

        Http::assertNothingSent();
    }
}
