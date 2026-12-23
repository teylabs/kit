<?php

// Records in $names the name of every index and foreign key the app's migrations build, drop or rename to, so a check can refuse one past MySQL's and
// MariaDB's limit of 64 characters (error 1059). PostgreSQL cuts a longer name to 63 and SQLite keeps it whole, so neither refuses it on its own.
// A generated name counts as much as a given one: dropUnique(['a', 'b']) drops by the name it generates.
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;

return function (Application $app, array &$names): void {
    $app->bind(Blueprint::class, function (Application $app, array $parameters) use (&$names): Blueprint {
        return new class($parameters['connection'], $parameters['table'], $parameters['callback'] ?? null, $names) extends Blueprint
        {
            private array $names;

            public function __construct(Connection $connection, string $table, ?Closure $callback, array &$names)
            {
                parent::__construct($connection, $table, $callback);
                $this->names = &$names;
            }

            public function build()
            {
                parent::build();
                foreach ($this->getCommands() as $command) {
                    $name = $command->name === 'renameIndex' ? $command->to : $command->index;
                    if (is_string($name)) {
                        $this->names[$name] = $this->getTable();
                    }
                }
            }
        };
    });
};
