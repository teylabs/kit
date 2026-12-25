<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    computed,
    defineComponent,
    getCurrentInstance,
    inject,
    provide,
    ref,
    type Ref,
} from 'vue';
import HeaderActions from '@/components/Kit/Action/HeaderActions.vue';
import HeaderStatus from '@/components/Kit/Action/HeaderStatus.vue';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import type { HeaderStatus as HeaderStatusValue } from '@/components/Kit/Action/headerSplit';
import EmptyState from '@/components/Kit/Feedback/EmptyState.vue';
import Breadcrumbs from './Breadcrumbs.vue';
import FocusPage from './FocusPage.vue';
import PageTabs from './PageTabs.vue';
import SettingsFrame from './SettingsFrame.vue';

/*
 * The root of every page: in the shell, the trail to it (Breadcrumbs, a small line above the heading, drawn whether or not there is a heading; not when the shell
 * draws the trail as a bar, and not again by a <Page> nested in another), then the header
 * (title, status and actions), then the content, in one column.
 * Tabs: in the shell, a top-level <Page> draws the page's `layout.navigation` (decided on the server: a module's sibling pages from Registry::modulePage(),
 * or a record's sections its ViewModel sets) as PageTabs at its top, above the heading, the current one marked. It draws none when a nested <Page>, when a
 * frame draws the navigation itself (SettingsFrame's sidebar), when the page renders its own <PageTabs> anywhere inside it (a record frame placing its tabs
 * below its header: that PageTabs claims them, so there is one row), or when the Layout shows the SubNav strip (`subNav="strip"`).
 * Header actions: `actions` (server descriptors) render through HeaderActions, split by headerSplit into a filled primary, up to two secondaries and a More menu
 * (only the primary below `sm`); three or fewer with no declared `priority` render through ActionBar exactly as the same descriptors in the slot would. A
 * non-navigating action is emitted as `action` when the page listens, else run (confirmation included). The `actions` slot is the escape hatch: whatever it holds
 * renders as is, after them, with no rule applied. Status: the `status` slot, or the `status` prop ({ state, label }), sits before the actions in a muted polite
 * live region (role="status"), never a button.
 * the width is a boolean prop (`<Page sm>`: `xs`, `sm`, `md`, `lg`, `xl`, or `full`); `full` or no prop is the whole shell, for lists, tables and grids. A page whose content does not
 * grow with data (a form, a settings section, a detail or confirmation page, an empty state, an account or guest page) declares a focused width.
 * The title is `title` when passed, else the page's `layout.title` (the same decision as the breadcrumb and the document title), else its `title` prop
 * (a public page's view model); it is the page's h1 in the app shell and in the PublicShell, and a guest page elsewhere (a GuestShell's card) shows none. The `meta` slot is one line in the head right under the heading (a record's customer, phone, address), part of the header, not the content.
 * `eyebrow` is a small label right above the heading (the dashboard's "Dashboard" over its greeting): a muted overline <p>, not a heading, drawn only with one.
 * `state` swaps the content for the `loading`, `empty` or `error` slot (each has a plain default).
 * Rhythm: the page owns the vertical spacing between its visible direct children (the head, then each block of content) with one gap (`gap-6`), so no child
 * carries an outer margin (`mt-*`, `mb-*`, `space-y-*`). Out-of-flow children (absolute, fixed, a dialog or a portal, hidden) take no gap. `flush` turns the
 * gap off, for a page whose content is one full-bleed child (a workbench, a split pane) that lays itself out. Columns are a PageGrid; a titled region a PageSection.
 */
type PageState = 'ready' | 'loading' | 'empty' | 'error';

const props = withDefaults(
    defineProps<{
        xs?: boolean;
        sm?: boolean;
        md?: boolean;
        lg?: boolean;
        xl?: boolean;
        full?: boolean;
        flush?: boolean;
        title?: string;
        eyebrow?: string;
        heading?: boolean;
        state?: PageState;
        actions?: ActionDescriptor[];
        status?: HeaderStatusValue | null;
    }>(),
    {
        title: undefined,
        eyebrow: undefined,
        heading: true,
        state: 'ready',
        actions: () => [],
        status: null,
    },
);
const emit = defineEmits<{ action: [action: ActionDescriptor] }>();
// Forwarded only when the page listens, so HeaderActions (and ActionBar under it) runs the action itself otherwise.
const instance = getCurrentInstance();
const listeners = computed(() =>
    instance?.vnode.props?.onAction
        ? { onAction: (action: ActionDescriptor) => emit('action', action) }
        : {},
);
const inShell = inject('kit.shell', false);
// In the PublicShell (which provides `kit.public.top`) a public page's heading is its h1 too, as in the app shell; the trail and tabs stay the app shell's.
const inPublic = inject('kit.public.top', null) !== null;
// The trail is drawn once: not when the shell draws it as a bar (the Layout's `breadcrumbs="bar"`), and not by a <Page> inside another (a tabbed frame round each
// tab), which the outer one already drew. A page with a "Back to <parent>" strip (`layout.navigationHeader`: a breakout page, or an account page) has no trail: the strip replaces it, unless the breakout keeps it (`kit.breakout` 'with-trail', the header's `trail`).
const shellTrail = inject<Ref<'page' | 'bar'> | null>(
    'kit.shell.breadcrumbs',
    null,
);
const nested = inject('kit.page', false);
provide('kit.page', true);
// The page's heading is its h1: an EmptyState in it, outside any section, titles itself an h2 (`kit.heading-level`).
provide('kit.heading-level', () => 1);
// The page's tabs (`layout.navigation`): drawn here unless something inside draws them (a <PageTabs> claims them through the outermost <Page>). A claim lasts
// while its PageTabs is mounted: the returned release gives the row back when it unmounts (a `v-if` turned off), so the page never ends up with no tabs.
const claims = ref(0);
const claimed = computed(() => claims.value > 0);
const outerClaim = inject<(() => () => void) | null>('kit.page.tabs', null);
provide(
    'kit.page.tabs',
    nested && outerClaim
        ? outerClaim
        : () => {
              claims.value++;
              let held = true;
              return () => {
                  if (held) claims.value--;
                  held = false;
              };
          },
);
// The page's own tabs claim nothing: they render inside this, which hides the claim.
const OwnTabs = defineComponent({
    setup(_, { slots }) {
        provide('kit.page.tabs', null);
        return () => slots.default?.();
    },
});
const framed = inject('kit.navigation.framed', false);
// SettingsFrame shows the title above its section list on a phone; an h1 with that same text, at any depth, is then read but not shown twice.
const phoneTitle = inject<Ref<string | null> | null>(
    'kit.settings.phone-title',
    null,
);
const subNav = inject<Ref<'tabs' | 'strip'> | null>('kit.shell.subnav', null);
const page = usePage<{
    layout?: {
        title: string;
        navigation?: {
            label: string | null;
            items: {
                label: string;
                url: string;
                current: boolean;
                icon?: string | null;
            }[];
            nested?: boolean;
            sidebar?: boolean;
            variant?: string | null;
        }[];
        width?: 'xs' | 'sm' | 'md' | 'lg' | 'xl' | 'full' | null;
        navigationHeader?: {
            label: string;
            url: string;
            trail?: boolean;
        } | null;
    };
    title?: string;
}>();
const drawsTrail = computed(
    () =>
        inShell &&
        !nested &&
        shellTrail?.value !== 'bar' &&
        (!page.props.layout?.navigationHeader ||
            page.props.layout.navigationHeader.trail === true),
);
// A `nested` group is a nested module's pages (a section's module, Registry::modulePage()): a second row under the first, never merged into it.
// A sidebar module's groups (`sidebar`: Registry::modulePage()'s `group`) are drawn as SettingsFrame's sidebar round the content, never as tabs.
const sidebar = computed(
    () =>
        inShell &&
        !nested &&
        !framed &&
        subNav?.value !== 'strip' &&
        Boolean(page.props.layout?.navigation?.some((group) => group.sidebar)),
);
// Without a sidebar the page's parts stay FocusPage's own children (a pass-through), so its gaps and layout are unchanged.
const PassThrough = (
    _: unknown,
    { slots }: { slots: { default?: () => unknown } },
) => slots.default?.();
const frame = computed(() => (sidebar.value ? SettingsFrame : PassThrough));
const frameProps = computed(() =>
    sidebar.value ? { label: 'Sections', select: true } : {},
);
const rows = (nestedRow: boolean) =>
    inShell &&
    !nested &&
    !framed &&
    !claimed.value &&
    !sidebar.value &&
    subNav?.value !== 'strip'
        ? (page.props.layout?.navigation ?? [])
              .filter((group) => Boolean(group.nested) === nestedRow)
              .flatMap((group) =>
                  group.items.map((item) => ({
                      href: item.url,
                      label: item.label,
                      current: item.current,
                      icon: item.icon ?? null,
                  })),
              )
        : [];
const tabs = computed(() => rows(false));
const childTabs = computed(() => (tabs.value.length ? rows(true) : []));
const childLabel = computed(
    () =>
        page.props.layout?.navigation?.find((group) => group.nested)?.label ??
        'Sections',
);
// A top-level module that opts into pills (Registry::moduleVariant()) draws its own row as pills; underline tabs otherwise. The dashboard's top row is
// pills by default, with a select on phones (`phone-select`), so the home page never opens on a second underline row.
const dashboard = computed(() => page.component === 'Workspace/Dashboard/Page');
const tabsVariant = computed(() =>
    dashboard.value ||
    page.props.layout?.navigation?.find((group) => !group.nested)?.variant ===
        'secondary'
        ? 'secondary'
        : undefined,
);
const tabsLabel = computed(
    () =>
        page.props.layout?.navigation?.find(
            (group) => group.label && !group.nested,
        )?.label ?? 'Sections',
);
// No visible heading but the page draws its tabs: the header's actions and status sit at the tab row's end instead of on a row of their own.
const actionsOnTabs = computed(
    () => tabs.value.length > 0 && !headingText.value,
);
const headingText = computed(() =>
    (inShell || inPublic) && props.heading
        ? (props.title ?? page.props.layout?.title ?? page.props.title ?? '')
        : '',
);
// The shell already shows this title below md (SettingsFrame's phone title): the heading is read but not shown, and below sm, with no meta line, its block
// drops out of the wrapping header (display: contents), so it takes no empty row and no row gap above the actions.
const headingHidden = computed(
    () => phoneTitle?.value != null && phoneTitle.value === headingText.value,
);
// One width at most: more than one is a mistake, warned about in development. The first focused width given wins; `full`, or none, is the whole shell.
if (
    import.meta.env?.DEV &&
    [props.xs, props.sm, props.md, props.lg, props.xl, props.full].filter(
        Boolean,
    ).length > 1
) {
    console.warn('<Page>: set one width at most (xs, sm, md, lg, xl or full).');
}
// A width prop wins; without one, a module's tab page takes its module's width (Registry::moduleWidth(), `layout.width`), so sibling tabs match.
const size = computed(() =>
    props.full
        ? 'full'
        : ((['xs', 'sm', 'md', 'lg', 'xl'] as const).find(
              (name) => props[name],
          ) ??
          (inShell && !nested ? page.props.layout?.width : null) ??
          'full'),
);
</script>
<template>
    <FocusPage
        :size="size"
        :class="flush ? undefined : 'flex flex-col gap-6'"
        :data-flush="flush || undefined"
        data-slot="page"
    >
        <component :is="frame" v-bind="frameProps">
            <OwnTabs v-if="tabs.length"
                ><div
                    v-if="childTabs.length"
                    class="flex flex-col print:hidden"
                    data-page-module-rows
                >
                    <PageTabs
                        :tabs="tabs"
                        :label="tabsLabel"
                        :variant="tabsVariant"
                        :phone-select="dashboard"
                        data-page-module-tabs
                    />
                    <PageTabs
                        :tabs="childTabs"
                        :label="childLabel"
                        variant="secondary"
                        data-page-module-child-tabs
                    />
                </div>
                <PageTabs
                    v-else
                    class="print:hidden"
                    :tabs="tabs"
                    :label="tabsLabel"
                    :variant="tabsVariant"
                    :phone-select="dashboard"
                    data-page-module-tabs
                    ><template
                        v-if="
                            actionsOnTabs &&
                            ($slots.actions ||
                                $slots.status ||
                                status ||
                                actions.length)
                        "
                        #actions
                        ><HeaderStatus v-if="$slots.status"
                            ><slot name="status" /></HeaderStatus
                        ><HeaderStatus
                            v-else-if="status"
                            :status="status" /><HeaderActions
                            v-if="actions.length"
                            :actions="actions"
                            v-bind="listeners" /><slot
                            name="actions" /></template></PageTabs
            ></OwnTabs>
            <div
                v-if="
                    drawsTrail ||
                    headingText ||
                    $slots.meta ||
                    (!actionsOnTabs &&
                        ($slots.actions ||
                            $slots.status ||
                            status ||
                            actions.length))
                "
                class="flex flex-col gap-2"
                data-slot="page-head"
            >
                <Breadcrumbs v-if="drawsTrail" />
                <div
                    v-if="
                        headingText ||
                        (!actionsOnTabs &&
                            ($slots.actions ||
                                $slots.status ||
                                status ||
                                actions.length)) ||
                        $slots.meta
                    "
                    class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 sm:flex-nowrap"
                    data-slot="page-header"
                >
                    <div
                        v-if="headingText || $slots.meta"
                        :class="[
                            'flex min-w-0 flex-col gap-1 sm:flex-1',
                            headingHidden && !$slots.meta && 'max-sm:contents',
                        ]"
                        data-slot="page-title-block"
                    >
                        <p
                            v-if="eyebrow && headingText"
                            :class="[
                                'text-muted-foreground text-xs font-medium tracking-wide uppercase',
                                headingHidden && 'max-md:sr-only',
                            ]"
                            data-slot="page-eyebrow"
                        >
                            {{ eyebrow }}
                        </p>
                        <h1
                            v-if="headingText"
                            data-slot="page-heading"
                            :title="headingText"
                            :class="[
                                'font-display line-clamp-1 min-w-0 text-2xl font-(weight:--font-display-weight) tracking-tight break-words sm:text-3xl',
                                headingHidden && 'max-md:sr-only',
                            ]"
                        >
                            {{ headingText }}
                        </h1>
                        <div
                            v-if="$slots.meta"
                            class="text-muted-foreground text-sm"
                            data-slot="page-meta"
                        >
                            <slot name="meta" />
                        </div>
                    </div>
                    <div
                        v-if="
                            $slots.actions ||
                            $slots.status ||
                            status ||
                            actions.length
                        "
                        class="flex items-center gap-2 max-sm:w-full max-sm:flex-wrap sm:shrink-0"
                        data-slot="page-header-actions"
                    >
                        <HeaderStatus v-if="$slots.status"
                            ><slot name="status" /></HeaderStatus
                        ><HeaderStatus
                            v-else-if="status"
                            :status="status"
                        /><HeaderActions
                            v-if="actions.length"
                            :actions="actions"
                            v-bind="listeners"
                        /><slot name="actions" />
                    </div>
                </div>
            </div>
            <div
                v-if="state === 'loading'"
                role="status"
                aria-live="polite"
                data-slot="page-loading"
            >
                <slot name="loading"
                    ><p class="text-muted-foreground text-sm">Loading…</p></slot
                >
            </div>
            <div v-else-if="state === 'empty'" data-slot="page-empty">
                <slot name="empty"
                    ><EmptyState compact align="start" title="Nothing here yet"
                /></slot>
            </div>
            <div
                v-else-if="state === 'error'"
                role="alert"
                data-slot="page-error"
            >
                <slot name="error"
                    ><p class="text-destructive-text text-sm">
                        Something went wrong.
                    </p></slot
                >
            </div>
            <slot v-else />
        </component>
    </FocusPage>
</template>
