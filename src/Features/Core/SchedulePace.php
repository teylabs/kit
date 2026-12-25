<?php

namespace Tey\Kit\Features\Core;

use Illuminate\Console\Scheduling\Event;
use InvalidArgumentException;

/**
 * How often a command the kit schedules runs, read from the config key that names it: null (off, the default), 'hourly' or 'daily'. Nothing the kit
 * schedules runs more often than hourly, so an app on serverless hosting that wakes for its schedule can sleep. Any other value refuses to boot.
 */
final class SchedulePace
{
    public const PACES = ['hourly', 'daily'];

    /** The pace at `$key`, null while off (null, false or ''). Throws on anything else, such as everyTenMinutes or a cron expression. */
    public static function of(string $key): ?string
    {
        $pace = config($key);
        if ($pace === null || $pace === false || $pace === '') {
            return null;
        }
        if (! in_array($pace, self::PACES, true)) {
            throw new InvalidArgumentException($key.' is '.json_encode($pace).': set it to null (off), \'hourly\' or \'daily\'. The kit never schedules anything more often than hourly.');
        }

        return $pace;
    }

    /** Puts `$event` on `$pace`: hourly at the top of the hour, or daily at midnight. */
    public static function apply(Event $event, string $pace): Event
    {
        return $pace === 'daily' ? $event->daily() : $event->hourly();
    }
}
