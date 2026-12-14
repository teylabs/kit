<?php

namespace Tey\Kit\Features\Core\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One file on a comment (comments.ts `CommentAttachment`). An image whose thumbnail is still being made (`thumb_pending`) shows a placeholder. */
#[TypeScript]
final class CommentAttachment extends Data
{
    public function __construct(public string $id, public string $name, public string $mime, public string $url, public ?int $size = null, public ?string $thumb_url = null, public bool $thumb_pending = false) {}
}
