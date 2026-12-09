<?php

namespace App\Console\Commands;

use App\HomeAssistant\HomeAssistantClient;
use App\HomeAssistant\HomeAssistantException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
 * Lists what Home Assistant offers for the weather widgets, so the entity names for config.yaml
 * can be picked and the assumptions of App\HomeAssistant\HomeAssistantWeather can be checked
 * against real answers. It writes every raw answer to a file under storage/ and prints a short
 * table. It never prints the token.
 */
class InspectHomeAssistantWeatherCommand extends Command
{
    protected $signature = 'inspect-home-assistant-weather';

    protected $description = 'List the weather, warning, pollen, UV, rain, air quality, sun and moon entities of Home Assistant';

    /** @var array<int, string> */
    protected array $integrations = [
        'irm_kmi', 'met', 'open_meteo', 'openmeteo', 'buienradar', 'meteoalarm', 'accuweather', 'openweathermap',
        'pirateweather', 'waqi', 'airvisual', 'airvisual_pro', 'luchtmeetnet', 'google_air_quality', 'airly', 'nam',
        'sensor_community', 'moon', 'sun', 'season', 'pollen', 'pollenlevels', 'kleenex_pollenradar', 'uv_index',
        'openuv', 'tomorrowio', 'meteo_france', 'knmi',
    ];

    protected string $pattern = '/warn|waarschuw|alert|alarm|pollen|uv|rain|regen|radar|neersl|precip|buien|air|lucht|aqi|pm2|pm10|ozon|moon|maan|sun|zon|kmi|irm|meteo|weather|weer|wind|temperat/i';

    public function handle(HomeAssistantClient $client): int
    {
        $this->info('Asking Home Assistant for its configuration, services and states...');

        try {
            $inventory = $this->inventory($client);
        } catch (HomeAssistantException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $path = storage_path('app/home-assistant/weather-inventory-'.now()->format('Ymd-His').'.json');

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $config = $inventory['config'];

        $this->line("Home Assistant {$config['version']} at latitude {$config['latitude']}, longitude {$config['longitude']}, time zone {$config['time_zone']}, units ".json_encode($config['unit_system']));

        $this->table(
            ['Entity', 'Integration', 'State', 'Unit or class', 'Attributes'],
            collect($inventory['entities'])->map(fn (array $entity) => [
                $entity['entity_id'],
                $entity['integration'] ?? '',
                Str::limit((string) $entity['state'], 30),
                trim(($entity['attributes']['unit_of_measurement'] ?? '').' '.($entity['attributes']['device_class'] ?? '')),
                Str::limit(implode(', ', array_keys($entity['attributes'])), 90),
            ])->all(),
        );

        foreach ($inventory['forecasts'] as $entityId => $types) {
            foreach ($types as $type => $answer) {
                $items = $answer['service_response'][$entityId]['forecast'] ?? null;

                $this->line(is_array($items)
                    ? "{$entityId} {$type}: ".count($items).' items, keys '.implode(', ', array_keys($items[0] ?? []))
                    : "{$entityId} {$type}: ".Str::limit(json_encode($answer), 120));
            }
        }

        foreach ($inventory['service_calls'] as $name => $answer) {
            $this->line("{$name}: ".Str::limit(json_encode($answer), 200));
        }

        $this->comment('Found '.count($inventory['entities'])." relevant entities. The raw answers are in {$path}.");

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws HomeAssistantException
     */
    protected function inventory(HomeAssistantClient $client): array
    {
        $config = $client->get('/api/config');
        $services = $client->get('/api/services');
        $states = $client->get('/api/states');

        $integrationOf = $this->integrationsOfEntities($client);

        $entities = collect($states)
            ->filter(fn (array $state) => $this->isRelevant($state, $integrationOf))
            ->map(fn (array $state) => [...$state, 'integration' => $integrationOf[$state['entity_id']] ?? null])
            ->sortBy('entity_id')
            ->values()
            ->all();

        $forecasts = collect($entities)
            ->filter(fn (array $entity) => str_starts_with($entity['entity_id'], 'weather.'))
            ->mapWithKeys(fn (array $entity) => [$entity['entity_id'] => $this->forecasts($client, $entity)])
            ->all();

        return [
            'asked_at' => now()->toIso8601String(),
            'config' => collect($config)->only(['latitude', 'longitude', 'elevation', 'time_zone', 'unit_system', 'version', 'location_name', 'country', 'language'])->all(),
            'services' => collect($services)
                ->filter(fn (array $domain) => in_array($domain['domain'], ['weather', ...$this->integrations], true))
                ->values()
                ->all(),
            'entities' => $entities,
            'forecasts' => $forecasts,
            'service_calls' => $this->integrationServiceCalls($client, $services, collect($forecasts)->keys()->all()),
        ];
    }

    /**
     * The template endpoint knows which integration made an entity; the states do not.
     *
     * @return array<string, string>
     */
    protected function integrationsOfEntities(HomeAssistantClient $client): array
    {
        $names = collect($this->integrations)->map(fn (string $integration) => "'{$integration}'")->implode(', ');

        $template = "{% set ns = namespace(found={}) %}{% for name in [{$names}] %}{% for entity in integration_entities(name) %}{% set ns.found = dict(ns.found, **{entity: name}) %}{% endfor %}{% endfor %}{{ ns.found | tojson }}";

        try {
            $answer = $client->callTemplate($template);
        } catch (HomeAssistantException $exception) {
            $this->warn("Could not ask which integration made each entity: {$exception->getMessage()}");

            return [];
        }

        $found = json_decode((string) $answer, true);

        return is_array($found) ? $found : [];
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, string>  $integrationOf
     */
    protected function isRelevant(array $state, array $integrationOf): bool
    {
        $domain = Str::before($state['entity_id'], '.');

        if (in_array($domain, ['weather', 'sun'], true)) {
            return true;
        }

        if (isset($integrationOf[$state['entity_id']])) {
            return true;
        }

        if (! in_array($domain, ['sensor', 'binary_sensor', 'camera', 'image', 'event'], true)) {
            return false;
        }

        $deviceClass = $state['attributes']['device_class'] ?? '';

        if (in_array($deviceClass, ['aqi', 'pm25', 'pm10', 'pm1', 'ozone', 'nitrogen_dioxide', 'precipitation', 'precipitation_intensity', 'wind_speed', 'irradiance'], true)) {
            return true;
        }

        return preg_match($this->pattern, $state['entity_id'].' '.($state['attributes']['friendly_name'] ?? '')) === 1;
    }

    /**
     * @param  array<string, mixed>  $entity
     * @return array<string, mixed>
     */
    protected function forecasts(HomeAssistantClient $client, array $entity): array
    {
        $features = (int) ($entity['attributes']['supported_features'] ?? 0);

        return collect(['daily' => 1, 'hourly' => 2, 'twice_daily' => 4])
            ->filter(fn (int $bit) => ($features & $bit) === $bit)
            ->map(function (int $bit, string $type) use ($client, $entity) {
                try {
                    return $client->callService('weather', 'get_forecasts', ['entity_id' => $entity['entity_id'], 'type' => $type], returnResponse: true);
                } catch (HomeAssistantException $exception) {
                    return ['error' => $exception->getMessage()];
                }
            })
            ->all();
    }

    /**
     * Services of weather integrations that return data, such as a rain radar forecast, called
     * once for each weather entity.
     *
     * @param  array<int, array<string, mixed>>  $services
     * @param  array<int, string>  $weatherEntities
     * @return array<string, mixed>
     */
    protected function integrationServiceCalls(HomeAssistantClient $client, array $services, array $weatherEntities): array
    {
        $calls = [];

        foreach ($services as $domain) {
            if (! in_array($domain['domain'], $this->integrations, true)) {
                continue;
            }

            foreach ($domain['services'] as $service => $definition) {
                if (! isset($definition['response'])) {
                    continue;
                }

                foreach ($weatherEntities as $entityId) {
                    try {
                        $calls["{$domain['domain']}.{$service} {$entityId}"] = $client->callService($domain['domain'], $service, ['entity_id' => $entityId], returnResponse: true);
                    } catch (HomeAssistantException $exception) {
                        $calls["{$domain['domain']}.{$service} {$entityId}"] = ['error' => $exception->getMessage()];
                    }
                }
            }
        }

        return $calls;
    }
}
