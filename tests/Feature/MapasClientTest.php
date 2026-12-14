<?php

namespace Tests\Feature;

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
}
