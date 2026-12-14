<?php

// The server side of the DataTable (TableQuery): sort, search, filter and page state from the query string; an unknown sort or filter is a 400; the per-page
// cap; tabs are not its concern; the empty state is first-use or no-results; a filter's declared options and its bulk actions, and TableSelection failing closed. SQLite memory with a synthetic table, no HTTP kernel.
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\Exceptions\InvalidFilterQuery;
use Spatie\QueryBuilder\Exceptions\InvalidSortQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Tables\InvalidFilterValue;
use Tey\Kit\Features\Core\Tables\TableQuery;
use Tey\Kit\Features\Core\Tables\TableSelection;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function tableCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

class TablePerson extends Model
{
    protected $table = 'people';

    public $timestamps = false;

    protected $guarded = [];
}

$app = new Container;
Container::setInstance($app);
$app->instance('config', new Repository(['query-builder' => require dirname(__DIR__).'/vendor/spatie/laravel-query-builder/config/query-builder.php']));
$capsule = new Capsule($app);
$capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$capsule->setAsGlobal();
$capsule->bootEloquent();
Capsule::schema()->create('people', function ($table): void {
    $table->id();
    $table->string('name');
    $table->string('role');
});
foreach ([['Ana', 'admin'], ['Ben', 'viewer'], ['Cleo', 'viewer'], ['Dara', 'viewer'], ['Eli', 'admin']] as [$name, $role]) {
    TablePerson::create(['name' => $name, 'role' => $role]);
}

$table = function (string $query) use ($app): Tey\Kit\Features\Core\Data\TableData {
    parse_str($query, $parameters);
    $request = Request::create('/people', 'GET', $parameters);
    $app->instance('request', $request);

    return TableQuery::for(TablePerson::query(), $request)
        ->column('name', 'Name', 'name')->column('role', 'Role')->column('actions', 'Actions', align: 'end', srOnlyLabel: true)
        ->search(fn ($q, $value) => $q->where('name', 'like', '%'.addcslashes($value, '%_\\').'%'))
        ->filter('role', fn ($q, $value) => $q->where('role', $value), 'Role', ['admin' => 'Admin', 'viewer' => 'Viewer'])
        ->filter('initial', fn ($q, $value) => $q->where('name', 'like', $value.'%'))
        ->bulk(new Action('Archive', '/people/archive', key: 'archive', destructive: true))
        ->defaultSort('name')
        ->build(fn (TablePerson $person) => ['id' => $person->id, 'name' => $person->name, 'role' => $person->role, 'actions' => []]);
};
$names = fn ($data) => array_column($data->rows, 'name');

tableCheck($names($table('')) === ['Ana', 'Ben', 'Cleo', 'Dara', 'Eli'] && $table('')->sort?->column === 'name' && $table('')->sort->direction === 'asc', 'the default sort is declared and reported');
tableCheck($names($table('sort=-name')) === ['Eli', 'Dara', 'Cleo', 'Ben', 'Ana'] && $table('sort=-name')->sort->direction === 'desc', 'a descending sort reorders the rows and is reported');

// A column KEY that differs from its SQL column: the default sort runs on the column it was declared with (spatie alone would sort by the key and fail).
$keyed = function (string $query) use ($app): Tey\Kit\Features\Core\Data\TableData {
    parse_str($query, $parameters);
    $request = Request::create('/people', 'GET', $parameters);
    $app->instance('request', $request);

    return TableQuery::for(TablePerson::query(), $request)->column('displayName', 'Name', 'name')->defaultSort('displayName', descending: true)
        ->build(fn (TablePerson $person) => ['id' => $person->id, 'displayName' => $person->name]);
};
tableCheck(array_column($keyed('')->rows, 'displayName') === ['Eli', 'Dara', 'Cleo', 'Ben', 'Ana'] && $keyed('')->sort?->column === 'displayName' && $keyed('')->sort->direction === 'desc', 'a default sort by a key sorts by its declared SQL column (displayName → name), descending');
tableCheck(array_column($keyed('sort=displayName')->rows, 'displayName') === ['Ana', 'Ben', 'Cleo', 'Dara', 'Eli'], 'a requested sort by the key still wins over the default');

// Past the last page: a redirect to the last page, with the session's flashed data (a toast) kept for it.
$session = new Illuminate\Session\Store('test', new Illuminate\Session\ArraySessionHandler(60));
$session->flash('toast', ['message' => 'Archived']);
$session->ageFlashData();
$past = Request::create('/people', 'GET', ['per_page' => '2', 'page' => '9', 'filter' => ['role' => 'viewer']]);
$past->setLaravelSession($session);
$app->instance('request', $past);
try {
    TableQuery::for(TablePerson::query(), $past)->column('name', 'Name', 'name')->filter('role', fn ($q, $value) => $q->where('role', $value), 'Role', ['admin' => 'Admin', 'viewer' => 'Viewer'])->build(fn (TablePerson $person) => ['id' => $person->id]);
    throw new RuntimeException('a page past the last did not redirect');
} catch (Illuminate\Http\Exceptions\HttpResponseException $redirect) {
    $location = $redirect->getResponse()->headers->get('Location');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $kept);
    tableCheck($redirect->getResponse()->getStatusCode() === 302 && $kept['page'] === '2' && $kept['per_page'] === '2' && $kept['filter']['role'] === 'viewer', 'a page past the last redirects to the last page, keeping the other query state');
    tableCheck(in_array('toast', $session->get('_flash.new', []), true), 'and the flashed toast is kept for the redirected page');
}
// An empty result past page 1 (a filter that now matches nothing, the last row deleted) redirects to page 1 too, rather than showing an empty page 4.
try {
    TableQuery::for(TablePerson::query()->where('name', 'Nobody'), Request::create('/people', 'GET', ['page' => '4', 'filter' => ['role' => 'viewer']]))->column('name', 'Name', 'name')->filter('role', fn ($query, string $value) => $query->where('role', $value))->build(fn (TablePerson $person) => []);
    throw new RuntimeException('an empty table at a high page did not redirect');
} catch (Illuminate\Http\Exceptions\HttpResponseException $redirect) {
    parse_str((string) parse_url((string) $redirect->getResponse()->headers->get('Location'), PHP_URL_QUERY), $kept);
    tableCheck($redirect->getResponse()->getStatusCode() === 302 && $kept['page'] === '1' && $kept['filter']['role'] === 'viewer', 'an empty table at a high page redirects to page 1, keeping the other query state');
}
tableCheck(TableQuery::for(TablePerson::query()->where('name', 'Nobody'), Request::create('/people', 'GET', ['page' => '1']))->column('name', 'Name', 'name')->build(fn (TablePerson $person) => [])->pagination->total === 0, 'an empty table on page 1 renders without a redirect');
// A multiple filter (FilterPopover's multi kind): comma-joined options, each validated; its choice says `multi`, carries each option's group and the default.
$multi = function (string $roles) use ($app): Tey\Kit\Features\Core\Data\TableData {
    $request = Request::create('/people', 'GET', ['filter' => ['roles' => $roles]]);
    $app->instance('request', $request);

    return TableQuery::for(TablePerson::query(), $request)->column('name', 'Name', 'name')->defaultSort('name')
        ->filter('roles', fn ($q, string $value) => $q->whereIn('role', explode(',', $value)), 'Roles', ['admin' => 'Admin', 'viewer' => 'Viewer'], multiple: true, groups: ['admin' => 'Staff', 'viewer' => 'Guests'])
        ->filter('state', fn ($q) => $q, 'State', ['live' => 'Live', 'gone' => 'Gone'], default: 'live')
        ->build(fn (TablePerson $person) => ['id' => $person->id, 'name' => $person->name]);
};
tableCheck(array_column($multi('admin,viewer')->rows, 'name') === ['Ana', 'Ben', 'Cleo', 'Dara', 'Eli'] && array_column($multi('admin')->rows, 'name') === ['Ana', 'Eli'], 'a multiple filter takes comma-joined options as one value');
try {
    $multi('admin,owner');
    tableCheck(false, 'a multiple filter refuses a part outside its options');
} catch (InvalidFilterValue) {
    tableCheck(true, 'a multiple filter refuses a part outside its options');
}
[$rolesChoice, $stateChoice] = $multi('admin')->choices;
tableCheck($rolesChoice->kind === 'multi' && $rolesChoice->options[0] === ['value' => 'admin', 'label' => 'Admin', 'group' => 'Staff'] && $stateChoice->kind === 'select' && $stateChoice->default === 'live' && ! isset($stateChoice->options[0]['group']), 'its choice is kind multi with each option\'s group; a single filter stays a select, with its default');

$plain = fn () => TableQuery::for(TablePerson::query(), Request::create('/people', 'GET'))->column('name', 'Name', 'name');
$described = new Action('Remove', '/c/1/grants/files', 'delete', ariaLabel: 'Remove Files', description: 'Files');
tableCheck($described->description === 'Files' && $described->ariaLabel === 'Remove Files' && $described->label === 'Remove' && (new Action('Remove', '/c/1'))->description === null, 'a row action carries an optional description (shown under its label in the menu), null by default');
tableCheck($plain()->build(fn (TablePerson $person) => ['id' => $person->id])->rowActions === null, 'without rowActions() each row takes RowActions\' default');
tableCheck($plain()->noun('member')->build(fn (TablePerson $person) => ['id' => $person->id])->noun === 'member' && $plain()->build(fn (TablePerson $person) => ['id' => $person->id])->noun === null, 'noun() carries the record noun to the TableData; without it, null');
try {
    $plain()->noun('  ');
    tableCheck(false, 'a blank noun is refused');
} catch (InvalidArgumentException) {
    tableCheck(true, 'a blank noun is refused');
}
tableCheck(in_array('noun', array_filter(['noun'], fn (string $method) => str_contains((string) (new ReflectionMethod(TableQuery::class, $method))->getDocComment(), '@return $this')), true), 'noun() is fluent ($this)');
tableCheck($plain()->rowActions(primary: 'edit', trigger: 'vertical')->build(fn (TablePerson $person) => ['id' => $person->id])->rowActions === ['primary' => 'edit', 'trigger' => 'vertical'], 'rowActions() carries a declared primary and the trigger, and leaves out what was not given');
tableCheck($plain()->rowActions('menu')->build(fn (TablePerson $person) => ['id' => $person->id])->rowActions === ['variant' => 'menu'], 'rowActions() takes the menu variant');
tableCheck((function () use ($plain) { try { $plain()->rowActions(trigger: 'diagonal'); return false; } catch (InvalidArgumentException) { return true; } })(), 'an unknown trigger is refused');
tableCheck($plain()->rowActions(variant: 'split')->build(fn (TablePerson $person) => ['id' => $person->id])->rowActions === ['variant' => 'split'] && $plain()->rowActions('overflow')->build(fn (TablePerson $person) => ['id' => $person->id])->rowActions === ['variant' => 'overflow'], 'rowActions() carries the chosen variant to the TableData');
try {
    $plain()->rowActions('stack');
    tableCheck(false, 'an unknown row actions variant is refused');
} catch (InvalidArgumentException) {
    tableCheck(true, 'an unknown row actions variant is refused');
}
$template = (new ReflectionClass(TableQuery::class))->getDocComment();
tableCheck(str_contains((string) $template, '@template TModel of Model') && str_contains((string) (new ReflectionMethod(TableQuery::class, 'build'))->getDocComment(), 'Closure(TModel)') && str_contains((string) (new ReflectionMethod(TableQuery::class, 'for'))->getDocComment(), '@return self<TFor>')
    && array_filter(['column', 'search', 'filter', 'bulk', 'rowActions', 'defaultSort'], fn (string $method) => ! str_contains((string) (new ReflectionMethod(TableQuery::class, $method))->getDocComment(), '@return $this')) === [], 'TableQuery is generic over its model: for(Builder<TModel>), build(Closure(TModel)), and the fluent methods keep it ($this)');
tableCheck($names($table('filter[search]=a')) === ['Ana', 'Dara'] && $table('filter[search]=a')->search === 'a', 'search narrows the rows and is echoed back');
tableCheck($names($table('filter[role]=admin')) === ['Ana', 'Eli'] && $table('filter[role]=admin')->filters === ['role' => 'admin'], 'a declared filter narrows the rows and is echoed back');
tableCheck($names($table('per_page=2&page=2')) === ['Cleo', 'Dara'] && $table('per_page=2&page=2')->pagination->lastPage === 3 && $table('per_page=2&page=2')->pagination->from === 3 && $table('per_page=2&page=2')->pagination->to === 4 && $table('per_page=2&page=2')->pagination->total === 5, 'a page carries its range and total');
tableCheck($table('per_page=9999')->pagination->perPage === 100 && $table('per_page=0')->pagination->perPage === 1, 'the per-page is capped between 1 and 100');
tableCheck($table('')->choices[0]->key === 'role' && $table('')->choices[0]->options === [['value' => 'admin', 'label' => 'Admin'], ['value' => 'viewer', 'label' => 'Viewer']] && count($table('')->choices) === 1, 'a labelled filter is a toolbar choice with its options; an unlabelled one is honoured but not shown');
tableCheck($names($table('filter[initial]=C')) === ['Cleo'], 'an unlabelled filter still narrows the rows');
tableCheck(count($table('')->bulkActions) === 1 && $table('')->bulkActions[0]->key === 'archive', 'bulk actions are carried to the client');
foreach ([['sort=role', InvalidSortQuery::class, 'a column that cannot be sorted'], ['filter[role]=owner', InvalidFilterValue::class, 'a value outside a filter\'s options'], ['sort=secret', InvalidSortQuery::class, 'an undeclared sort'], ['filter[secret]=1', InvalidFilterQuery::class, 'an undeclared filter']] as [$query, $class, $what]) {
    try {
        $table($query);
        throw new RuntimeException($what.' was not refused');
    } catch (Throwable $error) {
        tableCheck($error instanceof $class && $error->getStatusCode() === 400, $what.' is a 400, not ignored');
    }
}
tableCheck($table('filter[search]=zzz')->emptyState === 'no-results' && $table('filter[search]=zzz')->rows === [], 'filters that remove every row are no-results');
Capsule::table('people')->delete();
tableCheck($table('')->emptyState === 'first-use', 'an empty unfiltered table is first-use');
tableCheck(array_map(fn ($column) => [$column->key, $column->sortable], $table('')->columns) === [['name', true], ['role', false], ['actions', false]], 'the columns are declared in order with their sortability');
// The client stub's phone cards label every field after the first column (the card's title) by its visible position, not by :first-child (the label is the first child of every cell).
// Read regardless of formatting: whitespace collapsed, a wrapped attribute value's padding trimmed.
$stub = preg_replace('/="\s*([^"]*?)\s*"/', '="$1"', preg_replace('/\s+/', ' ', file_get_contents(dirname(__DIR__).'/resources/js/components/Kit/Table/DataTable.vue')));
tableCheck(str_contains($stub, 'v-for="(cell, index) in row.getVisibleCells()"') && str_contains($stub, ":class=\"index > 0 && !meta(cell.column).srOnlyLabel ? 'max-sm:inline' : ''\"") && ! str_contains($stub, 'not-first:inline'), 'phone card field labels show by visible column position');

foreach (['Ana', 'Ben', 'Cleo'] as $name) {
    TablePerson::create(['name' => $name, 'role' => 'viewer']);
}
$visible = fn () => TablePerson::query()->where('role', 'viewer');
$ids = TablePerson::query()->orderBy('id')->pluck('id')->all();
$select = fn (mixed $value) => TableSelection::from(Request::create('/people/archive', 'POST', ['ids' => $value]), $visible());
tableCheck($select([$ids[0], (string) $ids[1], $ids[1]])->pluck('name')->sort()->values()->all() === ['Ana', 'Ben'], 'a selection resolves its ids inside the scope, de-duplicated');
$scope = $visible();
TableSelection::from(Request::create('/x', 'POST', ['ids' => [$ids[0]]]), $scope);
tableCheck($scope->count() === 3, 'the scope the handler passes is not narrowed by the selection');
TablePerson::create(['name' => 'Hidden', 'role' => 'admin']);
$hidden = TablePerson::query()->where('name', 'Hidden')->value('id');
foreach ([[[$ids[0], $hidden], 'a selection with a row outside the scope'], [[], 'an empty selection'], [null, 'a missing selection'], [range(1, 101), 'a selection over the cap'], [[['x']], 'a malformed id'], [['a' => $ids[0]], 'ids that are not a list']] as [$value, $what]) {
    try {
        $select($value);
        throw new RuntimeException($what.' was not refused');
    } catch (HttpException $error) {
        tableCheck($error->getStatusCode() === 422, $what.' refuses the whole request (422)');
    }
}
// Commas and arrays: search and filters take one value, so a comma never splits it (Spatie's default ',' delimiter turned `Find, Member` into an array and a 500),
// and an array smuggled in as a value is ignored rather than cast to a string.
$comma = TablePerson::create(['name' => 'Find, Member', 'role' => 'viewer']);
$survives = function (string $query, string $message) use ($table): ?Tey\Kit\Features\Core\Data\TableData {
    try {
        return $table($query);
    } catch (Throwable $error) {
        tableCheck(false, $message.' (threw '.$error::class.': '.$error->getMessage().')');
    }
};
tableCheck($names($survives('filter[search]=Find, Member', 'a search with a comma')) === ['Find, Member'], 'a search with a comma finds the row, as one string');
tableCheck($table('filter[search]=Find, Member')->search === 'Find, Member', 'and reports the search as typed');
tableCheck($names($survives('filter[initial]=Find, M', 'a filter value with a comma')) === ['Find, Member'], 'a filter value with a comma reaches the filter whole');
try {
    $table('filter[role]=admin,viewer');
    tableCheck(false, 'a choice filter value with a comma is refused');
} catch (Tey\Kit\Features\Core\Tables\InvalidFilterValue $refused) {
    tableCheck(str_contains($refused->getMessage(), '`admin,viewer`'), 'a choice filter value with a comma is one unknown value, refused as InvalidFilterValue, not split into two choices');
}
$all = count($table('')->rows);
tableCheck(count($survives('filter[search][]=x', 'an array injected into search')->rows) === $all, 'an array injected into search is ignored: every row, no 500');
tableCheck(count($survives('filter[initial][]=A&filter[role][]=admin', 'arrays injected into filters')->rows) === $all, 'arrays injected into filters are ignored');
tableCheck($survives('sort[]=name', 'an array injected into sort') !== null, 'an array injected into sort is no 500');
$comma->delete();

// A column whose cell links the row's name: `href` names the row key holding the URL, sent as the column's `href`; other columns send null.
$linked = TableQuery::for(TablePerson::query()->where('name', 'Ana'), Request::create('/people', 'GET'))->column('name', 'Name', 'name', href: 'url')->column('role', 'Role')
    ->build(fn (TablePerson $person) => ['id' => $person->id, 'name' => $person->name, 'url' => '/people/'.$person->id]);
tableCheck($linked->columns[0]->href === 'url' && $linked->columns[1]->href === null && $linked->rows[0]['url'] === '/people/'.$linked->rows[0]['id'], 'a column href names the row key holding its link; a column without one sends null');

// A stable order: rows tied on the sort column are ordered by the model's key, in the sort's direction (ascending with no sort), so an update never swaps
// them and a page never repeats or skips a tied row. SQLite returns ties in key order anyway, so the emitted ORDER BY is checked too; a descending sort is
// where the tie-break shows in the rows (key descending, where SQLite alone gives key ascending).
class TableOrder extends Model
{
    protected $table = 'orders';

    public $timestamps = false;

    protected $guarded = [];
}
Capsule::schema()->create('orders', function ($table): void {
    $table->id();
    $table->string('pickup');
    $table->string('note');
});
foreach ([[3, '10:00'], [1, '10:00'], [4, '09:00'], [2, '10:00']] as [$id, $pickup]) {
    TableOrder::create(['id' => $id, 'pickup' => $pickup, 'note' => 'new']);
}
$connection = Capsule::connection();
$connection->enableQueryLog();
$orders = function (string $query, bool $default = true) use ($app, $connection): array {
    parse_str($query, $parameters);
    $request = Request::create('/orders', 'GET', $parameters);
    $app->instance('request', $request);
    $connection->flushQueryLog();
    $table = TableQuery::for(TableOrder::query(), $request)->column('id', 'Number', 'id')->column('pickup', 'Pickup', 'pickup');
    $built = ($default ? $table->defaultSort('pickup') : $table)->build(fn (TableOrder $order) => ['id' => $order->id]);
    $select = array_values(array_filter(array_column($connection->getQueryLog(), 'query'), fn (string $sql) => str_contains($sql, 'order by')))[0] ?? '';

    return [array_column($built->rows, 'id'), substr($select, strpos($select, 'order by'))];
};
[$rows, $orderBy] = $orders('');
tableCheck($rows === [4, 1, 2, 3] && str_contains($orderBy, 'order by "pickup" asc, "orders"."id" asc'), 'rows tied on the default sort come back in key order: the ORDER BY ends with the key');
[$rows, $orderBy] = $orders('sort=-pickup');
tableCheck($rows === [3, 2, 1, 4] && str_contains($orderBy, 'order by "pickup" desc, "orders"."id" desc'), 'a descending sort breaks its ties by the key descending, so reversing the sort reverses the rows');
TableOrder::query()->whereKey(1)->update(['note' => 'changed']);
tableCheck($orders('')[0] === [4, 1, 2, 3] && $orders('sort=-pickup')[0] === [3, 2, 1, 4], 'an update to a tied row keeps it in place');
tableCheck([...$orders('per_page=2&page=1')[0], ...$orders('per_page=2&page=2')[0]] === [4, 1, 2, 3], 'pages split the tied rows without repeating or skipping one');
tableCheck($orders('sort=-id')[1] === 'order by "id" desc limit 25 offset 0', 'a sort on the key adds no tie-break');
tableCheck(str_starts_with($orders('', default: false)[1], 'order by "orders"."id" asc'), 'with no sort at all the rows come in key order');

echo "TableQuery checks on SQLite memory; the HTTP and People behaviour are the starter's tests.\n";
