<?php

// AiModels, the kit's one list of AI models (docs/ai-models.md): each provider's default is one of its own models and is laravel/ai 1.4's default, so a
// key saved blank resolves to the model it already used; a saved model is kept as typed (trimmed); the picker payload ModelSelect reads, in the order asked.
// AiKeysSection, the kit AI keys section's props (docs/ai-keys.md): a row shows a key's last four characters only, never more; its model resolves through
// AiModels; a key that is off reads Off. The keys are synthetic.

use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Support\AiKeysSection;
use Tey\Kit\Support\AiModels;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function aiModelsCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

aiModelsCheck(array_keys(AiModels::PROVIDERS) === ['anthropic', 'openai', 'gemini'], 'the list covers anthropic, openai and gemini, laravel/ai\'s driver names');
foreach (AiModels::PROVIDERS as $provider => $known) {
    aiModelsCheck(isset($known['models'][$known['default']]), "{$provider}'s default ({$known['default']}) is one of its listed models, so it is shown by name");
    $ids = array_keys($known['models']);
    aiModelsCheck(array_filter($ids, fn (string $id): bool => $id === '' || trim($id) !== $id || preg_match('/\s/', $id) === 1) === [], "{$provider}'s ids are non-blank with no spaces");
    aiModelsCheck(array_filter($known['models'], fn (string $label): bool => trim($label) === '') === [] && count(array_unique($known['models'])) === count($ids), "{$provider}'s names are non-blank and distinct");
}
// laravel/ai 1.4's defaultTextModel() for each driver, written out here rather than read from the class.
aiModelsCheck([AiModels::default('anthropic'), AiModels::default('openai'), AiModels::default('gemini')] === ['claude-sonnet-5-5', 'gpt-6.2-sol', 'gemini-4-hydrogen'], 'the defaults are laravel/ai 1.4\'s, so a key saved blank keeps answering with the same model');
aiModelsCheck(AiModels::default('mistral') === null, 'a provider the list does not know has no default');

aiModelsCheck(AiModels::resolve('openai', null) === 'gpt-6.2-sol' && AiModels::resolve('openai', '') === 'gpt-6.2-sol' && AiModels::resolve('openai', "  \t") === 'gpt-6.2-sol', 'a blank model (null, empty or spaces) resolves to the provider\'s default, never to laravel/ai\'s');
aiModelsCheck(AiModels::resolve('anthropic', 'claude-haiku-5-5') === 'claude-haiku-5-5', 'a saved listed model is used');
aiModelsCheck(AiModels::resolve('anthropic', ' claude-sonnet-5-5-20261101 ') === 'claude-sonnet-5-5-20261101', 'a saved model the list does not name is used as saved, trimmed');
aiModelsCheck(AiModels::resolve('openai', 'claude-haiku-5-5') === 'claude-haiku-5-5', 'resolve keeps a saved model even on another provider: the provider is the one to refuse it');
aiModelsCheck(AiModels::resolve('mistral', '') === null && AiModels::resolve('mistral', 'mistral-large') === 'mistral-large', 'an unknown provider resolves a saved model, and blank to null');

aiModelsCheck(AiModels::name('anthropic', null) === 'Claude Sonnet 5.5', 'a blank key is named by its default');
aiModelsCheck(AiModels::name('gemini', 'gemini-4-carbon') === 'Gemini 4 Carbon', 'a listed model is named');
aiModelsCheck(AiModels::name('anthropic', 'claude-sonnet-5-5-20261101') === 'claude-sonnet-5-5-20261101', 'a model the list does not name shows its id');
aiModelsCheck(AiModels::name('mistral', null) === null, 'nothing to name for a blank model on an unknown provider');

$picker = AiModels::picker(['openai', 'anthropic']);
aiModelsCheck(array_keys($picker) === ['openai', 'anthropic'], 'the picker holds the providers asked for, in that order');
aiModelsCheck($picker['openai']['label'] === 'OpenAI' && $picker['openai']['default'] === 'gpt-6.2-sol', 'each with its label and default');
aiModelsCheck($picker['anthropic']['models'][0] === ['value' => 'claude-opus-5-6', 'label' => 'Claude Opus 5.6'] && array_is_list($picker['anthropic']['models']) && count($picker['anthropic']['models']) === count(AiModels::PROVIDERS['anthropic']['models']), 'and its models as a list of { value, label }, in the list\'s order');
aiModelsCheck(array_keys(AiModels::picker()) === array_keys(AiModels::PROVIDERS), 'with no providers asked for, every one');
try {
    AiModels::picker(['anthropic', 'mistral']);
    aiModelsCheck(false, 'an unknown provider is refused');
} catch (InvalidArgumentException $exception) {
    aiModelsCheck(str_contains($exception->getMessage(), 'mistral'), 'an unknown provider is refused, by name: it has no default to preselect');
}

$refuses = function (callable $build, string $needle): bool {
    try {
        $build();

        return false;
    } catch (InvalidArgumentException $exception) {
        return str_contains($exception->getMessage(), $needle);
    }
};
$synthetic = 'sk-test-synthetic-key-0000-4321';
aiModelsCheck(AiKeysSection::hint($synthetic) === '4321' && AiKeysSection::hint("  {$synthetic}\n") === '4321', 'hint() is a key\'s last four characters, trimmed');
aiModelsCheck($refuses(fn () => AiKeysSection::hint('abc1234'), 'short'), 'hint() refuses a key so short its last four would show too much of it');
$save = new Action('Save', '/@acme/settings/ai/keys/7', 'put');
$row = AiKeysSection::key(7, '', 'anthropic', null, '4321', true, 'working', null, '2026-12-20T09:00:00+00:00', 3, ['calls' => 42, 'failed' => 1], $save);
aiModelsCheck($row['id'] === '7' && $row['label'] === 'Anthropic' && $row['provider_label'] === 'Anthropic', 'a row\'s id is a string, and a blank label is the provider\'s name');
aiModelsCheck($row['model'] === 'claude-sonnet-5-5' && $row['model_name'] === 'Claude Sonnet 5.5', 'a key saved blank shows the provider\'s default, by name');
aiModelsCheck($row['key_hint'] === '4321' && array_filter($row, fn ($value): bool => is_string($value) && str_contains($value, 'sk-test')) === [], 'a row carries the hint, never the key');
aiModelsCheck($row['usage'] === ['calls' => 42, 'failed' => 1] && $row['save'] === $save && $row['remove'] === null && $row['check'] === null, 'with its use and only the actions it was given');
aiModelsCheck(AiKeysSection::key(8, 'Backup', 'openai', 'gpt-6.2-sol-2026-11', '7c1e', false, 'working')['status'] === 'off', 'a key that is off reads Off, whatever its last test said');
aiModelsCheck(AiKeysSection::key(8, 'Backup', 'openai', 'gpt-6.2-sol-2026-11', '7c1e', true, 'failed')['model_name'] === 'gpt-6.2-sol-2026-11', 'a model the list does not name shows its id');
aiModelsCheck($refuses(fn () => AiKeysSection::key(9, 'Leak', 'anthropic', null, $synthetic, true, 'working'), 'last four'), 'a hint longer than four characters is refused: it may be the key itself');
aiModelsCheck($refuses(fn () => AiKeysSection::key(9, 'Empty', 'anthropic', null, '', true, 'working'), 'last four') && $refuses(fn () => AiKeysSection::key(9, 'Short', 'anthropic', null, 'k3y', true, 'working'), 'last four'), 'an empty or shorter hint is refused: a hint is exactly four characters');
$leaky = AiKeysSection::key(9, 'Leaky', 'openai', null, '4321', true, 'failed', "Incorrect API key provided: {$synthetic}. Status 401 (invalid_api_key).");
aiModelsCheck($leaky['last_error'] === 'Incorrect API key provided: ••••. Status 401 (invalid_api_key).', 'a provider error that echoes the key shows it redacted, and keeps its words and codes');
aiModelsCheck($refuses(fn () => AiKeysSection::props([array_replace($row, ['key_hint' => $synthetic])]), 'key() only') && $refuses(fn () => AiKeysSection::props([$row + ['api_key' => $synthetic]]), 'key() only'), 'props() refuses a row key() did not build: a long hint, or a field it does not name');
aiModelsCheck($refuses(fn () => AiKeysSection::key(9, 'Odd', 'mistral', null, '4321', true, 'working'), 'mistral'), 'a provider AiModels does not list is refused, by name');
aiModelsCheck($refuses(fn () => AiKeysSection::key(9, 'Odd', 'anthropic', null, '4321', true, 'broken'), 'status'), 'a status outside working, failed, untested and off is refused');
$props = AiKeysSection::props([$row], new Action('Add key', '/@acme/settings/ai/keys', 'post'), null, '/@acme/settings/ai-usage', ['openai', 'anthropic']);
aiModelsCheck(array_keys($props) === ['keys', 'models', 'add', 'reorder', 'usage'] && $props['keys'] === [$row] && array_keys($props['models']) === ['openai', 'anthropic'] && $props['reorder'] === null, 'props() is the keys, the picker for the providers offered, in that order, and the actions given');
aiModelsCheck(array_keys(AiKeysSection::props([])['models']) === array_keys(AiModels::PROVIDERS) && AiKeysSection::props([])['add'] === null, 'with no actions it is read-only, over every provider');

echo "AiModels and AiKeysSection: the list, its defaults, resolve(), name(), the picker payload and the keys section's props.\n";
