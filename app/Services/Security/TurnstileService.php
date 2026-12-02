<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileService
{
    public function __construct(
        private readonly string $secret,
        private readonly string $endpoint = 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ) {}

    public function verify(string $token, ?string $ip = null, ?string $expectedAction = null, array $expectedHostnames = []): bool
    {
        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post($this->endpoint, [
                    'secret' => $this->secret,
                    'response' => $token,
                    'remoteip' => $ip,
                ]);

            if ($response->failed()) {
                Log::error('Cloudflare Turnstile verifikacija nije uspela (HTTP greška).', [
                    'status' => $response->status(),
                ]);

                return false;
            }

            $result = $response->json();

            if (! ($result['success'] ?? false)) {
                return false;
            }

            if ($expectedAction !== null && ($result['action'] ?? null) !== $expectedAction) {
                return false;
            }

            if ($expectedHostnames !== [] && ! $this->hostnameIsAllowed($result['hostname'] ?? null, $expectedHostnames)) {
                Log::warning('Cloudflare Turnstile hostname nije dozvoljen.', [
                    'hostname' => $result['hostname'] ?? null,
                    'allowed' => $expectedHostnames,
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::error('Cloudflare Turnstile verifikacija nije uspela (izuzetak).', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Root domen dozvoljava i sve njegove poddomene, isto kao Cloudflare
     * hostname management. Lookalike domeni (npr. evil-ebiblioteka.rs) ne
     * prolaze jer se traži granica tačke.
     *
     * @param  array<int, string>  $allowedHostnames
     */
    private function hostnameIsAllowed(?string $hostname, array $allowedHostnames): bool
    {
        if ($hostname === null) {
            return false;
        }

        $hostname = strtolower(rtrim($hostname, '.'));

        foreach ($allowedHostnames as $allowedHostname) {
            $allowedHostname = strtolower(trim($allowedHostname));
            $allowedHostname = trim($allowedHostname, '.');

            if ($allowedHostname === '') {
                continue;
            }

            if ($hostname === $allowedHostname || str_ends_with($hostname, '.'.$allowedHostname)) {
                return true;
            }
        }

        return false;
    }
}
