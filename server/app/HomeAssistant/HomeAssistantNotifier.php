<?php

namespace App\HomeAssistant;

/*
 * Sends a notification through a notify service of Home Assistant, such as the one of the
 * companion app on a phone (`notify.mobile_app_<phone>`). Those services take a `title` and a
 * `message` and answer with an empty list. The service comes from `notifications.service` in
 * config.yaml; without it nothing is sent.
 */
class HomeAssistantNotifier
{
    public function __construct(protected HomeAssistantClient $client) {}

    public function isConfigured(): bool
    {
        return filled(config('frame.notifications.service'));
    }

    /** @throws HomeAssistantException */
    public function send(string $title, string $message, ?string $service = null): void
    {
        $service ??= config('frame.notifications.service');

        if (blank($service)) {
            throw HomeAssistantException::missingKey('notifications.service', 'no notification is sent');
        }

        [$domain, $name] = explode('.', $service, 2);

        $this->client->callService($domain, $name, ['title' => $title, 'message' => $message]);
    }
}
