<?php

// AiModels, the kit's one list of AI models (docs/ai-models.md): each provider's default is one of its own models and is laravel/ai 1.4's default, so a
// key saved blank resolves to the model it already used; a saved model is kept as typed (trimmed); the picker payload ModelSelect reads, in the order asked.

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

echo "AiModels: the list, its defaults, resolve(), name() and the picker payload.\n";
