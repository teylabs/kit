<?php

namespace Tey\Kit\Honeypot;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;

/**
 * A bot trap for a public form with no session (docs/honeypot.md). The page passes Honeypot::field() to the kit's `<Honeypot>`, which renders a field
 * people never see (`website`) and the time the page was built, encrypted. A bot is told nothing: the controller asks Honeypot::caught($request) and, when
 * it is true (the trap filled, the start time missing or not one Honeypot::field() made, or the form sent sooner than `kit.honeypot.min_seconds`), answers
 * with its usual success and keeps nothing. A person who left the form open longer than `kit.honeypot.max_seconds` gets a real validation error from this
 * rule on the trap's key (`'website' => [new Honeypot]`), which no Field claims, so FormActions' form error line shows it; the page's next render (field()) carries
 * a start time that lets the person send again at once. The rule passes everything else, bots included, so validation never tells a bot what it got wrong.
 */
final class Honeypot implements DataAwareRule, ValidationRule
{
    public const NAME = 'website';

    public const STARTED = 'form_started';

    private const PREFIX = 'kit-honeypot|';

    // Laravel skips a rule on an empty or absent field unless it is implicit, and a person's trap is always empty.
    public bool $implicit = true;

    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private ?int $maxSeconds = null, private string $startedName = self::STARTED) {}

    /**
     * The trap and a start time for the page. When the page renders again after a validation error, the start time the person sent (Laravel's old input)
     * keeps their clock running, never past `minSeconds` ago, so sending again at once is not taken for a bot, nor refused again as open too long.
     * `minSeconds` is the one the form's caught() uses.
     */
    public static function field(string $name = self::NAME, string $startedName = self::STARTED, ?int $minSeconds = null): HoneypotField
    {
        $now = now()->getTimestampMs();
        $previous = app()->bound('request') ? self::started(request()->old($startedName)) : null;
        $started = $previous === null ? $now : max(min($previous, $now), $now - ($minSeconds ?? (int) config('kit.honeypot.min_seconds', 3)) * 1000);

        return new HoneypotField($name, $startedName, Crypt::encryptString(self::PREFIX.$started));
    }

    /** Whether a bot sent this request: answer it as a success and keep nothing. `minSeconds` overrides `kit.honeypot.min_seconds` for one form. */
    public static function caught(Request $request, ?int $minSeconds = null, string $name = self::NAME, string $startedName = self::STARTED): bool
    {
        $started = self::started($request->input($startedName));
        $minimum = ($minSeconds ?? (int) config('kit.honeypot.min_seconds', 3)) * 1000;

        return filled($request->input($name)) || $started === null || now()->getTimestampMs() - $started < $minimum;
    }

    /** @param  array<string, mixed>  $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $started = self::started(Arr::get($this->data, $this->startedName));
        $maximum = ($this->maxSeconds ?? (int) config('kit.honeypot.max_seconds', 86400)) * 1000;
        if ($started !== null && now()->getTimestampMs() - $started > $maximum) {
            $message = trans('kit::validation.honeypot');
            $fail(is_string($message) && $message !== 'kit::validation.honeypot' ? $message : 'This form was open for a long time. Send it again.');
        }
    }

    /** The start time Honeypot::field() encrypted, in milliseconds; null for anything else. */
    private static function started(mixed $token): ?int
    {
        if (! is_string($token) || $token === '') {
            return null;
        }
        try {
            $plain = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }
        $time = substr($plain, strlen(self::PREFIX));

        return str_starts_with($plain, self::PREFIX) && ctype_digit($time) ? (int) $time : null;
    }
}
