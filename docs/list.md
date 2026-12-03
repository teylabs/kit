# List and ListRow

Divided rows, in place of a hand-bordered `<ul class="rounded-md border">`. Inside a kit card (Card, SettingsSection, ConnectionCard, DetailSection, FormCard, a widget) a List draws only its dividers; straight on the page ground it draws its own card (`bg-card rounded-xl border`). Never a card inside a card.

ListRow: `title` and `description` (or the default slot), a `#meta` slot (a Badge, a date) and descriptor `actions` at the end. `label` names the List.

A setting row takes a switch. `v-model:on` draws an InputSwitch between the text and the actions, with its visible On/Off beside it and named by the row's `title` (`aria-labelledby`, so give the row a `title` rather than the default slot); `switch-disabled` leaves it unchangeable. The `#control` slot puts any other control in that place instead. `menu` takes the row's server actions as RowActions, a ⋮ menu drawn last ("Actions for <title>", a destructive one confirmed there, `noun` naming the record in the confirmation). Leave `on` unset (null) and the row is as before. At 390px the switch and menu keep one line and move under a title too long to share it.

```vue
<List label="Alerts">
    <ListRow
        v-for="alert in alerts"
        :key="alert.id"
        :title="alert.event_label"
        :description="alert.delivery"
        :on="alert.enabled"
        :switch-disabled="!toggleOf(alert)"
        :menu="menuOf(alert)"
        noun="alert"
        @update:on="(value) => toggle(alert, value)"
    />
</List>
```

Inside a SortableList, which draws each row's `<li>` itself, give the ListRow `as="div"` so no list item sits inside another (`as` defaults to `li`). The SortableList keeps its grip, keys and Move buttons; the row keeps its switch and menu.

```vue
<SortableList :items="keys" :item-label="(key) => key.name" label="Keys" :reorder="reorder" :version="version">
    <template #default="{ item }">
        <ListRow as="div" :title="item.name" :description="item.meta" :on="item.enabled" :menu="item.actions" noun="key" @update:on="(value) => toggle(item, value)" />
    </template>
</SortableList>
```

Browser specimen: `?list-sortable` (`&dark`), with `KIT_LIST_SORTABLE_SCREENSHOT=<path prefix>` saving each scheme at 1280 and 390px.

Browser specimen: `?list-switch` (`&dark`), with `KIT_LIST_SWITCH_SCREENSHOT=<path prefix>` saving each scheme at 1280 and 390px.

Tailwind and the theme tokens only. Browser specimen: `?section-shapes` (`&dark`), with `KIT_SECTION_SHAPES_SCREENSHOT=<path prefix>` saving each scheme at 1440 and 390px.
