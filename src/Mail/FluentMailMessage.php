<?php

namespace Tey\Kit\Mail;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Traits\Macroable;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tey\Kit\Brand;

/**
 * The fluent mail composer (pattern: all mail = Notification + FluentMailMessage, never templates). A notification composes its whole
 * body in PHP as ordered blocks; one generic view renders them through the mail layout in use (the kit's branded one when `mail.brand`
 * is applied, Laravel's otherwise), so no mail ever owns a markdown or Blade template. Text is escaped by default, exactly once (escape());
 * markdown()/markdownLines()/markdownView() are the explicit raw escape hatches. Only markdown components and simple tables are used,
 * so output stays email-client safe. html() is the one way to pass trusted markup as it is. Stock line()/greeting()/action() keep working and land in order. It needs no service provider:
 * the constructor registers its view namespace and component path.
 */
class FluentMailMessage extends MailMessage
{
    use Macroable {
        __call as macroCall;
    }

    public const string VIEW = 'kit-fluent-mail::message';

    /** @var list<array<string, mixed>> */
    public array $blocks = [];

    public ?string $preheaderText = null;

    public bool $securityMail = false;

    /** Whether the mail carries Laravel's "If you're having trouble clicking…" line under its action (withoutActionFallback()). */
    public bool $actionFallback = true;

    /** @var array<string, mixed>|null this message's own `mail.brand` (as()); null renders with the configured one */
    public ?array $kitBrand = null;

    /** The workspace's sign-off, which closes the message (the identity resolver's `sign_off`); null for none. */
    public ?string $signOff = null;

    /** The workspace's line at the foot ("Acme Workshop, 12 Harbour Road, Halifax"), the identity resolver's `legal`; null for none. */
    public ?string $legalLine = null;

    /** Whether as() set the sender: the identity resolver (and sentBy()) then leave it alone. */
    private bool $ownIdentity = false;

    /** @var (Closure(?object): ?array{mode?: 'domain'|'shared'|'platform', from: array{address: string, name: string}, reply_to: array{address: string, name: ?string}|null, sign_off?: ?string, legal?: ?string})|null */
    private static ?Closure $identity = null;

    /** @var (Closure(): array{mailing_address?: ?string, credit_text?: ?string, credit_url?: ?string})|null */
    private static ?Closure $platformFooter = null;

    public function __construct()
    {
        $this->markdown = self::VIEW;
        self::register();
        $this->applyIdentity(null);
    }

    /**
     * Where every message's sender comes from: the settings feature registers the workspace mail identity here, so each mail built inside a
     * workspace goes from that workspace's sender name and address, with its reply-to; an optional `sign_off` closes the message and an optional `legal`
     * line leads its footer. Null restores the platform identity (`mail.from`).
     *
     * @param  (Closure(?object): ?array{mode?: 'domain'|'shared'|'platform', from: array{address: string, name: string}, reply_to: array{address: string, name: ?string}|null, sign_off?: ?string, legal?: ?string})|null  $resolver
     */
    public static function resolveIdentityUsing(?Closure $resolver): void
    {
        self::$identity = $resolver;
    }

    /**
     * Where the platform's saved footer values come from (Brand::mailBrand()): the settings feature registers its Platform mail page here. Called as each
     * mail renders, so a save reaches a long-running worker's next mail. Null leaves the footer as configured.
     *
     * @param  (Closure(): array{mailing_address?: ?string, credit_text?: ?string, credit_url?: ?string})|null  $saved
     */
    public static function platformFooterUsing(?Closure $saved): void
    {
        self::$platformFooter = $saved;
    }

    /** @return array{mailing_address?: ?string, credit_text?: ?string, credit_url?: ?string} the platform's saved footer values; empty when none are registered */
    public static function platformFooter(): array
    {
        return self::$platformFooter ? (self::$platformFooter)() : [];
    }

    /**
     * This message's own identity, for mail sent on behalf of a tenant: `$brand` in `kit.brand`'s shape (`name`, `identity`, `accent`, `mail_lockup`,
     * `legal_name`, `support_email`, `mail_from_address` and the rest) over the configured brand, so the header, button, footer and inline lockup are the
     * tenant's; the sender is `$from` (else the brand's `mail_from_address`, else `mail.from`'s address, under the brand's name) and replies go to `$replyTo` (else the brand's `support_email`).
     * Nothing global changes (not `mail.from`, `mail.brand` or `kit.brand`), so other messages in the same process keep their own identity.
     *
     * @param  array<string, mixed>  $brand
     */
    public function as(array $brand, ?Address $from = null, ?Address $replyTo = null): static
    {
        $this->kitBrand = Brand::mailFor($brand);
        $name = (string) $this->kitBrand['name'];
        // Without one, the platform's address under the tenant's name: the mailer's own default would carry the product's name.
        $from ??= is_string($brand['mail_from_address'] ?? null) && $brand['mail_from_address'] !== '' ? new Address($brand['mail_from_address'], $name) : (filled(config('mail.from.address')) ? new Address((string) config('mail.from.address'), $name) : null);
        if ($from !== null) {
            $this->from($from->getAddress(), $from->getName() !== '' ? $from->getName() : $name);
        }
        $replyTo ??= is_string($brand['support_email'] ?? null) && $brand['support_email'] !== '' ? new Address($brand['support_email'], $name) : null;
        $this->replyTo = [];
        if ($replyTo !== null) {
            $this->replyTo($replyTo->getAddress(), $replyTo->getName() !== '' ? $replyTo->getName() : $name);
        }
        $this->ownIdentity = true;
        // A tenant's own identity has no workspace sign-off or footer line.
        $this->signOff = null;
        $this->legalLine = null;
        // The brand's images go inline from this message's own files, when the body is rendered and before InlineBrandImages' listener runs.
        $this->pinReplyTo();
        if (! $this->imagesPinned) {
            // One callback that reads the brand at send time, so a later as() changes the embedded lockup too.
            $this->imagesPinned = true;
            $this->withSymfonyMessage(fn (Email $message) => InlineBrandImages::embed($message, $this->kitBrand));
        }

        return $this;
    }

    /** The member this mail is sent on behalf of: with a workspace reply-to of "the sending member", replies go to them. */
    public function sentBy(object $member): static
    {
        return $this->applyIdentity($member);
    }

    /** Inbox-preview text after the subject (hidden in the body, omitted from the text part). */
    public function preheader(string $text): static
    {
        $this->preheaderText = $text;

        return $this;
    }

    /** Mail a person cannot opt out of (a password reset, an address check): the footer leaves out the manage-notifications link. */
    public function security(bool $security = true): static
    {
        $this->securityMail = $security;

        return $this;
    }

    /**
     * Mail to someone with no account here (an on-demand recipient, `Notification::route('mail', …)`: a client sent a report): the footer leaves out the
     * manage-notifications link, which points at an account page they can't open, and keeps the brand and the sender. The same switch as security().
     */
    public function external(bool $external = true): static
    {
        return $this->security($external);
    }

    public function headline(string $text): static
    {
        return $this->compose('markdown', fn (Closure $e): string => '# '.$e($text));
    }

    /** @param  string|Htmlable  $greeting */
    public function greeting($greeting): static
    {
        $this->greeting = (string) $greeting;

        return $this->paragraph((string) $greeting);
    }

    /** @param  mixed  $line */
    public function line($line): static
    {
        return $this->paragraph((string) $line);
    }

    public function paragraph(string $text): static
    {
        return $this->compose('markdown', fn (Closure $e): string => $e($text));
    }

    /**
     * Trusted HTML, NOT escaped: markup the app already rendered or escaped itself (a document's rendered wording, a note passed through e() and nl2br()).
     * The HTML part gets it as written, blank lines included, never read as markdown; the text part gets `$plain`, else its words (tags off, entities decoded, a line per
     * `<br>` and block). `$panel` sets it in a panel. Never pass it text a person typed.
     */
    public function html(string $html, ?string $plain = null, bool $panel = false): static
    {
        // One HTML block from its first line to its last: CommonMark ends a raw HTML block at a blank line and reads what follows as markdown, so each
        // blank line inside it holds an empty comment, which shows nothing and keeps the line (a <pre> keeps its blank line).
        $block = '<div>'."\n".(string) preg_replace('/^[ \t]*$/m', '<!---->', trim(str_replace(["\r\n", "\r"], "\n", $html), "\n"))."\n".'</div>';

        return $this->block($panel ? 'panel' : 'html', $block, ['plain' => $plain ?? self::words($html)]);
    }

    /** Leaves out Laravel's "If you're having trouble clicking…" line under the mail's action. The action (actionText, actionUrl) is unchanged. */
    public function withoutActionFallback(): static
    {
        $this->actionFallback = false;

        return $this;
    }

    /** @param  array<string, scalar|null>  $facts  label => value, rendered as bold label lines (null values skipped). */
    public function facts(array $facts): static
    {
        $facts = array_filter($facts, fn (mixed $value): bool => $value !== null && $value !== '');

        return $facts === [] ? $this : $this->compose('markdown', fn (Closure $e): string => implode("  \n", array_map(fn (string|int $label, mixed $value): string => '**'.$e((string) $label).':** '.$e((string) $value), array_keys($facts), $facts)));
    }

    /** @param  list<string>  $headers  @param  list<list<scalar|null>>  $rows */
    public function table(array $headers, array $rows): static
    {
        return $this->compose('table', function (Closure $e) use ($headers, $rows): string {
            $cell = fn (mixed $value): string => $e((string) $value);
            $lines = ['| '.implode(' | ', array_map($cell, $headers)).' |', '|'.str_repeat(' --- |', count($headers))];
            foreach ($rows as $row) {
                $lines[] = '| '.implode(' | ', array_map($cell, $row)).' |';
            }

            return implode("\n", $lines);
        });
    }

    public function panel(string $text): static
    {
        return $this->compose('panel', fn (Closure $e): string => $e($text));
    }

    public function panelIf(bool $condition, string $text): static
    {
        return $condition ? $this->panel($text) : $this;
    }

    /** A highlighted panel with a bold lead-in, e.g. callout('Heads up', 'The link expires tomorrow.'). */
    public function callout(string $title, string $text): static
    {
        return $this->compose('panel', fn (Closure $e): string => '**'.$e($title).'**  '."\n".$e($text));
    }

    /** A quiet italic aside. */
    public function note(string $text): static
    {
        return $this->compose('markdown', fn (Closure $e): string => '*'.$e($text).'*');
    }

    /** @param  iterable<string>  $items */
    public function bullets(iterable $items): static
    {
        $items = [...$items];

        return $items === [] ? $this : $this->compose('markdown', fn (Closure $e): string => implode("\n", array_map(fn (string $item): string => '- '.$e($item), $items)));
    }

    public function quote(string $text): static
    {
        return $this->compose('markdown', fn (Closure $e): string => implode("\n", array_map(fn (string $line): string => '> '.$e($line), explode("\n", $text))));
    }

    public function divider(): static
    {
        return $this->markdown('---');
    }

    /** @param  'primary'|'success'|'error'|'secondary'  $style  secondary = a plain link line instead of a filled button. */
    public function button(string $text, string $url, string $style = 'primary'): static
    {
        if ($style === 'secondary') {
            return $this->compose('markdown', fn (Closure $e): string => '['.$e($text).']('.self::url($url).')');
        }

        // The first filled button is the mail's action, as Laravel's MailMessage has it: actionText and actionUrl (read by tests, the
        // plain-text fallback and anything else that asks a notification for its link) are set unless action() already set them.
        if ($this->actionUrl === null) {
            $this->actionText = $text;
            $this->actionUrl = $url;
        }

        return $this->block('button', $text, ['url' => $url, 'color' => $style]);
    }

    /** @param  string  $text  @param  string  $url */
    public function action($text, $url): static
    {
        $this->actionText = $text;
        $this->actionUrl = $url;

        return $this->button($text, $url);
    }

    private function applyIdentity(?object $sender): static
    {
        if ($this->ownIdentity) {
            return $this;
        }
        $identity = self::$identity ? (self::$identity)($sender) : null;
        if ($identity === null) {
            return $this;
        }
        if ($identity['from']['address'] !== '') {
            $this->from($identity['from']['address'], $identity['from']['name']);
        }
        $this->signOff = $identity['sign_off'] ?? null;
        $this->legalLine = $identity['legal'] ?? null;
        $this->replyTo = [];
        if ($identity['reply_to'] !== null) {
            $this->replyTo($identity['reply_to']['address'], $identity['reply_to']['name']);
        }
        $this->pinReplyTo();

        return $this;
    }

    /** Whether as() has registered its inline-image callback. */
    private bool $imagesPinned = false;

    /** Whether pinReplyTo() has registered its callback. */
    private bool $replyPinned = false;

    /**
     * Laravel's mailer adds the configured `mail.reply_to` (the product's support address) to every message. A message with an identity of its own, a
     * tenant's (as()) or a workspace's (the identity resolver), replies only where that identity says, or nowhere: never to the product's address too.
     * The callback reads `replyTo` when the message is sent, so a later replyTo() still counts.
     */
    private function pinReplyTo(): void
    {
        if ($this->replyPinned) {
            return;
        }
        $this->replyPinned = true;
        $this->withSymfonyMessage(function (Email $message): void {
            $replies = array_map(fn (array $reply): Address => new Address($reply[0], (string) ($reply[1] ?? '')), $this->replyTo);
            $replies === [] ? $message->getHeaders()->remove('Reply-To') : $message->replyTo(...$replies);
        });
    }

    /** @param  Closure(static): mixed  $compose */
    public function section(string $heading, Closure $compose): static
    {
        $this->compose('markdown', fn (Closure $e): string => '## '.$e($heading));
        $compose($this);

        return $this;
    }

    /** Raw markdown, NOT escaped: only for trusted, author-written strings. */
    public function markdown($markdown, array $data = []): static
    {
        if ($markdown === self::VIEW) {
            return $this;
        }

        return $this->block('markdown', $markdown);
    }

    /** @param  iterable<string>  $lines  raw markdown lines, NOT escaped. */
    public function markdownLines(iterable $lines): static
    {
        foreach ($lines as $line) {
            $this->markdown($line);
        }

        return $this;
    }

    /** @param  array<string, mixed>  $data  a reusable markdown partial (rendered in the current mail mode). */
    public function markdownView(string $view, array $data = []): static
    {
        return $this->block('view', $view, ['data' => $data]);
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $data = [...parent::data(), 'blocks' => $this->blocks, 'preheader' => $this->preheaderText, 'security' => $this->securityMail, 'kitBrand' => $this->kitBrand, 'legal' => $this->legalLine, 'actionFallback' => $this->actionFallback];
        // The sign-off as its lines, each escaped, kept on its own line: a hard break between them in the html part.
        $lines = $this->signOff === null ? [] : (preg_split('/\R/', $this->signOff) ?: []);
        $data['signOff'] = $lines === [] ? null : ['markdown' => implode("  \n", array_map(self::escape(...), $lines)), 'plain' => implode("\n", $lines)];
        // The primary action, for Laravel's standard subcopy ("If you're having trouble clicking…"): action(), else the first filled button.
        if ($this->actionText === null) {
            foreach ($this->blocks as $block) {
                if ($block['type'] === 'button') {
                    $data['actionText'] = $block['content'];
                    $data['actionUrl'] = $block['url'];
                    $data['displayableActionUrl'] = str_replace(['mailto:', 'tel:'], '', $block['url']);
                    break;
                }
            }
        }

        return $data;
    }

    /** @param  array<int, mixed>  $parameters */
    public function __call($method, $parameters)
    {
        return $this->macroCall($method, $parameters);
    }

    /** Makes the generic view and the preheader component resolvable. Idempotent; the host's own mail paths keep priority. */
    public static function register(): void
    {
        $views = dirname(__DIR__, 2).'/resources/views/fluent-mail';
        app('view')->addNamespace('kit-fluent-mail', $views);
        self::appendMailPath($views);
    }

    /**
     * Appends a markdown component path after the host's (a host's published vendor/mail wins), in config and in a Markdown renderer that
     * has already read its paths (a queue worker, an earlier mail), so registration order never matters. Idempotent.
     */
    public static function appendMailPath(string $path): void
    {
        $paths = (array) config('mail.markdown.paths', []);
        if (! in_array($path, $paths, true)) {
            config(['mail.markdown.paths' => $paths = [...$paths, $path]]);
        }
        if (app()->resolved(Markdown::class)) {
            app(Markdown::class)->loadComponentsFrom($paths);
        }
    }

    /**
     * Neutralise markdown so user text renders literally: every ASCII punctuation character is backslash-escaped, which CommonMark turns back into that literal
     * character and HTML-encodes exactly once (`<` shows as text, `'` as an apostrophe). It does no HTML encoding of its own: the markdown render is the one layer
     * that escapes, so text never shows an entity like `&#039;`. The text part gets the unescaped text instead (see compose()).
     */
    public static function escape(string $text): string
    {
        return (string) preg_replace('/[!-\/:-@\[-`{-~]/', '\\\\$0', $text);
    }

    /** HTML's words for a plain-text part: a line per `<br>`, a blank line between blocks, tags off, entities decoded, runs of spaces collapsed. */
    private static function words(string $html): string
    {
        $text = (string) preg_replace('/\s+/', ' ', $html);
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = (string) preg_replace('#</(?:li|tr)>#i', "\n", $text);
        $text = (string) preg_replace('#</(?:p|div|h[1-6]|blockquote|ul|ol|table|pre)>#i', "\n\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = implode("\n", array_map('trim', explode("\n", $text)));

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }

    private static function url(string $url): string
    {
        return str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $url);
    }

    /**
     * A block built from user text twice: `content` with escape() for the HTML part's markdown, and `plain` with the text as given for the text part (a plain-text
     * mail shows it verbatim; the text render decodes the one HTML escape Blade adds there).
     *
     * @param  Closure(Closure(string): string): string  $build
     */
    private function compose(string $type, Closure $build): static
    {
        return $this->block($type, $build(self::escape(...)), ['plain' => $build(fn (string $text): string => $text)]);
    }

    /** @param  array<string, mixed>  $extra */
    private function block(string $type, string $content, array $extra = []): static
    {
        $this->blocks[] = ['type' => $type, 'content' => $content, ...$extra];

        return $this;
    }
}
