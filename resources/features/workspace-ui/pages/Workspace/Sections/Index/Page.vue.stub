<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { Stack, Page, SectionIcon, SettingsFrame, Input, EmptyState, recentSettings } from '@kit/ui';
// A settings landing page: the registered sections as cards, grouped and in the registry's order; each card is one link (icon, label, a line saying what it holds).
// With `home` (kit.settings.home) it is the settings home instead: the settings sidebar, a search over the sections (the header palette's settings source
// matches the same way: every word in the label, description, group or search words), the sections recently opened on this device, and the app's shortcuts. On a phone the
// sidebar folds behind "All sections", so the search and shortcuts come first.
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.SectionsViewModel>();
// A landing whose first group is named like the page (Account's Account, above its Danger zone; Admin's Admin) doesn't repeat the title as that group's
// heading: the page's h1 heads it. The groups after it keep theirs.
const title = usePage<{ layout?: { title?: string } }>().props.layout?.title;
const headed = (index: number) => !(index === 0 && props.groups[0].label === title);

type Section = (typeof props.groups)[number]['sections'][number] & { group: string };
const sections = computed<Section[]>(() => props.groups.flatMap((group) => group.sections.map((section) => ({ ...section, group: group.label }))));
const term = ref('');
const found = computed(() => {
    const words = term.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    if (!words.length) return [];
    return sections.value.filter((section) => {
        const haystack = `${section.label} ${section.description} ${section.group} ${section.keywords.join(' ')}`.toLowerCase();
        return words.every((word) => haystack.includes(word));
    });
});
// Recently opened, from this device; only sections this page lists, so nothing the viewer may no longer open (or another workspace's) shows.
const recent = ref<Section[]>([]);
onMounted(() => {
    const byPath = new Map(sections.value.map((section) => [new URL(section.url, location.origin).pathname, section]));
    recent.value = recentSettings()
        .map((url) => byPath.get(new URL(url, location.origin).pathname))
        .filter((section): section is Section => section !== undefined)
        .slice(0, 5);
});
const shortcuts = computed(() => props.shortcuts.map((key) => sections.value.find((section) => section.key === key)).filter((section): section is Section => section !== undefined));
// No card sits alone on its row: two to a row from sm, three from xl (a 6-column grid), and where the last row would hold one card, the last cards widen to
// share it. From sm an odd last card spans the row; from xl four cards are two and two, seven are three, two and two, and one card spans the row.
function span(index: number, count: number): string {
    const sm = count % 2 === 1 && index === count - 1 ? 'sm:col-span-2' : '';
    const last = count % 3 === 1 ? 4 : count % 3 === 2 ? 2 : 0;
    const xl = count === 1 ? 'xl:col-span-6' : index >= count - last ? 'xl:col-span-3' : 'xl:col-span-2';
    return `${sm} ${xl}`;
}
</script>
<template>
    <SettingsFrame v-if="home" collapse>
        <Page md>
            <Stack class="gap-8">
                <Stack as="section" class="gap-3" aria-label="Search settings">
                    <Input v-model="term" type="search" :placeholder="`Search ${title ?? 'settings'}`" aria-label="Search settings" autocomplete="off" data-settings-search />
                    <div aria-live="polite">
                        <EmptyState v-if="term.trim() && !found.length" compact icon="search" :level="2" title="No settings match" :body="`Nothing matches “${term.trim()}”. Try another word, or open All sections.`" data-settings-no-match />
                    </div>
                    <ul v-if="found.length" class="grid gap-1" data-settings-results>
                        <li v-for="section in found" :key="section.url">
                            <Link :href="section.url" class="flex gap-3 rounded-md p-2 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                                <SectionIcon :name="section.icon" class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                <span class="flex min-w-0 flex-col">
                                    <span class="text-sm font-medium">{{ section.label }} <span class="font-normal text-muted-foreground">· {{ section.group }}</span></span>
                                    <span class="text-sm text-muted-foreground">{{ section.description }}</span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                </Stack>
                <Stack as="section" class="gap-3" aria-labelledby="settings-recent">
                    <h2 id="settings-recent" class="text-sm font-medium text-muted-foreground">Recently opened</h2>
                    <EmptyState v-if="!recent.length" compact align="start" icon="activity" title="Nothing opened yet" body="The settings pages you open on this device show up here." data-settings-recent-empty />
                    <ul v-else class="grid gap-1" data-settings-recent>
                        <li v-for="section in recent" :key="section.url">
                            <Link :href="section.url" class="flex items-center gap-3 rounded-md p-2 text-sm hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none">
                                <SectionIcon :name="section.icon" class="size-4 shrink-0 text-muted-foreground" />
                                <span class="font-medium">{{ section.label }}</span>
                                <span class="text-muted-foreground">{{ section.group }}</span>
                            </Link>
                        </li>
                    </ul>
                </Stack>
                <Stack v-if="shortcuts.length" as="section" class="gap-3" aria-labelledby="settings-shortcuts">
                    <h2 id="settings-shortcuts" class="text-sm font-medium text-muted-foreground">Shortcuts</h2>
                    <ul class="grid gap-3 sm:grid-cols-2" data-settings-shortcuts>
                        <li v-for="(section, index) in shortcuts" :key="section.url" :class="index === shortcuts.length - 1 && shortcuts.length % 2 === 1 ? 'sm:col-span-2' : ''" :data-section="section.key">
                            <Link :href="section.url" class="flex h-full gap-3 rounded-lg border border-border bg-card p-4 text-card-foreground transition-colors hover:border-ring hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" data-settings-card>
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground"><SectionIcon :name="section.icon" /></span>
                                <span class="flex min-w-0 flex-col">
                                    <span class="text-sm font-medium">{{ section.label }}</span>
                                    <span class="text-sm text-muted-foreground">{{ section.description }}</span>
                                </span>
                            </Link>
                        </li>
                    </ul>
                </Stack>
            </Stack>
        </Page>
    </SettingsFrame>
    <Page v-else md>
        <Stack class="gap-8">
        <p v-if="!groups.length" class="text-sm text-muted-foreground">There is nothing to set up here yet.</p>
        <Stack v-for="(group, groupIndex) in groups" :key="group.label" as="section" class="gap-3" :aria-label="group.label">
            <h2 v-if="headed(groupIndex)" class="text-sm font-medium text-muted-foreground" data-section-group-heading>{{ group.label }}</h2>
            <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
                <li v-for="(section, index) in group.sections" :key="section.url" :class="span(index, group.sections.length)" :data-section="section.key">
                    <Link :href="section.url" class="flex h-full gap-3 rounded-lg border border-border bg-card p-4 text-card-foreground transition-colors hover:border-ring hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none" data-settings-card>
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground"><SectionIcon :name="section.icon" /></span>
                        <span class="flex min-w-0 flex-col">
                            <span class="flex items-center gap-2 text-sm font-medium">{{ section.label }}<span v-if="section.badge" class="rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground" data-planned-tag>{{ section.badge }}</span></span>
                            <span class="text-sm text-muted-foreground">{{ section.description }}</span>
                        </span>
                    </Link>
                </li>
            </ul>
        </Stack>
        </Stack>
    </Page>
</template>
