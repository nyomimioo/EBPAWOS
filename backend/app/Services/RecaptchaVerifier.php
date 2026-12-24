<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RecaptchaVerifier
{
    public function verify(string $token): bool
    {
        $secretKey = config('services.recaptcha.secret_key');
        $minimumScore = config('services.recaptcha.minimum_score', 0.5);

        if (! is_string($secretKey) || trim($secretKey) === '') {
            Log::error('reCAPTCHA secret key is not configured.');

            return false;
        }

        if (
            ! is_numeric($minimumScore)
            || (float) $minimumScore < 0
            || (float) $minimumScore > 1
        ) {
            Log::error('reCAPTCHA minimum score must be a number between 0 and 1.');

            return false;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => $secretKey,
                    'response' => $token,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Could not reach the reCAPTCHA verification service.', [
                'exception' => $exception::class,
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('The reCAPTCHA verification service returned an unsuccessful status.', [
                'status' => $response->status(),
            ]);

            return false;
        }

        $success = $response->json('success');

        if (! is_bool($success)) {
            Log::warning('The reCAPTCHA verification service returned an invalid response.');

            return false;
        }

        if (! $success) {
            return false;
        }

        $action = $response->json('action');
        $score = $response->json('score');

        if (! is_string($action) || ! is_numeric($score)) {
            Log::warning('The reCAPTCHA verification service returned an invalid v3 response.');

            return false;
        }

        return $action === 'login' && (float) $score >= (float) $minimumScore;
    }
}
