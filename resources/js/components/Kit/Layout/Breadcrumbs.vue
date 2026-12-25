<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight, Ellipsis, House } from '@lucide/vue';
import { computed } from 'vue';
import MiddleTruncate from '@/components/Kit/Data/MiddleTruncate.vue';
import Dropdown from '@/components/Kit/Menu/Dropdown.vue';
import DropdownLink from '@/components/Kit/Menu/DropdownLink.vue';

/*
 * The trail to the page, a small line above its heading (as GOV.UK and Polaris place it): the page's ancestors from its `layout.breadcrumbs` (gretel's trail, mapped
 * once on the server), the current page left out because its heading names it. The root is a home icon named by the workspace (or the product). A page with no
 * ancestors (the home page itself) keeps the line's height as an aria-hidden spacer, so a heading sits at the same height on every page. <Page> renders it in the
 * shell; a page without <Page> renders it itself, above its own heading. `crumbs` overrides the page's trail.
 * `bar` is the shell's full-width trail bar (the Layout's `breadcrumbs="bar"`): the whole trail, the current page included as its last crumb (a link to itself,
 * marked aria-current and in the foreground colour), and no spacer, since the bar keeps its own height.
 * The trail clips (a long one is cut, not wrapped), so it pads itself 4px on every side and takes the 4px back as a negative margin: a crumb's 2px focus ring
 * draws whole inside the clip, and the line sits where it would without the room.
 * On a phone (below `sm`) a trail of more than three crumbs keeps its first and its last two and folds the ones between into a … menu (the kit's Dropdown),
 * named by how many it holds, so each crumb keeps its width rather than every crumb being cut short; from `sm` every crumb shows and the menu doesn't.
 */
type Crumb = {
    label: string;
    url: string | null;
    home: boolean;
    current: boolean;
    title?: string | null;
};
const props = defineProps<{ crumbs?: Crumb[]; bar?: boolean }>();
const page = usePage<{ layout?: { breadcrumbs?: Crumb[] } }>();
const ancestors = computed(() =>
    (props.crumbs ?? page.props.layout?.breadcrumbs ?? []).filter(
        (crumb) => props.bar || !crumb.current,
    ),
);
// The crumbs a phone folds: all but the first and the last two, once there are more than three.
const folded = computed(() =>
    ancestors.value.length > 3 ? ancestors.value.slice(1, -2) : [],
);
const isFolded = (index: number) =>
    folded.value.length > 0 && index > 0 && index < ancestors.value.length - 2;
</script>
<template>
    <nav
        v-if="ancestors.length"
        aria-label="Breadcrumb"
        :class="
            bar
                ? '-m-1 flex min-w-0 flex-1 items-center overflow-hidden p-1'
                : '-m-1 box-content flex h-5 min-w-0 items-center overflow-hidden p-1'
        "
        :data-slot="bar ? 'breadcrumbs-bar' : 'breadcrumbs'"
    >
        <ol
            class="text-muted-foreground flex min-w-0 items-center gap-1 text-sm whitespace-nowrap"
        >
            <template v-for="(crumb, index) in ancestors" :key="index">
                <li
                    v-if="index === 1 && folded.length"
                    class="flex shrink-0 items-center gap-1 sm:hidden"
                    data-breadcrumb-folded
                >
                    <ChevronRight
                        class="size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    <Dropdown
                        align-left
                        :aria-label="`Show ${folded.length} more ${folded.length === 1 ? 'page' : 'pages'} in the trail`"
                        class="hover:text-foreground focus-visible:ring-ring h-5 rounded-md px-0.5 focus-visible:ring-2 focus-visible:outline-none"
                        data-breadcrumb-more
                    >
                        <template #trigger
                            ><Ellipsis class="size-4" aria-hidden="true"
                        /></template>
                        <DropdownLink
                            v-for="(hidden, at) in folded"
                            :key="at"
                            :href="hidden.url ?? '#'"
                            >{{ hidden.label }}</DropdownLink
                        >
                    </Dropdown>
                </li>
                <li
                    :class="[
                        'flex items-center gap-1',
                        crumb.home ? 'shrink-0' : 'min-w-0',
                        isFolded(index) && 'max-sm:hidden',
                    ]"
                >
                    <ChevronRight
                        v-if="index > 0"
                        class="size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    <Link
                        v-if="crumb.home"
                        :href="crumb.url ?? '#'"
                        :aria-label="crumb.label"
                        :aria-current="crumb.current ? 'page' : undefined"
                        class="hover:text-foreground focus-visible:ring-ring inline-flex size-5 items-center justify-center rounded-md focus-visible:ring-2 focus-visible:outline-none"
                        data-breadcrumb-home
                        ><House class="size-4" aria-hidden="true"
                    /></Link>
                    <Link
                        v-else-if="crumb.current || crumb.label.length <= 24"
                        :href="crumb.url ?? '#'"
                        :aria-current="crumb.current ? 'page' : undefined"
                        :class="crumb.current && 'text-foreground'"
                        class="hover:text-foreground focus-visible:ring-ring block max-w-48 min-w-0 truncate rounded-sm hover:underline focus-visible:ring-2 focus-visible:outline-none"
                        :title="crumb.title || crumb.label"
                        >{{ crumb.label }}</Link
                    >
                    <!-- A long label (a record name) is cut in the middle so it keeps its end; a short one is end-cut as before, since no middle cut fits a narrow box. A hidden sizer holds the link at the whole label's width plus 2px for sub-pixel rounding (up to max-w-48), so a cut never narrows its own box. -->
                    <Link
                        v-else
                        :href="crumb.url ?? '#'"
                        class="hover:text-foreground focus-visible:ring-ring grid max-w-48 min-w-0 rounded-sm hover:underline focus-visible:ring-2 focus-visible:outline-none"
                        :title="crumb.title || crumb.label"
                        ><span
                            aria-hidden="true"
                            class="col-start-1 row-start-1 h-0 overflow-hidden pe-0.5 whitespace-nowrap select-none"
                            >{{ crumb.label }}</span
                        ><MiddleTruncate
                            class="col-start-1 row-start-1"
                            :value="crumb.label"
                            :min-tail="
                                Math.min(12, Math.floor(crumb.label.length / 2))
                            "
                    /></Link>
                </li>
            </template>
        </ol>
    </nav>
    <div
        v-else-if="!bar"
        aria-hidden="true"
        class="h-5"
        data-slot="breadcrumbs-spacer"
    />
</template>
