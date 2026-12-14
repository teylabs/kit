<?php

namespace Tey\Kit\Features\Core\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Who wrote a comment (comments.ts `CommentAuthor`): their name, initials for the avatar, their photo when they have one, and their AvatarColor. */
#[TypeScript]
final class CommentAuthor extends Data
{
    public function __construct(public string $name, public string $initials, public ?string $avatar_url = null, public ?string $avatar_url_2x = null, public ?string $avatar_color = null) {}
}
