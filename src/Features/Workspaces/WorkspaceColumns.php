<?php

namespace Tey\Kit\Features\Workspaces;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Whether a workspace table has a column (IsKitWorkspace's `admitted` and `deleting_at`), asked of the database once a day rather than once per request (FPM drops
 * statics after each one). Two layers. The request's own answers, in this scoped instance: a new request (an Octane request, a queue worker's next job) starts
 * empty. And the shared cache, which holds only the schema fact: one key per column, holding the generation it was learned under and true or false, for a day
 * (a key with a TTL can be evicted under a volatile-* policy). Concurrent requests that learn different columns each write their own key, so neither loses
 * the other's; two that learn the same one write the same answer. A request reads the generation (`KEY`) and a table's kit columns in one `Cache::many()`, one
 * round trip (one query on the database store), the first time it asks about that table; only a request that finds no generation or no answer (after a
 * `migrate`, once a day) writes them, as before. `migrate` forgets the generation, so an answer learned under another
 * one is asked again and a column a migration adds is seen at once; one added any other way is seen within the day. A table that is not there yet caches
 * nothing: it is asked again, so its columns are seen as soon as it is created. A call made while another is in progress on this instance (from a query or
 * cache listener: on the database store every cache read and write is a query) never touches the cache, so it can't recurse: it answers from this request's
 * answers or the schema, and one made from inside that schema lookup answers false, unremembered.
 */
final class WorkspaceColumns
{
    /** The cache key of the generation each column answer carries; `migrate` forgets it, and with it every column answer. */
    public const string KEY = 'kit-workspace-columns';

    /** How long a column answer, and the generation, are cached, in seconds: a day. */
    public const int TTL = 86400;

    /** The columns IsKitWorkspace asks about, read together the first time a request asks about a table. */
    private const array COLUMNS = ['admitted', 'deleting_at'];

    /** @var array<string, bool> this request's answers, by connection|table|column */
    private array $known = [];

    /** @var array<string, mixed> what the shared cache held for each column key this request read, a miss as null */
    private array $shared = [];

    private ?string $generation = null;

    /** How many has() calls on this instance are in progress: 1 for the outer one, 2 while a call made during it asks the schema. */
    private int $depth = 0;

    public function has(?string $connection, string $table, string $column): bool
    {
        $name = ($connection ?? '').'|'.$table.'|'.$column;
        if (array_key_exists($name, $this->known)) {
            return $this->known[$name];
        }
        if ($this->depth > 0) {
            return $this->depth > 1 ? false : $this->schema($connection, $table, $column, $name);
        }
        $this->depth++;
        try {
            $key = self::KEY.':'.$name;
            if (! array_key_exists($key, $this->shared)) {
                $this->read($connection, $table, $column);
            }
            $entry = $this->shared[$key] ?? null;
            $fact = is_array($entry) && ($entry[0] ?? null) === $this->generation() && is_bool($entry[1] ?? null) ? $entry[1] : null;
            if ($fact === null) {
                $schema = Schema::connection($connection);
                $fact = $schema->hasColumn($table, $column);
                if (! $fact && ! $schema->hasTable($table)) {
                    return false;
                }
                // Remembered before the write, so nothing the write sets off asks or writes again.
                $entry = [$this->generation(), $fact];
                $this->known[$name] = $fact;
                $this->shared[$key] = $entry;
                Cache::put($key, $entry, self::TTL);
            }

            return $this->known[$name] = $fact;
        } catch (\Throwable) {
            return false;
        } finally {
            $this->depth--;
        }
    }

    /** A call made while has() is in progress: the schema alone, never the cache. */
    private function schema(?string $connection, string $table, string $column, string $name): bool
    {
        $this->depth++;
        try {
            $schema = Schema::connection($connection);
            $fact = $schema->hasColumn($table, $column);
            if ($fact || $schema->hasTable($table)) {
                $this->known[$name] = $fact;
            }

            return $fact;
        } catch (\Throwable) {
            return false;
        } finally {
            $this->depth--;
        }
    }

    /** Forgets every answer, this request's and the shared ones (a new generation): any migration, up or down, may change the columns. */
    public function forget(): void
    {
        $this->known = [];
        $this->shared = [];
        $this->generation = null;
        Cache::forget(self::KEY);
    }

    /** Reads the table's kit columns and the asked one, with the generation unless this request has it, in one round trip. */
    private function read(?string $connection, string $table, string $column): void
    {
        $keys = array_values(array_unique(array_map(fn (string $name): string => self::KEY.':'.($connection ?? '').'|'.$table.'|'.$name, [...self::COLUMNS, $column])));
        $values = Cache::many($this->generation === null ? [self::KEY, ...$keys] : $keys);
        if ($this->generation === null && is_string($values[self::KEY] ?? null)) {
            $this->generation = $values[self::KEY];
        }
        foreach ($keys as $key) {
            $this->shared[$key] = $values[$key] ?? null;
        }
    }

    /** The generation the column answers carry: one per `migrate`, agreed on by `add()`, so two requests after a migrate share one. */
    private function generation(): string
    {
        if ($this->generation !== null) {
            return $this->generation;
        }
        // Remembered before add() and get(), so nothing they set off makes another; forgotten again if they fail.
        $this->generation = $generation = Str::random(16);
        try {
            if (! Cache::add(self::KEY, $generation, self::TTL)) {
                $this->generation = (string) (Cache::get(self::KEY) ?? $generation);
            }
        } catch (\Throwable $error) {
            $this->generation = null;
            throw $error;
        }

        return $this->generation;
    }
}
