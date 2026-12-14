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

    /** The session flag for whether the person ticked the updates box, so a thanks page can say a confirmation email is on its way. */
    public const UPDATES = 'kit_early_access_updates';

    /** The POST's path as registered, under any `kit.routes.early-access` prefix and name prefix. */
    public static function action(): string
    {
        $name = (string) config('kit.routes.early-access.name', '').'kit.early-access.store';

        return route($name, absolute: false);
    }

    /** @return array{action: string, fields: list<array{key: string, label: string, type: 'text'|'email'|'textarea'|'select'|'phone', required: bool, options: list<array{value: string, label: string}>, max: int, placeholder: string|null, autocomplete: string|null}>, siteKey: string, turnstileAction: string, updates: array{label: string, description: ?string}, submit: string, thanks: array{heading: string, body: string}, sent: bool} */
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

    /** props() as a typed value, for a ViewModel prop whose generated type the EarlyAccessForm component takes. */
    public static function view(): EarlyAccessFormView
    {
        $props = self::props();
        $props['fields'] = array_map(fn (array $field): EarlyAccessFieldData => new EarlyAccessFieldData(...$field), $props['fields']);

        return new EarlyAccessFormView(...$props);
    }

    /**
     * For an app's own thanks page (`kit.early_access.thanks_url`): the configured wording, whether a request was just sent (false when the page is
     * reached directly) and whether the updates box was ticked.
     *
     * @return array{heading: string, body: string, sent: bool, updates: bool}
     */
    public static function thanks(): array
    {
        $thanks = (array) config('kit.early_access.thanks', []);

        return ['heading' => (string) ($thanks['heading'] ?? 'Thanks, you\'re on the list.'), 'body' => (string) ($thanks['body'] ?? ''),
            'sent' => session(self::SENT) === true, 'updates' => session(self::UPDATES) === true];
    }
}
