<?php

namespace Tests\Unit\Library;

use EA_Controller;
use ReflectionClass;
use ReflectionProperty;
use Tests\TestCase;
use Webhooks_client;

require_once BASEPATH . 'core/Controller.php';
require_once APPPATH . 'core/EA_Controller.php';

class WebhooksClientTest extends TestCase
{
    private function clientWithStubModels(): Webhooks_client
    {
        require_once APPPATH . 'libraries/Webhooks_client.php';

        $client = (new ReflectionClass(Webhooks_client::class))->newInstanceWithoutConstructor();

        $customers_model = new class {
            public function find(int $id): array
            {
                return [
                    'id' => $id,
                    'first_name' => 'John',
                    'last_name' => 'Doe',
                    'phone_number' => '+5491100000001',
                ];
            }

            public function api_encode(array &$record): void
            {
                $record = ['id' => (int) $record['id'], 'phone' => $record['phone_number']];
            }
        };

        $providers_model = new class {
            public function find(int $id): array
            {
                return [
                    'id' => $id,
                    'first_name' => 'Jane',
                    'last_name' => 'Roe',
                    'phone_number' => '+5491100000002',
                ];
            }

            public function api_encode(array &$record): void
            {
                $record = ['id' => (int) $record['id'], 'phone' => $record['phone_number']];
            }
        };

        $services_model = new class {
            public function find(int $id): array
            {
                return ['id' => $id, 'name' => 'Haircut', 'duration' => '30'];
            }

            public function api_encode(array &$record): void
            {
                $record = ['id' => (int) $record['id'], 'name' => $record['name']];
            }
        };

        $ci = new class extends EA_Controller {
            public object $customers_model;
            public object $providers_model;
            public object $services_model;

            public function __construct()
            {
                // Skip the heavy EA_Controller constructor.
            }
        };

        $ci->customers_model = $customers_model;
        $ci->providers_model = $providers_model;
        $ci->services_model = $services_model;

        $property = new ReflectionProperty(Webhooks_client::class, 'CI');

        if (PHP_VERSION_ID < 80500) {
            $property->setAccessible(true);
        }

        $property->setValue($client, $ci);

        return $client;
    }

    public function testEnrichAppointmentPayloadWithDatabaseFields()
    {
        $appointment = [
            'id' => '1',
            'start_datetime' => '2026-01-01 17:00:00',
            'id_users_customer' => '10',
            'id_users_provider' => '20',
            'id_services' => '30',
        ];

        $payload = $this->clientWithStubModels()->enrich_appointment_payload($appointment);

        $this->assertSame('1', $payload['id']);
        $this->assertSame('2026-01-01 17:00:00', $payload['start_datetime']);
        $this->assertSame(10, $payload['customer']['id']);
        $this->assertSame('+5491100000001', $payload['customer']['phone']);
        $this->assertSame(20, $payload['provider']['id']);
        $this->assertSame('+5491100000002', $payload['provider']['phone']);
        $this->assertSame(30, $payload['service']['id']);
        $this->assertSame('Haircut', $payload['service']['name']);
    }

    public function testEnrichAppointmentPayloadWithApiFields()
    {
        $appointment = [
            'id' => 1,
            'start' => '2026-01-01 17:00:00',
            'customerId' => '10',
            'providerId' => '20',
            'serviceId' => '30',
        ];

        $payload = $this->clientWithStubModels()->enrich_appointment_payload($appointment);

        $this->assertSame(1, $payload['id']);
        $this->assertSame('+5491100000001', $payload['customer']['phone']);
        $this->assertSame('+5491100000002', $payload['provider']['phone']);
        $this->assertSame('Haircut', $payload['service']['name']);
    }

    public function testEnrichAppointmentPayloadWithMixedFields()
    {
        $appointment = [
            'id' => 1,
            'customerId' => '10',
            'id_users_provider' => '20',
            'id_services' => '30',
        ];

        $payload = $this->clientWithStubModels()->enrich_appointment_payload($appointment);

        $this->assertSame('+5491100000001', $payload['customer']['phone']);
        $this->assertSame('+5491100000002', $payload['provider']['phone']);
        $this->assertSame('Haircut', $payload['service']['name']);
    }

    public function testEnrichAppointmentPayloadWithoutRelationsIsReturnedUnchanged()
    {
        $appointment = ['id' => 1, 'start_datetime' => '2026-01-01 17:00:00'];

        $payload = $this->clientWithStubModels()->enrich_appointment_payload($appointment);

        $this->assertSame($appointment, $payload);
        $this->assertArrayNotHasKey('customer', $payload);
        $this->assertArrayNotHasKey('provider', $payload);
        $this->assertArrayNotHasKey('service', $payload);
    }
}
