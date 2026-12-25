<?php

namespace Tey\Kit\Telescope;

use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

/**
 * One Telescope filter for production (docs/deploy.md, Telescope in production), so a guest's successful request writes nothing to telescope_entries and reads nothing from
 * telescope_monitoring, and the database can sleep. In production it keeps, for everyone, reportable exceptions, failed requests (5xx), slow queries and
 * logs at warning or above. A signed-in request and background work (console, queue, schedule) also keep the entries whose type is in `$signedInTypes`,
 * and any entry with a monitored tag. A guest's request keeps nothing else, and never asks for monitored tags, the one lookup that reads the database.
 * `telescope.log_everything` true, or any environment but production, keeps everything. laravel/telescope is the app's dependency: nothing in the kit
 * loads this class until the app calls it.
 */
final class ProductionFilter
{
    public const SIGNED_IN_TYPES = [
        EntryType::REQUEST,
        EntryType::EXCEPTION,
        EntryType::LOG,
        EntryType::JOB,
        EntryType::BATCH,
        EntryType::SCHEDULED_TASK,
        EntryType::MAIL,
        EntryType::NOTIFICATION,
        EntryType::CLIENT_REQUEST,
    ];

    private const LOUD_LEVELS = ['warning', 'error', 'critical', 'alert', 'emergency'];

    /** @param  list<string>  $signedInTypes  EntryType values kept for signed-in requests and background work */
    public function __construct(private array $signedInTypes = self::SIGNED_IN_TYPES) {}

    /**
     * Adds the filter to Telescope, from the app's TelescopeServiceProvider::register() in place of its own Telescope::filter(). Telescope keeps an entry
     * only when every filter passes it, so an app filter left beside this one narrows it further.
     *
     * @param  list<string>  $signedInTypes
     */
    public static function register(array $signedInTypes = self::SIGNED_IN_TYPES): void
    {
        Telescope::filter((new self($signedInTypes))(...));
    }

    public function __invoke(IncomingEntry $entry): bool
    {
        if (! app()->isProduction() || config('telescope.log_everything')) {
            return true;
        }

        if ($entry->isReportableException() || $entry->isFailedRequest() || $entry->isSlowQuery()
            || ($entry->type === EntryType::LOG && in_array($entry->content['level'] ?? null, self::LOUD_LEVELS, true))) {
            return true;
        }

        // A guest's web request: nothing else, and no monitored-tag lookup (it reads telescope_monitoring).
        if (! app()->runningInConsole() && $entry->user === null) {
            return false;
        }

        return in_array($entry->type, $this->signedInTypes, true) || $entry->hasMonitoredTag();
    }
}
