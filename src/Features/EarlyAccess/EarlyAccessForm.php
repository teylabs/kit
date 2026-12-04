<?php

namespace Tey\Kit\Features\EarlyAccess;

/**
 * The props the kit's EarlyAccessForm component takes (`<EarlyAccessForm :form="earlyAccess" />`), for the public page that places it:
 * `'earlyAccess' => EarlyAccessForm::props()` from its view model or controller.
 */
final class EarlyAccessForm
{
    /** The session flag the controller sets once a request is taken, so the page shows the thanks in place of the form. */
    public const SENT = 'kit_early_access_sent';

    /** The POST's path as registered, under any `kit.routes.early-access` prefix and name prefix. */
    public static function action(): string
    {
        $name = (string) config('kit.routes.early-access.name', '').'kit.early-access.store';

        return route($name, absolute: false);
    }

    /** @return array{action: string, fields: list<array<string, mixed>>, siteKey: string, turnstileAction: string, updates: array{label: string, description: ?string}, submit: string, thanks: array{heading: string, body: string}, sent: bool} */
    public static function props(): array
    {
        $config = (array) config('kit.early_access', []);
        $app = (string) config('app.name');
        $fields = [
            ['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'required' => true, 'options' => [], 'max' => 120, 'placeholder' => null, 'autocomplete' => 'name'],
            ['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'options' => [], 'max' => 255, 'placeholder' => null, 'autocomplete' => 'email'],
        ];
        foreach (EarlyAccessFields::extra() as $field) {
            unset($field['message']);
            $fields[] = $field;
        }

        return [
            'action' => self::action(),
            'fields' => $fields,
            'siteKey' => (string) ($config['site_key'] ?? ''),
            'turnstileAction' => (string) ($config['turnstile_action'] ?? 'notify-subscribe'),
            'updates' => ['label' => str_replace(':app', $app, (string) ($config['updates']['label'] ?? 'Send me occasional updates about :app by email.')),
                'description' => isset($config['updates']['description']) ? str_replace(':app', $app, (string) $config['updates']['description']) : null],
            'submit' => (string) ($config['submit'] ?? 'Request early access'),
            'thanks' => ['heading' => (string) ($config['thanks']['heading'] ?? 'Thanks, you\'re on the list.'), 'body' => (string) ($config['thanks']['body'] ?? '')],
            'sent' => session(self::SENT) === true,
        ];
    }
}
