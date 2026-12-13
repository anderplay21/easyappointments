<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Online Appointment Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) Alex Tselegidis
 * @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        https://easyappointments.org
 * @since       v1.6.1
 * ---------------------------------------------------------------------------- */

/**
 * Sso_token library.
 *
 * Verifies the signed, short-lived tokens that an external application (the barbershop panel) issues to sign a user in
 * without asking for the password.
 *
 * Format: base64url(json{u: username, exp: unix time, n: nonce}) . hex(HMAC-SHA256(secret, base64url(json)))
 *
 * @package Libraries
 */
class Sso_token
{
    /**
     * Get the shared secret (the SSO_SECRET environment variable written to config.php by the Docker entrypoint).
     *
     * @return string Returns the secret or an empty string when the SSO is not configured.
     */
    public function secret(): string
    {
        if (defined('Config::SSO_SECRET')) {
            return (string) constant('Config::SSO_SECRET');
        }

        return (string) (getenv('SSO_SECRET') ?: '');
    }

    /**
     * Verify the signature and the expiration of a token.
     *
     * @param string $token Token received from the external application.
     * @param string $secret Shared secret (must not be empty).
     * @param int|null $now Current unix time (for testing purposes).
     *
     * @return array|null Returns the payload (u, exp, n) or NULL if the token is invalid or has expired.
     */
    public function verify(string $token, string $secret, ?int $now = null): ?array
    {
        if ($secret === '' || substr_count($token, '.') !== 1) {
            return null;
        }

        [$encoded_payload, $signature] = explode('.', $token);

        $expected_signature = hash_hmac('sha256', $encoded_payload, $secret);

        if (!hash_equals($expected_signature, $signature)) {
            return null;
        }

        $json = base64_decode(strtr($encoded_payload, '-_', '+/'), true);

        $payload = $json === false ? null : json_decode($json, true);

        if (
            !is_array($payload) ||
            !is_string($payload['u'] ?? null) ||
            $payload['u'] === '' ||
            !is_string($payload['n'] ?? null) ||
            $payload['n'] === '' ||
            !is_int($payload['exp'] ?? null)
        ) {
            return null;
        }

        if ($payload['exp'] < ($now ?? time())) {
            return null;
        }

        return $payload;
    }

    /**
     * Create a token (the external application normally does this, it is used here for the tests).
     *
     * @param string $secret Shared secret.
     * @param string $username Username to sign in.
     * @param int $expires_at Unix time when the token expires.
     * @param string $nonce Single use identifier.
     *
     * @return string Returns the token.
     */
    public function create(string $secret, string $username, int $expires_at, string $nonce): string
    {
        $encoded_payload = rtrim(
            strtr(base64_encode(json_encode(['u' => $username, 'exp' => $expires_at, 'n' => $nonce])), '+/', '-_'),
            '=',
        );

        return $encoded_payload . '.' . hash_hmac('sha256', $encoded_payload, $secret);
    }
}
