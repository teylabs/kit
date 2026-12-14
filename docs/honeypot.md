# Honeypot

A bot trap for public forms that have no session: a booking request, an RSVP, a contact form, a sign-up. It catches the bots that fill every field or post within a moment of loading the page, and answers them as if they had succeeded. It needs no third party and nothing in the session. For a stronger check, add [Turnstile](turnstile.md) beside it.

## The page

The server builds the trap's field and passes it as a prop. `Honeypot::field()` holds the time the page was built, encrypted with the app key:

```php
use Tey\Kit\Honeypot\Honeypot;

return Inertia::render('Contact/Show', ['honeypot' => Honeypot::field()]);
```

Put `<Honeypot>` (from `@kit/ui`) anywhere inside the form:

```vue
<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Field, FormActions, Honeypot, Textarea } from '@kit/ui';

defineProps<{ honeypot: Tey.Kit.Honeypot.HoneypotField }>();
</script>
<template>
    <Form action="/contact" method="post">
        <Field id="message" name="message" label="Message"><Textarea id="message" name="message" /></Field>
        <Honeypot :field="honeypot" />
        <FormActions submit-label="Send" />
    </Form>
</template>
```

It renders two inputs that post by name:

- **The trap** (`website`) is a text field that people never see or reach. It is visually hidden, `aria-hidden`, out of the tab order (`tabindex="-1"`), with browser and password-manager autofill turned off. A person leaves it empty; a bot that fills every field fills it.
- **The start time** (`form_started`) is a hidden field holding the encrypted time from `Honeypot::field()`.

With `useForm()` instead of `<Form>`, put both in the form's data and bind the trap:

```ts
const form = useForm({ message: '', website: '', form_started: props.honeypot.started });
// The page's next render after an error carries the start time to send again with.
watch(() => props.honeypot.started, (started) => (form.form_started = started));
```

```vue
<Honeypot v-model="form.website" :field="honeypot" />
```

## The server

A caught bot is told nothing: it gets the form's usual success, and nothing is kept or sent. Ask `Honeypot::caught()` in the controller, after validation:

```php
public function store(ContactRequest $request)
{
    if (Honeypot::caught($request)) {
        return back()->with('status', 'Thanks, we\'ll be in touch.'); // the same answer a person gets; nothing is kept
    }
    // keep the message, send the notification…

    return back()->with('status', 'Thanks, we\'ll be in touch.');
}
```

`caught()` is true when:

- the trap is filled;
- the start time is missing, or isn't one `Honeypot::field()` made (a tampered or copied value);
- the form came back sooner than `kit.honeypot.min_seconds` after the page was built (3 by default). `Honeypot::caught($request, minSeconds: 5)` sets it for one form.

A form left open too long is a person, so it gets a real error. Put the rule on the trap's key in the form's validation:

```php
public function rules(): array
{
    return [
        'message' => ['required', 'string', 'max:5000'],
        'website' => [new Honeypot],
    ];
}
```

The rule fails only when the start time is valid and older than `kit.honeypot.max_seconds` (a day by default; `new Honeypot(maxSeconds: 3600)` for one form). It passes everything else, bots included, so validation never tells a bot what it got wrong. It runs even when the trap is empty or absent. The message is "This form was open for a long time. Send it again."; override it in `lang/vendor/kit/{locale}/validation.php` (`honeypot`). No field claims the trap's key, so `FormActions` shows it on its form error line ([docs/form-fields.md › The form error line](form-fields.md#the-form-error-line)). The page's next render carries a start time that lets the person send again at once (below).

Other field names: `Honeypot::field('company', 'opened')` on the page, `Honeypot::caught($request, name: 'company', startedName: 'opened')`, and `new Honeypot(startedName: 'opened')` on `company` in the rules.

## Sending again after an error

After any validation error the page renders again, and `Honeypot::field()` reads the start time the person sent from Laravel's old input (flashed with the error). It keeps their clock running from the first page, but never starts it later than `min_seconds` ago, so a person who fixes a field, or sends again as the long-open message asks, is not taken for a bot. A tampered or missing start time gives a fresh one. A form with its own `caught($request, minSeconds: 5)` passes the same to `Honeypot::field(minSeconds: 5)`. With `useForm()`, copy the new start time into the form's data on each render (the `watch` above); `<Form>` posts the hidden field, which already follows it.

## Adoption

The adoption row `form.honeypot` counts `Honeypot`. A form's own trap, an `<input tabindex="-1" autocomplete="off">` in a Vue page or Blade view, reads as hand-rolled.

## Coverage

- `composer test:honeypot` (`tests/HoneypotCheck.php`), on Laravel's real validator and encrypter with a frozen clock: `caught()` is false for an empty or absent trap after the minimum, and true for a filled trap, an array, no start time, an empty request, a tampered value, another encrypted value, an encrypted array and a form sent too soon; `minSeconds` and `kit.honeypot.min_seconds` lower the minimum. The rule passes a bot's request, passes a form just inside a day, fails one past a day with the message (on an empty and an absent trap), and `maxSeconds` and `kit.honeypot.max_seconds` raise the limit. Custom field names. A page rendered again after an error (the old input in an array session): a person who sends a second later is not caught, one whose form expired and sends again at once is neither caught nor refused, a send still inside the minimum keeps its own clock, a tampered or absent start time gives a fresh one, and `field(minSeconds:)` matches `caught(minSeconds:)`.
- Browser (`?honeypot`, light and dark, 1280 and 390px): the trap is a labelled text field, visually hidden, `aria-hidden`, `tabindex="-1"`, `autocomplete="off"` and ignored by password managers; Tab skips it; the form posts the trap and the start time by name; `v-model` reads it; axe with contrast.
- `composer test:adoption-fixtures`: `honeypot-hand-rolled` and `honeypot-adopted`.
- Not covered: a real bot, and a host's own Form Request end to end.
