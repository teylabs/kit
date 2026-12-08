<?php

namespace Tey\Kit\Features\Core\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A comment composer (comments.ts `CommentComposerData`), for a new comment, a reply or an edit: `submit` is the action it saves to, `colours` the palette,
 * `media` the files it takes (null: none), `fields` the extra values every save posts, and `author` the person writing.
 */
#[TypeScript]
final class CommentComposerData extends Data
{
    /**
     * @param  list<CommentColour>  $colours
     * @param  array{accept: list<string>, max_files: int, max_kb: int, hint?: string|null}|null  $media
     * @param  array<string, string|int>  $fields
     */
    public function __construct(
        public Action $submit,
        public string $placeholder,
        public ?string $label = null,
        public array $colours = [],
        public ?string $default_colour = null,
        public ?array $media = null,
        public array $fields = [],
        public ?CommentAuthor $author = null,
    ) {}
}
