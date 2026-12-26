<?php

use Illuminate\Support\Facades\Facade;
use Inertia\Inertia;
use Tey\Kit\Features\Core\Concerns\Toastable;
use Tey\Kit\Features\Core\Toast;

require dirname(__DIR__).'/vendor/autoload.php';

/** The toast helper: the payload a controller flashes, the rules it refuses, the trigger and style, and the shared position. Synthetic config, no HTTP. */
function toastCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

function refuses(callable $call): bool
{
    try {
        $call();
    } catch (InvalidArgumentException) {
        return true;
    }

    return false;
}

/** A payload without its id, which is unique per toast. */
function withoutId(array $toast): array
{
    unset($toast['id']);

    return $toast;
}

$app = new Illuminate\Foundation\Application(dirname(__DIR__));
Illuminate\Container\Container::setInstance($app);
$app->instance('config', new Illuminate\Config\Repository(['kit' => ['toasts' => ['driver' => 'kit']]]));
Facade::setFacadeApplication($app);
$flashed = [];
Inertia::swap(new class($flashed)
{
    public function __construct(private array &$flashed) {}

    public function flash(string $key, mixed $value): self
    {
        $this->flashed[$key] = $value;

        return $this;
    }
});

toastCheck(withoutId(Toast::success('Saved')->toArray()) === ['type' => 'success', 'message' => 'Saved', 'style' => 'pulse', 'politeness' => 'polite', 'duration' => Toast::DURATION] && $flashed['toast']['message'] === 'Saved', 'a save toast flashes `toast`, with a pulse, with the short duration');
toastCheck(withoutId(Toast::info('Import finished', '42 rows')->toArray()) === ['type' => 'info', 'message' => 'Import finished', 'description' => '42 rows', 'style' => 'plain', 'politeness' => 'polite', 'duration' => Toast::DURATION], 'any other type is plain by default');
$controller = new class
{
    use Toastable;

    public function save(): array
    {
        return $this->toast('Changes saved')->from('save')->toArray();
    }
};
toastCheck(withoutId($controller->save()) === ['type' => 'success', 'message' => 'Changes saved', 'from' => 'save', 'style' => 'pulse', 'politeness' => 'polite', 'duration' => Toast::DURATION] && $flashed['toast']['from'] === 'save', 'the Toastable concern names the trigger, and the flash follows the chain');
Toast::success('Role changed')->from('change-role')->style('anchored');
toastCheck($flashed['toast']['style'] === 'anchored' && $flashed['toast']['from'] === 'change-role', 'a style re-flashes the same toast');
toastCheck(Toast::warning('Heads up')->style('pulse')->toArray()['style'] === 'pulse' && Toast::error('Could not reach the bank')->toArray()['type'] === 'error', 'warning and error are types, and pulse is a style');
$undo = Toast::success('Moved', null, ['label' => 'Undo', 'href' => '/cases/1/restore', 'method' => 'POST'])->toArray();
toastCheck($undo['action'] === ['label' => 'Undo', 'href' => '/cases/1/restore', 'method' => 'post'] && $undo['duration'] === Toast::ACTION_DURATION && Toast::ACTION_DURATION > Toast::DURATION, 'an action is one item and stays up longer');
toastCheck(! array_key_exists('description', Toast::success('Saved', '  ')->toArray()), 'a blank description is left out');

foreach (['Delete', 'remove row', 'Discard draft', 'Revoke key', 'Cancel plan'] as $label) {
    toastCheck(refuses(fn () => Toast::success('Saved', null, ['label' => $label, 'href' => '/x'])), "a destructive action ({$label}) is refused");
}
toastCheck(refuses(fn () => Toast::success('Saved', null, ['label' => 'Undo', 'href' => '/x', 'method' => 'delete'])), 'a DELETE action is refused');
toastCheck(refuses(fn () => Toast::success('Saved', null, ['label' => 'Undo'])), 'an action needs an href');
toastCheck(refuses(fn () => Toast::success('Saved', null, ['label' => 'Undo', 'href' => '/x', 'actions' => []])), 'an action is one item, with no extra keys');
toastCheck(refuses(fn () => Toast::success(' ')), 'a toast needs a message');
toastCheck(refuses(fn () => Toast::success('Saved')->style('confetti')), 'an unknown style is refused');
toastCheck(refuses(fn () => Toast::success('Saved')->from(' ')), 'a blank trigger is refused');
toastCheck(Toast::success('Saved')->position('bottom-right')->toArray()['position'] === 'bottom-right', 'position() puts the toast\'s own position in the payload');
toastCheck(! array_key_exists('position', Toast::success('Saved')->toArray()), 'without it the payload has no position (the app\'s applies)');
toastCheck(refuses(fn () => Toast::success('Saved')->position('top-left')), 'an unknown toast position is refused');
toastCheck(refuses(fn () => Toast::success('Saved')->position('auto')), 'auto is the app\'s, not a toast\'s');
toastCheck(Tey\Kit\Features\Core\InertiaUIToasts::payload(Toast::success('Saved')->position('top-right')->toArray())['position'] === 'top-right', 'the inertiaui payload carries the position to the package');

toastCheck(Toast::shared() === ['position' => 'auto', 'driver' => 'kit'], 'the position defaults to auto');
foreach (['top-center', 'top-right', 'bottom-right', 'bottom-center'] as $position) {
    config(['kit.toasts.position' => $position]);
    toastCheck(Toast::shared() === ['position' => $position, 'driver' => 'kit'], "{$position} is shared as set");
}
config(['kit.toasts.position' => 'top-left']);
toastCheck(Toast::shared() === ['position' => 'auto', 'driver' => 'kit'], 'an unknown position falls back to auto');
$shipped = require dirname(__DIR__).'/config/kit.php';
toastCheck($shipped['toasts']['position'] === 'auto', 'the shipped config is auto');
toastCheck($shipped['toasts']['driver'] === 'inertiaui', 'the shipped driver is inertiaui');

// Durations per type, from kit.toasts.durations at flash time; null stays until dismissed.
config(['kit.toasts' => ['position' => 'auto', 'driver' => 'kit']]);
toastCheck(Toast::success('Saved')->toArray()['duration'] === 4000 && Toast::info('Note')->toArray()['duration'] === 4000, 'without durations config: success and info stay 4000 ms');
toastCheck(array_key_exists('duration', Toast::warning('Careful')->toArray()) && Toast::warning('Careful')->toArray()['duration'] === null && Toast::error('Failed')->toArray()['duration'] === null, 'without durations config: warning and error are persistent (null)');
$action = ['label' => 'Open', 'href' => '/imports/1'];
toastCheck(Toast::success('Imported', null, $action)->toArray()['duration'] === Toast::ACTION_DURATION && Toast::error('Failed', null, $action)->toArray()['duration'] === null, 'an action keeps a timed toast up 8000 ms, and leaves a persistent one persistent');
config(['kit.toasts.durations' => ['success' => 2500, 'info' => null, 'warning' => 6000, 'error' => 10000]]);
toastCheck(Toast::success('Saved')->toArray()['duration'] === 2500 && Toast::info('Note')->toArray()['duration'] === null && Toast::warning('Careful')->toArray()['duration'] === Toast::ACTION_DURATION && Toast::error('Failed')->toArray()['duration'] === 10000, 'each type resolves from config at flash time');
// Politeness: aria-live by type, one override per toast; an assertive toast is never cut short.
config(['kit.toasts.durations' => null]);
toastCheck(Toast::success('Saved')->toArray()['politeness'] === 'polite' && Toast::info('Note')->toArray()['politeness'] === 'polite' && Toast::warning('Careful')->toArray()['politeness'] === 'assertive' && Toast::error('Failed')->toArray()['politeness'] === 'assertive', 'success and info are polite, warning and error assertive');
$loud = Toast::success('Payment sent')->politeness('assertive')->toArray();
toastCheck($loud['politeness'] === 'assertive' && $loud['duration'] === Toast::ACTION_DURATION, 'an assertive success stays at least the action minimum');
toastCheck(Toast::error('Retrying')->politeness('polite')->toArray()['politeness'] === 'polite' && Toast::error('Retrying')->politeness('polite')->toArray()['duration'] === null, 'a polite error is quieter, still persistent');
toastCheck(refuses(fn () => Toast::info('x')->politeness('off')), 'politeness off is refused: it would hide the toast from screen readers');
config(['kit.toasts.durations' => ['success' => 2500, 'info' => null, 'warning' => 6000, 'error' => 10000]]);
toastCheck(Toast::success('Imported', null, $action)->toArray()['duration'] === 8000 && Toast::error('Failed', null, $action)->toArray()['duration'] === 10000 && Toast::info('Note', null, $action)->toArray()['duration'] === null, 'with an action: at least 8000 ms when timed, longer config kept, null kept');
config(['kit.toasts.durations' => ['success' => 'soon', 'warning' => -1]]);
toastCheck(Toast::success('Saved')->toArray()['duration'] === 4000 && Toast::warning('Careful')->toArray()['duration'] === null && Toast::info('Note')->toArray()['duration'] === 4000, 'an unusable or missing value is the type\'s default');
toastCheck($shipped['toasts']['durations'] === ['success' => 4000, 'info' => 4000, 'warning' => null, 'error' => null] && $shipped['toasts']['durations'] === Toast::DURATIONS, 'the shipped durations match the defaults');

// Each toast carries a unique id, kept across its own re-flashes, so the Toaster shows it once and two identical saves twice.
$first = Toast::success('Saved');
$second = Toast::success('Saved');
toastCheck(is_string($first->toArray()['id']) && strlen($first->toArray()['id']) === 26 && $first->toArray()['id'] !== $second->toArray()['id'] && array_key_first($first->toArray()) === 'id', 'each flashed toast gets a distinct ULID id');
$styled = Toast::success('Saved');
$id = $styled->toArray()['id'];
toastCheck($styled->from('save')->style('anchored')->toArray()['id'] === $id && $flashed['toast']['id'] === $id, 'a toast keeps its id across its own re-flashes (from, style)');

// A toast's message is a short phrase with no full stop ("Workspace settings saved"); one of two sentences keeps its punctuation. Every Toast::success/info/
// warning/error and ->toast() call in the kit's own PHP is read token by token: a first argument that ends in a string literal ending with "." fails unless
// its literal text holds another sentence (". " inside). A match() or a variable as the message is not read.
$endsInFullStop = [];
$calls = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/src', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $tokens = array_values(array_filter(token_get_all((string) file_get_contents($file->getPathname())), fn ($token) => ! is_array($token) || ! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    foreach ($tokens as $i => $token) {
        $static = is_array($token) && $token[0] === T_STRING && in_array($token[1], ['success', 'info', 'warning', 'error'], true) && ($tokens[$i - 1][0] ?? null) === T_DOUBLE_COLON && in_array($tokens[$i - 2][1] ?? '', ['Toast', 'self', 'static'], true);
        $concern = is_array($token) && $token[0] === T_STRING && $token[1] === 'toast' && ($tokens[$i - 1][0] ?? null) === T_OBJECT_OPERATOR && ($tokens[$i - 2][1] ?? '') === '$this';
        if ((! $static && ! $concern) || ($tokens[$i + 1] ?? null) !== '(') {
            continue;
        }
        $calls++;
        $depth = 0;
        $argument = [];
        for ($j = $i + 2; isset($tokens[$j]); $j++) {
            $part = $tokens[$j];
            if (in_array($part, ['(', '[', '{'], true) || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif (in_array($part, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    break;
                }
                $depth--;
            } elseif ($part === ',' && $depth === 0) {
                break;
            }
            $argument[] = $part;
        }
        $literals = array_map(fn ($part): string => stripcslashes(substr($part[1], 1, -1)), array_filter($argument, fn ($part) => is_array($part) && $part[0] === T_CONSTANT_ENCAPSED_STRING));
        $last = end($argument);
        if (is_array($last) && $last[0] === T_CONSTANT_ENCAPSED_STRING && str_ends_with(substr($last[1], 1, -1), '.') && ! str_contains(implode('', $literals), '. ')) {
            $endsInFullStop[] = str_replace(dirname(__DIR__).'/', '', $file->getPathname()).':'.$token[2].' '.implode(' … ', $literals);
        }
    }
}
toastCheck($calls >= 10, "the message scan found the kit's toast calls ({$calls})");
toastCheck($endsInFullStop === [], 'no kit toast ends a one-sentence message with a full stop'.($endsInFullStop === [] ? '' : ': '.implode('; ', $endsInFullStop)));
