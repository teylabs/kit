<?php

namespace Tey\Kit\Features\Core\Tables;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\Enums\SortDirection;
use Spatie\QueryBuilder\QueryBuilder;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Data\TableColumn;
use Tey\Kit\Features\Core\Data\TableData;
use Tey\Kit\Features\Core\Data\TableFilter;
use Tey\Kit\Features\Core\Data\TablePagination;
use Tey\Kit\Features\Core\Data\TableSort;

/**
 * The server side of a DataTable for a page that owns its own query: columns, a search, filters and a default sort, declared once. Only what is declared is
 * honoured; an unknown sort or filter is spatie/laravel-query-builder's 400, never silently ignored. State is `?sort=-name&filter[search]=x&filter[role]=y&page=2&per_page=25`
 * (the per-page is capped). A filter with a label and options is shown in the IndexToolbar, and a value outside its options is a 400 too; bulk actions make the
 * rows selectable (their handler reads the ids with TableSelection). Pages whose rows come from a package that already builds a TableData (the People index) do not need this.
 * A page past the last (a bookmarked page, or rows deleted since) redirects to the last page, keeping the session's flashed data (a toast) for it.
 *
 * @template TModel of Model
 */
final class TableQuery
{
    public const int DEFAULT_PER_PAGE = 25;

    public const int MAX_PER_PAGE = 100;

    /** @var list<TableColumn> */
    private array $columns = [];

    /** @var array<string, string> column key => the SQL column it sorts by */
    private array $sorts = [];

    private ?Closure $search = null;

    /** @var array<string, Closure> */
    private array $filters = [];

    /** @var list<TableFilter> */
    private array $choices = [];

    /** @var list<\Tey\Kit\Features\Core\Data\Action> */
    private array $bulkActions = [];

    /** @var array{variant: 'split'|'overflow'}|null */
    private ?array $rowActions = null;

    private ?string $noun = null;

    private string $defaultSort = '';

    private bool $defaultDescending = false;

    /** @param  Builder<TModel>  $query */
    private function __construct(private Builder $query, private Request $request) {}

    /**
     * @template TFor of Model
     *
     * @param  Builder<TFor>  $query
     * @return self<TFor>
     */
    public static function for(Builder $query, Request $request): self
    {
        return new self($query, $request);
    }

    /**
     * @param  string|null  $sortBy  the SQL column the header sorts by; null is a column that cannot be sorted
     * @param  string|null  $date  a DateTime format: the column holds ISO dates or instants, shown through kit's DateTime
     * @param  string|null  $href  the row key holding the URL this column's cell links to (the row's name); null is no link
     *
     * @return $this
     */
    public function column(string $key, string $label, ?string $sortBy = null, bool $hideable = false, bool $hiddenByDefault = false, ?string $align = null, bool $srOnlyLabel = false, ?string $date = null, ?string $href = null): self
    {
        $this->columns[] = new TableColumn($key, $label, $sortBy !== null, $hideable, $hiddenByDefault, $align, $srOnlyLabel, date: $date, href: $href);
        if ($sortBy !== null) {
            $this->sorts[$key] = $sortBy;
        }

        return $this;
    }

    /**
     * @param  Closure(Builder<TModel>, string): mixed  $search  narrows the query by `filter[search]`
     *
     * @return $this
     */
    public function search(Closure $search): self
    {
        $this->search = $search;

        return $this;
    }

    /**
     * @param  Closure(Builder<TModel>, string): mixed  $apply
     * @param  array<string, string>  $options  value => label; with a label the toolbar shows the filter as a choice of these
     * @param  bool  $multiple  the filter takes several of its options, comma-joined (`filter[rooms]=a,b`); `$apply` receives the comma-joined string, and every
     *                          part must be an option. The IndexToolbar shows only single choices; FilterPopover ticks a multiple one.
     * @param  array<string, string>  $groups  option value => the group heading FilterPopover shows it under
     *
     * @return $this
     */
    public function filter(string $name, Closure $apply, ?string $label = null, array $options = [], bool $multiple = false, array $groups = [], ?string $default = null): self
    {
        if ($options === []) {
            $this->filters[$name] = $apply;
        } else {
            $this->filters[$name] = function ($query, string $value) use ($name, $apply, $options, $multiple) {
                foreach ($multiple ? explode(',', $value) : [$value] as $part) {
                    if (! array_key_exists($part, $options)) {
                        throw InvalidFilterValue::make($name, $value);
                    }
                }

                return $apply($query, $value);
            };
        }
        if ($label !== null) {
            $this->choices[] = new TableFilter($name, $label, array_map(fn ($value, $text) => ['value' => (string) $value, 'label' => $text] + (isset($groups[$value]) ? ['group' => $groups[$value]] : []), array_keys($options), $options), $multiple ? 'multi' : 'select', $default);
        }

        return $this;
    }

    /**
     * What may be done to the selected rows; the action's URL receives `ids[]` (read them with TableSelection). Only declare an action the viewer may take.
     *
     * @return $this
     */
    public function bulk(Action $action): self
    {
        $this->bulkActions[] = $action;

        return $this;
    }

    /**
     * How every row's actions are laid out. `primary` names the action key that is each row's primary, shown as its icon and joined to a chevron menu of the
     * rest (the split shape): every row takes the same shape, so the column lines up; a row without that action shows its menu alone. `variant` `menu` puts every
     * action in the "…" menu; `split` or `overflow` force the earlier shapes, and without any of these RowActions infers one as before. `trigger` `vertical` draws the menu trigger as ⋮ (compact places) in place of ⋯.
     * A page's `<DataTable :row-actions>` wins over this.
     *
     * @param  'split'|'overflow'|'menu'|null  $variant
     * @param  'horizontal'|'vertical'|null  $trigger
     *
     * @return $this
     */
    public function rowActions(?string $variant = null, ?string $primary = null, ?string $trigger = null): self
    {
        if ($variant !== null && ! in_array($variant, ['split', 'overflow', 'menu'], true)) {
            throw new \InvalidArgumentException("Row actions variant must be 'split', 'overflow' or 'menu', not '{$variant}'.");
        }
        if ($trigger !== null && ! in_array($trigger, ['horizontal', 'vertical'], true)) {
            throw new \InvalidArgumentException("Row actions trigger must be 'horizontal' or 'vertical', not '{$trigger}'.");
        }
        if ($primary !== null && trim($primary) === '') {
            throw new \InvalidArgumentException('Row actions primary must name an action key.');
        }
        $this->rowActions = array_filter(['variant' => $variant, 'primary' => $primary, 'trigger' => $trigger], fn ($value) => $value !== null);

        return $this;
    }

    /**
     * The table's record noun, singular and lower case ("member"): a row action's confirmation without a title of its own asks "<Label> this <noun>?"
     * ("Remove this member?"). Without it, "<Label> this item?".
     *
     * @return $this
     */
    public function noun(string $noun): self
    {
        $noun = trim($noun);
        if ($noun === '') {
            throw new \InvalidArgumentException('A table noun is a non-empty word, such as "member".');
        }
        $this->noun = $noun;

        return $this;
    }

    /**
     * `$column` is a column KEY, as passed to column(): the sort runs on the SQL column it was declared with (a key `joinedAt` sorts by `created_at`).
     *
     * @return $this
     */
    public function defaultSort(string $column, bool $descending = false): self
    {
        $this->defaultSort = $column;
        $this->defaultDescending = $descending;

        return $this;
    }

    /** @param  Closure(TModel): array<string, mixed>  $row  the row's values by column key, plus `id` and `actions` */
    public function build(Closure $row): TableData
    {
        // Search and every filter take one value: no delimiter, so `Find, Member` stays one string instead of Spatie's comma-split array. A value that still arrives
        // as an array (`filter[search][]=x`) is invalid input and is ignored, never cast to a string.
        $allowed = [];
        if ($this->search !== null) {
            $allowed[] = AllowedFilter::callback('search', fn ($query, $value) => is_string($value) ? ($this->search)($query, $value) : $query)->delimiter('');
        }
        foreach ($this->filters as $name => $apply) {
            $allowed[] = AllowedFilter::callback($name, fn ($query, $value) => is_string($value) ? $apply($query, $value) : $query)->delimiter('');
        }
        $sorts = array_map(fn (string $key) => AllowedSort::field($key, $this->sorts[$key]), array_keys($this->sorts));
        $builder = QueryBuilder::for($this->query, $this->request)->allowedFilters(...$allowed)->allowedSorts(...$sorts);
        if ($this->defaultSort !== '') {
            // Spatie reads a string default sort as its own column name; the key's declared SQL column is what the sort runs on.
            $builder->defaultSort(AllowedSort::field($this->defaultSort, $this->sorts[$this->defaultSort] ?? $this->defaultSort)->defaultDirection($this->defaultDescending ? SortDirection::Descending : SortDirection::Ascending));
        }
        // Rows tied on the sort column come back in any order on PostgreSQL, and a row can move among its ties after an update. The model's key breaks the tie,
        // in the last sort's direction (ascending with no sort), so the order and its pages hold still. A sort already on the key needs no tie-break.
        $model = $this->query->getModel();
        $orders = $builder->getQuery()->orders ?? [];
        if (array_filter($orders, fn (array $order) => in_array($order['column'] ?? null, [$model->getKeyName(), $model->getQualifiedKeyName()], true)) === []) {
            $builder->orderBy($model->getQualifiedKeyName(), ($orders === [] ? null : end($orders)['direction'] ?? null) === 'desc' ? 'desc' : 'asc');
        }
        $perPage = min(max((int) $this->request->query('per_page', self::DEFAULT_PER_PAGE), 1), self::MAX_PER_PAGE);
        $paginator = $builder->paginate($perPage, ['*'], 'page', max((int) $this->request->query('page', 1), 1));
        // lastPage() is 1 for an empty result, so an empty page past 1 lands on page 1.
        if ($paginator->currentPage() > $paginator->lastPage()) {
            if ($this->request->hasSession()) {
                $this->request->session()->reflash();
            }
            throw new HttpResponseException(new RedirectResponse($this->request->fullUrlWithQuery(['page' => $paginator->lastPage()])));
        }

        $applied = array_map('strval', array_filter(Arr::only((array) $this->request->query('filter', []), ['search', ...array_keys($this->filters)]), fn ($value) => is_string($value) && $value !== ''));
        $requested = is_string($raw = $this->request->query('sort')) ? $raw : '';
        $column = ltrim($requested, '-');
        $sort = isset($this->sorts[$column]) ? new TableSort($column, str_starts_with($requested, '-') ? 'desc' : 'asc') : ($this->defaultSort !== '' ? new TableSort($this->defaultSort, $this->defaultDescending ? 'desc' : 'asc') : null);

        return new TableData(
            array_map($row, $paginator->items()),
            $this->columns,
            $sort,
            $applied['search'] ?? null,
            $applied,
            [],
            new TablePagination($paginator->currentPage(), $paginator->perPage(), $paginator->total(), $paginator->firstItem(), $paginator->lastItem(), $paginator->lastPage()),
            $paginator->total() === 0 ? ($applied === [] ? 'first-use' : 'no-results') : null,
            $this->choices,
            $this->bulkActions,
            $this->rowActions,
            $this->noun,
        );
    }
}
