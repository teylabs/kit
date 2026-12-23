<?php

namespace Tey\Kit\Mail;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The mail rules as a scanner, so the kit's check and a host's architecture test share one definition: all mail is a Notification
 * composed with FluentMailMessage, never a Mailable, the Mail facade or a stock MailMessage. Each method returns the offending
 * `path reason` lines relative to the scanned directory; an empty list conforms.
 */
final class MailConformance
{
    /** @return list<string> */
    public static function notificationsOnly(string $directory): array
    {
        $offenders = [];
        foreach (self::files($directory) as $path => $source) {
            if (preg_match('/\bextends\s+\\\\?Illuminate\\\\Mail\\\\Mailable\b/', $source) || (str_contains($source, 'use Illuminate\\Mail\\Mailable;') && preg_match('/\bextends\s+Mailable\b/', $source))) {
                $offenders[] = $path.' extends Mailable';
            }
            if (preg_match('/\bMail::(?:to|send|raw|queue|later|cc|bcc|html|plain)\s*\(/', $source)) {
                $offenders[] = $path.' uses the Mail facade';
            }
        }

        return $offenders;
    }

    /**
     * Each toMail() file must name FluentMailMessage or one of `$composers`, and never build a stock MailMessage. `$composers` are the host's own composer:
     * a FluentMailMessage subclass it binds (an `App\Mail\AppMail`), and any interface one of those subclasses implements, which code that may not name the kit
     * types against. A file names one by its fully qualified name (a `use` or a qualified reference), or by its short name in that class's own namespace.
     * Anything else throws, so the scan cannot be widened to pass mail that is not the kit's composer.
     *
     * @param  list<class-string>  $composers
     * @return list<string>
     */
    public static function fluentComposer(string $directory, array $composers = []): array
    {
        $subclasses = array_values(array_filter($composers, fn (string $class): bool => is_subclass_of($class, FluentMailMessage::class)));
        foreach ($composers as $class) {
            if (! in_array($class, $subclasses, true) && ! (interface_exists($class) && array_filter($subclasses, fn (string $subclass): bool => is_subclass_of($subclass, $class)) !== [])) {
                throw new InvalidArgumentException($class.' is not a FluentMailMessage subclass, or an interface one of the given subclasses implements.');
            }
        }
        $offenders = [];
        foreach (self::files($directory) as $path => $source) {
            $named = str_contains($source, 'FluentMailMessage') || array_filter($composers, fn (string $class): bool => self::names($source, $class)) !== [];
            if (str_contains($source, 'function toMail') && (! $named || preg_match('/new\s+MailMessage\b/', $source))) {
                $offenders[] = $path.' composes mail without FluentMailMessage';
            }
        }

        return $offenders;
    }

    /**
     * @param  list<class-string>  $composers  the host's own composer classes, as fluentComposer() takes them
     * @return list<string>
     */
    public static function offenders(string $directory, array $composers = []): array
    {
        return [...self::notificationsOnly($directory), ...self::fluentComposer($directory, $composers)];
    }

    /**
     * Whether the source names the class itself: its fully qualified name (a `use` or a qualified reference), or its short name in a file of its own
     * namespace. Another class with the same short name, imported from elsewhere, does not count.
     */
    private static function names(string $source, string $class): bool
    {
        $class = ltrim($class, '\\');
        $short = (string) substr((string) strrchr('\\'.$class, '\\'), 1);
        $namespace = (string) substr($class, 0, max(0, strlen($class) - strlen($short) - 1));
        if (preg_match('/(?<![\w\\\\])\\\\?'.preg_quote($class, '/').'(?![\w\\\\])/', $source) === 1) {
            return true;
        }
        $own = preg_match('/^\s*namespace\s+([\w\\\\]+)\s*;/m', $source, $match) === 1 ? $match[1] : '';

        return $own === $namespace && preg_match('/(?<![\w\\\\])'.preg_quote($short, '/').'(?![\w\\\\])/', $source) === 1;
    }

    /** @return iterable<string, string> relative path => source */
    private static function files(string $directory): iterable
    {
        $root = rtrim($directory, '/');
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                yield substr($file->getPathname(), strlen($root) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
