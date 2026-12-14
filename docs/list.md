# List and ListRow

Divided rows, in place of a hand-bordered `<ul class="rounded-md border">`. Inside a kit card (Card, SettingsSection, ConnectionCard, DetailSection, FormCard, a widget) a List draws only its dividers; straight on the page ground it draws its own card (`bg-card rounded-xl border`). Never a card inside a card.

ListRow: `title` and `description` (or the default slot), a `#meta` slot (a Badge, a date) and descriptor `actions` at the end. `label` names the List. `url` links the title to its record: an Inertia Link in the ink tone, underlined on hover, as WidgetRow's title is.

A setting row takes a switch. `v-model:on` draws an InputSwitch between the text and the actions, with its visible On/Off beside it and named by the row's `title` (`aria-labelledby`, so give the row a `title` rather than the default slot); `switch-disabled` leaves it unchangeable, and `switch-readonly` shows the state in words instead (an On or Off Badge, no control), for a viewer who may not switch it. The `#control` slot puts any other control in that place instead. `menu` takes the row's server actions as RowActions, a ⋮ menu drawn last ("Actions for <title>", a destructive one confirmed there, `noun` naming the record in the confirmation). Leave `on` unset (null) and the row is as before. Below `sm` the text takes the line and meta, switch and menu sit on a line under it, at the end; a plain row is unchanged.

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

A row's text takes whatever its switch, `#control`, `menu` and `actions` leave, so they stay on the title's line at any width, at the end; at 390px a long title or description wraps beside them instead. They sit at the top of the row, level with the title's line, so in a tall row (a code panel under the name) they stay by the name. On a phone the `meta` slot goes onto a line of its own under the text, at the end, and `actions` take at most half the row (past that the ActionBar keeps its main action and puts the rest behind its ⌄).

Inside a SortableList, which draws each row's `<li>` itself, give the ListRow `as="div"` so no list item sits inside another (`as` defaults to `li`). A `div` row has no side padding, only `py-3`, so its text keeps its width beside the grip and Move buttons.

`intercept` names `menu` actions the page performs itself, as RowActions' `intercept` does: choosing one emits `act` with the action and makes no visit and asks no confirmation (an inline form, a move, the page's own Dialog). Other menu actions still visit. The `#leading` slot sits before the text, on its first line when the row wraps: a SortableList grip (with `grip-in-slot`) or an icon.

```vue
<SortableList :items="keys" :item-label="(key) => key.name" label="Keys" grip-in-slot :reorder="reorder" :version="version">
    <template #default="{ item, grip, move }">
        <ListRow
            as="div"
            :title="item.name"
            :description="item.meta"
            :on="item.enabled"
            :menu="item.actions"
            :intercept="['edit', 'move-up', 'move-down', 'delete', 'test']"
            noun="key"
            @update:on="(value) => toggle(item, value)"
            @act="(action) => act(item, action, move)"
        >
            <template #leading><SortableHandle :label="grip.label" :disabled="grip.disabled" @keydown="grip.onKeydown" /></template>
        </ListRow>
    </template>
</SortableList>
```

## Read-only switches

A viewer who may read a setting but not change it sees its state, not a dead control. `InputSwitch`'s `readonly` drops the switch and keeps the label (the default slot) and `description`, with the state as a Badge, "On" (success, with a dot) or "Off" (neutral). It submits nothing and takes no focus, so a read-only page has no control that does nothing. ListRow's `switch-readonly` does the same in the row, beside its title and description.

```vue
<InputSwitch id="digest" v-model="digest" name="digest" :readonly="!save" description="A summary each Monday.">Weekly digest</InputSwitch>
<ListRow :title="alert.event_label" :description="alert.delivery" :on="alert.enabled" :switch-readonly="!alert.toggle" />
```

This is different from a locked `LockedForm`, which keeps every control in place, read-only, under one notice: use that for a whole form a viewer may not save, and `readonly` for a switch on its own, such as a list of settings each toggled straight away.

Browser specimen: `?list-sortable` (`&dark`), with `KIT_LIST_SORTABLE_SCREENSHOT=<path prefix>` saving each scheme at 1280 and 390px.

Browser specimen: `?list-switch` (`&dark`), with `KIT_LIST_SWITCH_SCREENSHOT=<path prefix>` saving each scheme at 1280 and 390px.

Tailwind and the theme tokens only. Browser specimen: `?section-shapes` (`&dark`), with `KIT_SECTION_SHAPES_SCREENSHOT=<path prefix>` saving each scheme at 1440 and 390px.
