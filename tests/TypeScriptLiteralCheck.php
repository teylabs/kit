<?php

// Literal docblock types reach the generated TypeScript: a Data property's `@param 'a'|'b'`, a ViewModel's `@return 'a'|'b'` and an array shape's
// literal field come out as TypeScript literals, not `unknown` (LiteralTypesTranspiler, used by the kit's transformers). Fixtures only; src is untouched.
use Spatie\TypeScriptTransformer\Transformers\EnumTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfigFactory;
use Spatie\TypeScriptTransformer\Writers\GlobalNamespaceWriter;
use Tey\Kit\Features\Core\ViewModels\ComponentViewModel;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;
use Tey\Kit\Fixtures\NestedViewModels\BoardViewModel;
use Tey\Kit\Fixtures\NestedViewModels\RowViewModel;
use Tey\Kit\TypeScript\AttributedDataTransformer;
use Tey\Kit\TypeScript\ViewModelTransformer;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);
$loader->addPsr4('Tey\\Kit\\Fixtures\\TypeScriptLiterals\\', __DIR__.'/fixtures/typescript-literals', true);
$loader->addPsr4('Tey\\Kit\\Fixtures\\NestedViewModels\\', __DIR__.'/fixtures/nested-view-models', true);

function literalCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

$directory = sys_get_temp_dir().'/kit-ts-literals-'.bin2hex(random_bytes(5));
mkdir($directory);
// A global alias named like an import (laravel-actions registers `Action` for its facade): a docblock's short name must still mean the import.
class_alias(PageViewModel::class, 'Step');
require_once __DIR__.'/fixtures/typescript-literals/GlobalRunViewModel.php';
try {
    TypeScriptTransformer::create(TypeScriptTransformerConfigFactory::create()
        ->transformer(ViewModelTransformer::class, AttributedDataTransformer::class, EnumTransformer::class)
        ->transformDirectories(__DIR__.'/fixtures/typescript-literals')
        ->outputDirectory($directory)
        ->writer(new GlobalNamespaceWriter('types.d.ts'))
        ->withoutManifest())->execute();
    $types = (string) file_get_contents($directory.'/types.d.ts');
    literalCheck(str_contains($types, "status: 'queued' | 'running' | 'done'"), "a Data property's @param string literals are a union of literals");
    literalCheck(str_contains($types, 'priority: 1 | 2 | 3 | null'), 'integer literals and null too');
    literalCheck(str_contains($types, "readonly status: 'queued' | 'running'"), "a ViewModel's @return literals are a union of literals");
    literalCheck(preg_match("/state: 'ok' \\| 'failed'/", $types) === 1, "an array shape's literal field too");
    literalCheck(preg_match("/readonly weather\\?: \\{\\s*temp: number,?\\s*sky: 'clear' \\| 'rain',?\\s*\\} \\| null/", $types) === 1, 'an @return OptionalProp<T> (here an aliased import) is an optional property of T (Inertia sends it only when asked)');
    literalCheck(str_contains($types, 'readonly history?: string[]'), 'a DeferProp<T> too');
    literalCheck(str_contains($types, 'readonly feed: number[]'), 'a MergeProp<T> is T, sent like a plain value, so not optional');
    literalCheck(str_contains($types, 'readonly rows: import("@/components/feed/types").FeedNode[]'), '#[LiteralTypeScriptType] on a prop method names its type, over the return type and docblock');
    literalCheck(str_contains($types, 'readonly chat?: ChatProps'), '#[LiteralTypeScriptType] on an OptionalProp method keeps it optional');
    literalCheck(str_contains($types, "export type DaysFixViewModel = {\nreadonly title: string,\nreadonly action: string | null,\nreadonly return: string,\nreadonly days: ('mon'| 'tue')[],"), 'a SettingFixViewModel subclass generates the kit\'s title, action and return before its own props');
    literalCheck(str_contains($types, 'readonly own:') && ! str_contains($types, 'own?:') && ! str_contains($types, 'readonly own: number,'), "an app's own generic OptionalProp is not unwrapped (only Inertia's classes, resolved through imports and aliases)");
    literalCheck(preg_match('/readonly upcoming: \\{\\s*next: Tey\\.Kit\\.Fixtures\\.TypeScriptLiterals\\.RunView \\| null/', $types) === 1, "a short imported name in a shape resolves through the file's imports, not a global class of the same name");
    literalCheck(preg_match('/type GlobalRunViewModel = \\{\\s*readonly upcoming: \\{\\s*next: Tey\\.Kit\\.Fixtures\\.TypeScriptLiterals\\.RunView \\| null/', $types) === 1, 'in a class in the global namespace too');
    literalCheck(str_contains($types, "readonly status: 'queued' | 'running'") && ! str_contains($types, 'status?:'), 'a plain prop stays required');
    literalCheck(! str_contains($types, 'unknown'), 'nothing is generated as unknown');

    // Nested ViewModels (a ComponentViewModel child, passed on with v-bind): the page type references the child type, and the payload nests it.
    TypeScriptTransformer::create(TypeScriptTransformerConfigFactory::create()
        ->transformer(ViewModelTransformer::class, AttributedDataTransformer::class, EnumTransformer::class)
        ->transformDirectories(__DIR__.'/fixtures/nested-view-models')
        ->outputDirectory($directory)
        ->writer(new GlobalNamespaceWriter('types.d.ts'))
        ->withoutManifest())->execute();
    $types = (string) file_get_contents($directory.'/types.d.ts');
    literalCheck(str_contains($types, 'readonly summary: Tey.Kit.Fixtures.NestedViewModels.SummaryViewModel,'), 'a child ViewModel prop is typed as the child type');
    literalCheck(str_contains($types, 'readonly pinned: Tey.Kit.Fixtures.NestedViewModels.SummaryViewModel | null,'), 'a nullable child too');
    literalCheck(str_contains($types, 'readonly rows: Tey.Kit.Fixtures.NestedViewModels.RowViewModel[],'), 'a list<Child> is an array of the child type');
    literalCheck(! str_contains($types, 'unknown'), 'no nested prop is unknown');
    literalCheck((new BoardViewModel)->toArray() === ['summary' => ['open' => 3], 'pinned' => null, 'rows' => [['label' => 'a'], ['label' => 'b']]], "the parent's payload nests each child's props");
    literalCheck(is_subclass_of(RowViewModel::class, ComponentViewModel::class) && ! is_subclass_of(ComponentViewModel::class, PageViewModel::class), 'ComponentViewModel is a ViewModel with no page concerns');
    echo "TypeScript literal checks on fixtures: the kit's transformers only.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
} finally {
    @unlink($directory.'/types.d.ts');
    @rmdir($directory);
}
