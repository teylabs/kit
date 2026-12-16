import { h, type Component, type FunctionalComponent } from 'vue';

// Under prefers-reduced-motion a panel opens and closes without its slide or zoom: tw-animate-css's enter and exit animations (`animate-in`, `animate-out`)
// are turned off, with !important since the state variants that start them (`data-[state=open]:`) outrank a plain utility. Reka's Presence then mounts and
// unmounts the panel at once.
export const reducedMotion = 'motion-reduce:animate-none!';

// The host's shadcn-vue panel (SheetContent, DropdownMenuContent) with reducedMotion added through its own `cn()`; props, events and slots pass through.
// `defaults` are props the panel gets when the caller passes none of that name, in either case (`collisionPadding` or `collision-padding`).
export function stillWhenReduced<T>(
    base: T,
    defaults: Record<string, unknown> = {},
): T {
    const kebab = (name: string) =>
        name.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`);
    const still: FunctionalComponent<Record<string, unknown>> = (
        props,
        { slots },
    ) =>
        h(
            base as Component,
            {
                ...Object.fromEntries(
                    Object.entries(defaults).filter(
                        ([name]) => !(name in props) && !(kebab(name) in props),
                    ),
                ),
                ...props,
                class: [props.class, reducedMotion],
            },
            slots,
        );
    still.inheritAttrs = false;

    return still as T;
}
