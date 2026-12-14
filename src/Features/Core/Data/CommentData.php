<?php

namespace Tey\Kit\Features\Core\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One comment or note (comments.ts `CommentData`), for a ViewModel that returns a discussion: its body, author, time (`created_at`, RFC 3339), colour, files and
 * version, the record it is about (`subject`), what the viewer may do (`editor`, `reply`, `delete`; null when not allowed) and its replies.
 */
#[TypeScript]
final class CommentData extends Data
{
    /**
     * @param  list<CommentAttachment>  $attachments
     * @param  array{label: string, url?: string|null}|null  $subject
     * @param  list<CommentData>  $replies
     */
    public function __construct(
        public int|string $id,
        public string $body,
        public ?CommentAuthor $author,
        public string $created_at,
        public int $version,
        public ?CommentColour $colour = null,
        public array $attachments = [],
        public ?array $subject = null,
        public string $noun = 'comment',
        public ?CommentComposerData $editor = null,
        public ?CommentComposerData $reply = null,
        public ?Action $delete = null,
        public array $replies = [],
    ) {}
}
