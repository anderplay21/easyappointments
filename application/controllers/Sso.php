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
 * Single sign-on controller.
 *
 * Signs a user in from a signed, single use token issued by a trusted external application, and redirects to one of a
 * fixed list of backend pages. It is disabled (404) unless the SSO_SECRET is configured.
 *
 * @package Controllers
 */
class Sso extends EA_Controller
{
    /**
     * Destination parameter => page. Anything else goes to the calendar.
     */
    private const DESTINATIONS = [
        'services' => 'services',
        'providers' => 'providers',
    ];

    /**
     * Sso constructor.
     */
    public function __construct()
    {
        parent::__construct();

        $this->load->library('accounts');
        $this->load->library('sso_token');
    }

    /**
     * Validate the token, start a session and redirect.
     */
    public function index(): void
    {
        method('get');

        $secret = $this->sso_token->secret();

        if ($secret === '') {
            abort(404, 'Not Found');
        }

        $payload = $this->sso_token->verify((string) request('token'), $secret);

        if (empty($payload) || !$this->consume_nonce($payload['n'], $payload['exp'])) {
            log_message('info', 'Rejected SSO token from IP: ' . $this->input->ip_address());

            redirect('login');

            return;
        }

        $user_data = $this->accounts->get_session_data($payload['u']);

        if (empty($user_data)) {
            log_message('error', 'SSO token for an unknown username: ' . $payload['u']);

            redirect('login');

            return;
        }

        $this->session->sess_regenerate(true); // Regenerate session ID and delete old session

        session($user_data);

        log_message('info', 'Successful SSO login for user: ' . $payload['u'] . ' from IP: ' . $this->input->ip_address());

        redirect(self::DESTINATIONS[(string) request('destino')] ?? 'calendar');
    }

    /**
     * Mark the token nonce as used, so that the token cannot be replayed.
     *
     * @param string $nonce Token nonce.
     * @param int $expires_at Unix time when the token expires.
     *
     * @return bool Returns FALSE if the nonce was already used (or the cache is not available).
     */
    private function consume_nonce(string $nonce, int $expires_at): bool
    {
        $this->load->driver('cache', ['adapter' => 'file']);

        if (!isset($this->cache) || !is_object($this->cache)) {
            return false;
        }

        $key = 'sso_nonce_' . hash('sha256', $nonce);

        if ($this->cache->get($key) !== false) {
            return false;
        }

        $this->cache->save($key, 1, max(1, $expires_at - time()) + 5);

        return true;
    }
}
