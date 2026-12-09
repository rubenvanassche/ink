<?php

namespace App\Console\Commands;

use App\HomeAssistant\HomeAssistantClient;
use App\HomeAssistant\HomeAssistantException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
 * Lists what Home Assistant offers for the Boodschappen and Afval widgets and for the
 * notifications: the to-do lists with their items, the garbage calendars and sensors with
 * their next collections, and the notify services. It writes every raw answer to a file under
 * storage/ and prints a short summary. It only reads: it never calls a service that changes
 * something or reaches a person, and it never prints the token. The items of a list are only
 * counted, unless `-v` is given.
 */
class InspectHomeAssistantHouseholdCommand extends Command
{
    protected $signature = 'inspect-home-assistant-household';

    protected $description = 'List the to-do lists, the garbage collection entities and the notify services of Home Assistant';

    /** @var array<int, string> */
    protected array $integrations = [
        'bring', 'shopping_list', 'local_todo', 'todoist', 'caldav', 'google_tasks', 'picnic', 'ourgroceries',
        'afvalbeheer', 'recycleapp', 'recycle_app', 'afvalwijzer', 'waste_collection_schedule', 'garbage_collection',
        'ical', 'local_calendar', 'mobile_app',
    ];

    protected string $garbagePattern = '/afval|recycl|pmd|papier|karton|gft|restafval|glas|garbage|waste|trash|container|ophaling|vuilnis/i';

    public function handle(HomeAssistantClient $client): int
    {
        $this->info('Asking Home Assistant for its services, states, lists and garbage collections...');

        try {
            $inventory = $this->inventory($client);
        } catch (HomeAssistantException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $path = storage_path('app/home-assistant/household-inventory-'.now()->format('Ymd-His').'.json');

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->line("Home Assistant {$inventory['version']}");

        $this->listTodoLists($inventory);
        $this->listGarbage($inventory);
        $this->listNotifyServices($inventory);

        $this->comment("The raw answers are in {$path}.");

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $inventory */
    protected function listTodoLists(array $inventory): void
    {
        $this->newLine();
        $this->info('To-do lists (todo.*), for boodschappen.entity:');

        $this->table(
            ['Entity', 'Integration', 'Name', 'State', 'Open items', 'Completed items'],
            collect($inventory['todo_lists'])->map(fn (array $list) => [
                $list['entity_id'],
                $list['integration'] ?? '',
                $list['attributes']['friendly_name'] ?? '',
                $list['state'],
                $this->countItems($list['items'], 'needs_action'),
                $this->countItems($list['items'], 'completed'),
            ])->all(),
        );

        if (! $this->output->isVerbose()) {
            return;
        }

        foreach ($inventory['todo_lists'] as $list) {
            foreach ($list['items'] as $item) {
                $this->line("{$list['entity_id']}: [{$item['status']}] {$item['summary']}".(filled($item['description'] ?? null) ? " ({$item['description']})" : ''));
            }
        }
    }

    /** @param array<int, array<string, mixed>>|array{error: string} $items */
    protected function countItems(array $items, string $status): string
    {
        if (isset($items['error'])) {
            return Str::limit($items['error'], 40);
        }

        return (string) collect($items)->where('status', $status)->count();
    }

    /** @param array<string, mixed> $inventory */
    protected function listGarbage(array $inventory): void
    {
        $this->newLine();
        $this->info('Garbage collection entities, for afval:');

        $this->table(
            ['Entity', 'Integration', 'State', 'Attributes'],
            collect($inventory['garbage_entities'])->map(fn (array $entity) => [
                $entity['entity_id'],
                $entity['integration'] ?? '',
                Str::limit((string) $entity['state'], 40),
                Str::limit(collect($entity['attributes'])->map(fn (mixed $value, string $key) => "{$key}: ".(is_scalar($value) ? $value : json_encode($value)))->implode(', '), 120),
            ])->all(),
        );

        foreach ($inventory['garbage_events'] as $entityId => $answer) {
            $events = $answer['service_response'][$entityId]['events'] ?? null;

            if (! is_array($events)) {
                $this->line("{$entityId}: ".Str::limit(json_encode($answer), 200));

                continue;
            }

            $this->line("{$entityId}: ".count($events).' events in the next 21 days'.($events === [] ? '' : ', keys '.implode(', ', array_keys($events[0]))));

            foreach ($events as $event) {
                $this->line("  {$event['start']} to {$event['end']}: {$event['summary']}");
            }
        }
    }

    /** @param array<string, mixed> $inventory */
    protected function listNotifyServices(array $inventory): void
    {
        $this->newLine();
        $this->info('Notify services, for notifications.service (nothing was sent):');

        foreach ($inventory['notify_services'] as $service) {
            $this->line("  notify.{$service}");
        }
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
        $states = collect($client->get('/api/states'));

        $integrationOf = $this->integrationsOfEntities($client);

        $withIntegration = fn (array $state) => [...$state, 'integration' => $integrationOf[$state['entity_id']] ?? null];

        $todoLists = $states
            ->filter(fn (array $state) => str_starts_with($state['entity_id'], 'todo.'))
            ->map($withIntegration)
            ->map(fn (array $list) => [...$list, 'items' => $this->todoItems($client, $list['entity_id'])])
            ->sortBy('entity_id')
            ->values()
            ->all();

        $garbage = $states
            ->filter(fn (array $state) => $this->isGarbage($state, $integrationOf))
            ->map($withIntegration)
            ->sortBy('entity_id')
            ->values()
            ->all();

        $garbageEvents = collect($garbage)
            ->filter(fn (array $entity) => str_starts_with($entity['entity_id'], 'calendar.'))
            ->mapWithKeys(fn (array $entity) => [$entity['entity_id'] => $this->calendarEvents($client, $entity['entity_id'])])
            ->all();

        return [
            'asked_at' => now()->toIso8601String(),
            'version' => $config['version'] ?? null,
            'services' => collect($services)
                ->filter(fn (array $domain) => in_array($domain['domain'], ['todo', 'notify', 'calendar', ...$this->integrations], true))
                ->values()
                ->all(),
            'notify_services' => array_keys(collect($services)->firstWhere('domain', 'notify')['services'] ?? []),
            'todo_lists' => $todoLists,
            'garbage_entities' => $garbage,
            'garbage_events' => $garbageEvents,
        ];
    }

    /** @return array<int, array<string, mixed>>|array{error: string} */
    protected function todoItems(HomeAssistantClient $client, string $entityId): array
    {
        try {
            $answer = $client->callService('todo', 'get_items', ['entity_id' => $entityId, 'status' => ['needs_action', 'completed']], returnResponse: true);
        } catch (HomeAssistantException $exception) {
            return ['error' => $exception->getMessage()];
        }

        return $answer['service_response'][$entityId]['items'] ?? ['error' => 'no items in the answer: '.Str::limit(json_encode($answer), 200)];
    }

    /** @return array<string, mixed> */
    protected function calendarEvents(HomeAssistantClient $client, string $entityId): array
    {
        try {
            return $client->callService('calendar', 'get_events', ['entity_id' => $entityId, 'duration' => ['days' => 21]], returnResponse: true);
        } catch (HomeAssistantException $exception) {
            return ['error' => $exception->getMessage()];
        }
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

        $found = json_decode($answer, true);

        return is_array($found) ? $found : [];
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, string>  $integrationOf
     */
    protected function isGarbage(array $state, array $integrationOf): bool
    {
        $domain = Str::before($state['entity_id'], '.');

        if (! in_array($domain, ['calendar', 'sensor'], true)) {
            return false;
        }

        if (in_array($integrationOf[$state['entity_id']] ?? null, ['afvalbeheer', 'recycleapp', 'recycle_app', 'afvalwijzer', 'waste_collection_schedule', 'garbage_collection'], true)) {
            return true;
        }

        return preg_match($this->garbagePattern, $state['entity_id'].' '.($state['attributes']['friendly_name'] ?? '')) === 1;
    }
}
