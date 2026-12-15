# Money and percent

`<InputNumber>` takes money and percentages as exact strings, and `<Amount>` shows the same strings back. Both are part of core and exported from the kit barrel. Neither needs a library: the locale's grouping, decimal separator and symbol placement come from the browser's `Intl`.

```vue
<script setup lang="ts">
import { Amount, InputNumber } from '@kit/ui';
</script>

<template>
    <InputNumber name="price" label="Price" kind="money" currency="CAD" />
    <InputNumber name="discount" label="Discount" kind="percent" :scale="1" />
    <Amount :value="invoice.total" kind="money" currency="CAD" negative="parentheses" />
    <Amount :value="invoice.tax_rate" kind="percent" />
</template>
```

- **What is submitted.** A hidden control carries the canonical string. Money is in integer minor units of the currency (`"123450"` is $1,234.50 in CAD; `"1234"` is ¥1,234). A percentage is in **percentage points** at a fixed `scale` (default 2): `"12.50"` is 12.5 %. It is never a fraction, so typing `0.125` means 0.125 %, not 12.5 %. A value with more places than the scale is refused, never rounded.
- **Currency.** Pass `currency` (ISO 4217), or set `kit.currency` (`KIT_CURRENCY`) for the whole app; the kit shares it with every page as `kitNumber`. With neither, money shows no symbol and uses two decimals, and in development the input warns. The kit never guesses a currency.
- **Locale.** `locale`, else the app locale (shared as `kitNumber.locale`), else the browser's language, else en-CA. Typing accepts the locale's decimal separator and `.`. Grouping is applied on blur, never while typing, so the caret doesn't jump. `fr-CA` reads `1 234,56` and puts the symbol after the number.
- **The symbol.** It sits outside the editable text, before or after the number as the locale places it (`$` before in en-CA, `$` after in fr-CA, `%` after). It's decoration, hidden from assistive technology, so the input's accessible name ends with the unit instead ("Price, CAD", "Discount, percent", "For, minutes") while the visible label stays the one you passed ("Price"): the unit shows once, in the box. A `unit` or `suffix` of your own replaces both; an `aria-label` of your own replaces the name.
- **Negatives.** Allowed with `signed`. `negative="parentheses"` shows the accounting form after blur, `(1,234.50)`, and parentheses are accepted when typed or pasted. `Amount` keeps the parentheses visual and says "negative" to screen readers.
- **Amount.** It renders the canonical string with the locale's symbol in tabular figures (`tabular-nums`), so a column of amounts lines up. Empty or null renders nothing. Other attributes (`class`, `data-*`) pass to the span.

## A money amount bound to a model: InputMoney

`InputNumber kind="money"` is a whole labelled field that posts a canonical string under `name`. For a cents column held in page state, such as an invoice line's amount, use `InputMoney`: a bare control whose `v-model` is an integer of minor units (or `null`), so it can sit label-less in a line row.

```vue
<InputMoney v-model="line.amount_cents" :aria-label="`Amount for ${line.description}`" currency="CAD" class="w-32" />
<Field id="deposit" label="Deposit" label-hidden>
    <InputMoney id="deposit" v-model="form.deposit_cents" currency="CAD" />
</Field>
```

- **Naming.** Give it an `aria-label`, or put it in a `Field` with `label-hidden` so the label stays its name without showing.
- **Typing.** `1,234.5` writes `123450` as it is typed, and the text isn't reformatted under the cursor. On blur a valid amount shows in the locale's form (`1,234.50`). A new model from outside, such as a reload or a computed total, rewrites the text; the same value doesn't.
- **Never rounded.** Text it can't read exactly stays on screen, marked `aria-invalid` with the reason as the input's validity message ("Use at most 2 decimal places.", "Enter a valid number.", "Enter a positive number." without `signed`, "Enter a smaller amount." past a safe integer). The model keeps its last valid value.
- **Empty.** An empty field writes `empty`, `null` by default; pass `:empty="0"` for an amount that is never blank.
- **Currency, locale and negatives** are InputNumber's: `currency` and `locale` default to `kitNumber`, the currency decides the minor unit (yen has none), and `signed` allows `-`, `−` and `(25)`.
- **Posting.** With `name`, a hidden input posts the minor units. Other attributes land on the input, and a locked `LockedForm` makes it read-only.

The browser job (`?input-money`) covers typing, blur, each refusal staying on screen and uncommitted, yen, accounting negatives, the hidden Field label, `empty`, an outside value, the posted cents and axe. `typecheck/fixtures/InputMoney.vue` binds it to `number` and `number | null` models.

`composer test:js` (`tests/js/number.test.mjs`) covers the codec: percentage points, refusing `0.125` at scale 2, locale affixes, accounting negatives, no guessed currency and the `kitNumber` defaults. The adoption inventory's `form.money-percent` surface counts an `InputNumber` only when its `kind` is literally `money` or `percent`, so plain number inputs aren't evidence.
