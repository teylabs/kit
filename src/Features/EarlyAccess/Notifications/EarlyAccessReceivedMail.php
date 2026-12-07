<?php

namespace Tey\Kit\Features\EarlyAccess\Notifications;

use Illuminate\Notifications\Notification;
use Tey\Kit\Features\EarlyAccess\EarlyAccessFields;
use Tey\Kit\Features\EarlyAccess\Models\EarlyAccessRequest;
use Tey\Kit\Mail\FluentMailMessage;

/** To each operator: someone asked for early access, with every answer they gave, so a reply can go out the same day. */
class EarlyAccessReceivedMail extends Notification
{
    public function __construct(public readonly EarlyAccessRequest $request) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): FluentMailMessage
    {
        $r = $this->request;
        $facts = ['Name' => $r->name, 'Email' => $r->email];
        $answers = (array) $r->answers;
        foreach (EarlyAccessFields::extra() as $field) {
            $facts[$field['label']] = $answers[$field['key']] ?? 'Not given';
            unset($answers[$field['key']]);
        }
        // Answers to a field the app no longer asks (a legacy row's company, say) still show, under their key.
        foreach ($answers as $key => $value) {
            $facts[ucfirst(str_replace('_', ' ', (string) $key))] = (string) $value;
        }
        $facts['Updates'] = $r->wants_updates ? 'Asked for updates (confirmed by email before they join the list)' : 'Didn\'t ask for updates';
        $facts['Security check'] = $r->verified ? 'Passed' : 'Not confirmed (the check couldn\'t vouch for it)';
        if ($r->source !== null) {
            $facts['Page'] = (string) $r->source;
        }

        return (new FluentMailMessage)
            ->subject('Early access: '.$r->name)
            ->preheader($r->name.' asked for early access to '.config('app.name').'.')
            ->paragraph($r->name.' asked for early access to '.config('app.name').'.')
            ->facts($facts);
    }
}
