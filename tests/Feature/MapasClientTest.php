<?php

namespace Tests\Feature;

use App\Enums\MapasOpportunityStatus;
use App\Enums\MapasRegistrationStatus;
use App\Services\MapasClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MapasClientTest extends TestCase
{
    public function test_selected_registrations_requests_selected_and_substitute_statuses(): void
    {
        config([
            'efomento.mapas_domain' => 'https://mapas.test',
            'efomento.mapas_token' => 'test-token',
        ]);

        $registrations = [
            ['id' => 123, 'createTimestamp' => '2026-12-01 10:00:00', 'sentTimestamp' => '2026-12-02 10:00:00'],
            ['id' => 456, 'createTimestamp' => '2026-12-03 10:00:00', 'sentTimestamp' => '2026-12-04 10:00:00'],
        ];

        Http::preventStrayRequests();
        Http::fake([
            'mapas.test/api/opportunity/findRegistrations*' => Http::response($registrations),
        ]);

        $result = $this->app->make(MapasClient::class)->selectedRegistrations(7784);

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && strtok($request->url(), '?') === 'https://mapas.test/api/opportunity/findRegistrations'
            && $request['@opportunity'] === 7784
            && $request['@select'] === 'id,createTimestamp,sentTimestamp'
            && $request['status'] === sprintf(
                'IN(%d,%d)',
                MapasRegistrationStatus::SELECIONADA->value,
                MapasRegistrationStatus::SUPLENTE->value,
            )
        );
        Http::assertSentCount(1);

        $this->assertInstanceOf(Collection::class, $result);
        $this->assertSame($registrations, $result->all());
    }

    public function test_monitoring_opportunities_requests_phases_with_the_configured_seal(): void
    {
        config([
            'efomento.mapas_domain' => 'https://mapas.test',
            'efomento.mapas_token' => 'test-token',
            'efomento.mapas_monitoring_seal' => 39,
        ]);

        $opportunities = [['id' => 7784, 'name' => 'Fase de monitoramento', 'status' => MapasOpportunityStatus::FASE->value]];

        Http::preventStrayRequests();
        Http::fake([
            'mapas.test/api/opportunity/find*' => Http::response($opportunities),
        ]);

        $result = $this->app->make(MapasClient::class)->monitoringOpportunities();

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && strtok($request->url(), '?') === 'https://mapas.test/api/opportunity/find'
            && $request['@select'] === 'id,name,singleUrl,status'
            && $request['@seals'] === 39
            && $request['@permissions'] === 'view'
            && $request['status'] === sprintf('EQ(%d)', MapasOpportunityStatus::FASE->value)
        );
        Http::assertSentCount(1);

        $this->assertInstanceOf(Collection::class, $result);
        $this->assertSame($opportunities, $result->all());
    }

    public function test_monitoring_opportunities_without_a_seal_does_not_make_a_request(): void
    {
        config(['efomento.mapas_monitoring_seal' => null]);
        Http::preventStrayRequests();
        Http::fake();

        $result = $this->app->make(MapasClient::class)->monitoringOpportunities();

        $this->assertInstanceOf(Collection::class, $result);
        $this->assertTrue($result->isEmpty());
        Http::assertNothingSent();
    }

    public function test_monitoring_registrations_requests_pending_registrations(): void
    {
        config([
            'efomento.mapas_domain' => 'https://mapas.test',
            'efomento.mapas_token' => 'test-token',
        ]);

        $registrations = [['id' => 123, 'number' => 'on-123']];

        Http::preventStrayRequests();
        Http::fake([
            'mapas.test/api/opportunity/findRegistrations*' => Http::response($registrations),
        ]);

        $result = $this->app->make(MapasClient::class)->monitoringRegistrations(7784);

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && strtok($request->url(), '?') === 'https://mapas.test/api/opportunity/findRegistrations'
            && $request['@opportunity'] === 7784
            && $request['@select'] === 'id,number,createTimestamp,sentTimestamp'
            && $request['status'] === sprintf('EQ(%d)', MapasRegistrationStatus::PENDENTE->value)
        );
        Http::assertSentCount(1);

        $this->assertInstanceOf(Collection::class, $result);
        $this->assertSame($registrations, $result->all());
    }
}
