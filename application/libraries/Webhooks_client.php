<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Open Source Web Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) 2013 - 2020, Alex Tselegidis
 * @license     http://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        http://easyappointments.org
 * @since       v1.4.0
 * ---------------------------------------------------------------------------- */

use GuzzleHttp\Client;

/**
 * Webhooks client library.
 *
 * Handles the webhook HTTP related functionality.
 *
 * @package Libraries
 */
class Webhooks_client
{
    /**
     * @var EA_Controller|CI_Controller
     */
    protected EA_Controller|CI_Controller $CI;

    /**
     * Webhook client constructor.
     */
    public function __construct()
    {
        $this->CI = &get_instance();

        $this->CI->load->model('providers_model');
        $this->CI->load->model('secretaries_model');
        $this->CI->load->model('customers_model');
        $this->CI->load->model('admins_model');
        $this->CI->load->model('appointments_model');
        $this->CI->load->model('services_model');
        $this->CI->load->model('settings_model');
        $this->CI->load->model('webhooks_model');
    }

    /**
     * Trigger the registered webhooks for the provided action.
     *
     * @param string $action Webhook action.
     * @param array $payload Payload data.
     *
     * @return void|null
     */
    public function trigger(string $action, array $payload)
    {
        $webhooks = $this->CI->webhooks_model->get();

        foreach ($webhooks as $webhook) {
            $actions = array_filter(array_map('trim', explode(',', (string) $webhook['actions'])));

            if (in_array($action, $actions, true)) {
                $this->call($webhook, $action, $payload);
            }
        }
    }

    /**
     * Trigger the registered webhooks for the provided appointment action, with the payload enriched with the
     * related customer, provider and service records, so that the consumers (e.g. WhatsApp integrations) receive
     * the phone numbers and other details without additional API requests.
     *
     * @param string $action Webhook action.
     * @param array $appointment Appointment data (a complete record, or a record that contains the related IDs).
     *
     * @return void|null
     */
    public function trigger_appointment(string $action, array $appointment)
    {
        try {
            $payload = $this->enrich_appointment_payload($appointment);
        } catch (Throwable $e) {
            log_message(
                'error',
                'Webhooks Client - Could not enrich the appointment webhook payload (' .
                    ($appointment['id'] ?? null) .
                    ') : ' .
                    $e->getMessage(),
            );

            // Fall back to the plain appointment data, so that the existing consumers keep working.
            $payload = $appointment;
        }

        $this->trigger($action, $payload);
    }

    /**
     * Enrich the provided appointment payload with the related customer, provider and service records.
     *
     * @param array $appointment Appointment data (a complete record, or a record that contains the related IDs).
     *
     * @return array Returns the enriched payload.
     */
    public function enrich_appointment_payload(array $appointment): array
    {
        $customer_id = $appointment['id_users_customer'] ?? ($appointment['customerId'] ?? null);
        $provider_id = $appointment['id_users_provider'] ?? ($appointment['providerId'] ?? null);
        $service_id = $appointment['id_services'] ?? ($appointment['serviceId'] ?? null);

        if (empty($customer_id) && empty($provider_id) && empty($service_id)) {
            return $appointment;
        }

        $payload = $appointment;

        if (!empty($customer_id)) {
            $payload['customer'] = $this->CI->customers_model->find((int) $customer_id);

            $this->CI->customers_model->api_encode($payload['customer']);
        }

        if (!empty($provider_id)) {
            $payload['provider'] = $this->CI->providers_model->find((int) $provider_id);

            $this->CI->providers_model->api_encode($payload['provider']);
        }

        if (!empty($service_id)) {
            $payload['service'] = $this->CI->services_model->find((int) $service_id);

            $this->CI->services_model->api_encode($payload['service']);
        }

        return $payload;
    }

    /**
     * Call the provided webhook.
     *
     * @param array $webhook
     * @param string $action
     * @param array $payload
     */
    private function call(array $webhook, string $action, array $payload): void
    {
        try {
            $client = new Client();

            $headers = [];

            if (!empty($webhook['secret_header']) && !empty($webhook['secret_token'])) {
                $headers[$webhook['secret_header']] = $webhook['secret_token'];
            }

            $response = $client->post($webhook['url'], [
                'verify' => $webhook['is_ssl_verified'],
                'headers' => $headers,
                'json' => [
                    'action' => $action,
                    'payload' => $payload,
                ],
            ]);

            // echo $response->getBody()->getContents(); // Use this for quick debugging
        } catch (Throwable $e) {
            log_message(
                'error',
                'Webhooks Client - The webhook (' .
                    ($webhook['id'] ?? null) .
                    ') request received an unexpected exception: ' .
                    $e->getMessage(),
            );
            log_message('error', $e->getTraceAsString());
        }
    }
}
