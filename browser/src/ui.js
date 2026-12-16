import { defineComponent, h } from 'vue';
import { cn } from 'cn';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, DialogTrigger, DropdownMenuContent as RekaContent, DropdownMenuLabel as RekaLabel, DropdownMenuPortal, DropdownMenuSubContent as RekaSubContent } from 'reka-ui';
import { DropdownMenuCheckboxItem as RekaCheckboxItem, DropdownMenuItem as RekaItem, DropdownMenuItemIndicator as RekaIndicator, DropdownMenuRoot, DropdownMenuSeparator as RekaSeparator, DropdownMenuTrigger as RekaTrigger } from 'reka-ui';

// Stand-ins for the shadcn components the tested kit components import. Menus are reka's own, so a menu opens, takes focus and dismisses as in an app.
const pass = (tag, cls = '') => defineComponent({ inheritAttrs: false, setup: (_, { slots, attrs }) => () => h(tag, { ...attrs, class: [cls, attrs.class] }, slots.default?.()) });
export const Label = pass('label', 'text-sm font-medium');
// Input carries shadcn-vue's own focus and invalid classes, merged through cn() as the host's Input merges them, so the kit Input's focus is read over them.
export const Input = defineComponent({ inheritAttrs: false, props: ['modelValue'], emits: ['update:modelValue'], setup: (p, { attrs, emit }) => () => h('input', { ...attrs, value: p.modelValue, onInput: (e) => emit('update:modelValue', e.target.value), class: cn('h-9 w-full rounded-md border px-3', 'focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-3', 'aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive', attrs.class) }) });
export const Spinner = pass('span');
export const DropdownMenu = DropdownMenuRoot;
export const DropdownMenuTrigger = RekaTrigger;
// shadcn-vue's DropdownMenuItem: reka's item with the host's row classes (a flex row, icon then label, padding, the highlight), so a kit menu row reads as in an app.
export const DropdownMenuItem = defineComponent({
    inheritAttrs: false,
    setup: (_, { slots, attrs }) => () => h(RekaItem, { ...attrs, class: ['relative flex cursor-default items-center gap-2 rounded-sm px-2 py-1.5 text-sm outline-hidden select-none data-highlighted:bg-accent data-highlighted:text-accent-foreground data-disabled:pointer-events-none data-disabled:opacity-50 [&_svg]:shrink-0', attrs.class] }, slots),
});
export const DropdownMenuSeparator = RekaSeparator;
// shadcn-vue's DropdownMenuCheckboxItem: reka's checkbox item (role="menuitemcheckbox", aria-checked) with the check indicator in a left gutter. `select` passes through.
export const DropdownMenuCheckboxItem = defineComponent({
    inheritAttrs: false,
    props: { modelValue: { type: Boolean, default: undefined } },
    setup: (p, { slots, attrs }) => () => h(RekaCheckboxItem, { ...attrs, modelValue: p.modelValue, class: ['relative flex items-center gap-2 py-1.5 pr-2 pl-8 text-sm', attrs.class] }, () => [
        h('span', { class: 'absolute left-2 flex size-3.5 items-center justify-center' }, h(RekaIndicator, null, () => h('span', { 'aria-hidden': 'true', 'data-check-indicator': '' }, '✓'))),
        slots.default?.(),
    ]),
});
// The shell's (shell.html): the menus' content in a portal, and the drawer's sheet as reka's dialog.
export const DropdownMenuContent = defineComponent({ inheritAttrs: false, setup: (_, { slots, attrs }) => () => h(DropdownMenuPortal, null, () => h(RekaContent, { sideOffset: 6, 'data-slot': 'dropdown-menu-content', ...attrs, class: ['z-50 rounded-md border bg-popover p-1 text-popover-foreground shadow-md', attrs.class] }, slots.default)) });
// shadcn-vue's DropdownMenuSubContent: reka's submenu panel in a portal, for the kit barrel's still panels (Overlay/stillPanels.ts).
export const DropdownMenuSubContent = defineComponent({ inheritAttrs: false, setup: (_, { slots, attrs }) => () => h(DropdownMenuPortal, null, () => h(RekaSubContent, { ...attrs, class: ['z-50 rounded-md border bg-popover p-1 text-popover-foreground shadow-md', attrs.class] }, slots.default)) });
export const DropdownMenuLabel = defineComponent({ inheritAttrs: false, setup: (_, { slots, attrs }) => () => h(RekaLabel, { ...attrs, class: ['px-2 py-1.5 text-sm', attrs.class] }, slots.default) });
export const Sheet = DialogRoot;
export const SheetTrigger = DialogTrigger;
export const SheetTitle = DialogTitle;
export const SheetDescription = DialogDescription;
export const SheetClose = DialogClose;
export const SheetContent = defineComponent({ inheritAttrs: false, setup: (_, { slots, attrs }) => () => h(DialogPortal, null, () => [h(DialogOverlay, { class: 'fixed inset-0 z-40 bg-black/40' }), h(DialogContent, { ...attrs, class: ['fixed inset-y-0 right-0 z-50 w-80 bg-background p-4', attrs.class] }, slots.default)]) });
export default Spinner;
