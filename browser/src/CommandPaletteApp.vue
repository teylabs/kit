<script setup lang="ts">
import { Bell, Building2, CreditCard, KeyRound, Moon, Palette, Plug, Shield, User, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import CommandPalette from '@/components/Kit/Search/CommandPalette.vue';
import { matchesWords, readRecents, rememberRecent, type CommandGroup, type CommandItem, type CommandSource } from '@/components/Kit/Search/commandPalette';

// The command palette prototype (?command-palette, &dark under .dark): (a) a settings home's inline search with recents and shortcuts, and (b) the
// global ⌘K / Ctrl+K / '/' dialog that the header's search field opens, over settings pages, people, records (a fake server with a delay and an
// AbortSignal), actions and help (which throws for "outage", to show the partial notice). All data is synthetic.
if (new URLSearchParams(window.location.search).get('command-palette') === 'dark') document.documentElement.classList.add('dark');

const settings: CommandItem[] = [
    { id: 'profile', label: 'Profile', description: 'Your name, email and photo', url: '/settings/profile', icon: User, keywords: ['name', 'email', 'avatar'] },
    { id: 'password', label: 'Password', description: 'Change your password', url: '/settings/password', icon: KeyRound, keywords: ['security'] },
    { id: 'two-factor', label: 'Two-factor authentication', description: 'Authenticator app and recovery codes', url: '/settings/two-factor', icon: Shield, keywords: ['2fa', 'security', 'mfa'] },
    { id: 'appearance', label: 'Appearance', description: 'Light, dark or system', url: '/settings/appearance', icon: Palette, keywords: ['theme', 'dark'] },
    { id: 'notifications', label: 'Notifications', description: 'Email and in-app alerts', url: '/settings/notifications', icon: Bell },
    { id: 'workspace', label: 'Workspace', description: 'Name, address and logo', url: '/settings/workspace', icon: Building2 },
    { id: 'members', label: 'Members', description: 'Invite and manage people', url: '/settings/members', icon: Users, keywords: ['invite', 'team'] },
    { id: 'billing', label: 'Billing', description: 'Plan, invoices and payment method', url: '/settings/billing', icon: CreditCard, keywords: ['invoice', 'plan'] },
    { id: 'integrations', label: 'Integrations', description: 'Requires an admin', url: '/settings/integrations', icon: Plug, disabled: true },
];
const people: CommandItem[] = ['Ada Okafor', 'Bruno Lindqvist', 'Chen Wei', 'Dana Morales', 'Eitan Shapiro', 'Farah Haddad', 'Gus Pereira', 'Hana Sato'].map((name, i) => ({
    id: `p${i}`,
    label: name,
    description: `${name.split(' ')[0].toLowerCase()}@example.test`,
    meta: ['Owner', 'Admin', 'Member', 'Member', 'Guest', 'Member', 'Admin', 'Member'][i],
    url: `/people/${i + 1}`,
}));
const records: CommandItem[] = Array.from({ length: 40 }, (_, i) => ({
    id: `r${i}`,
    label: `${['Invoice', 'Case', 'Order', 'Quote'][i % 4]} #${1040 + i}`,
    description: ['Acme Studio', 'Northwind', 'Globex', 'Initech', 'Umbrella Labs'][i % 5],
    meta: ['Open', 'Paid', 'Draft', 'Closed'][i % 4],
    url: `/records/${1040 + i}`,
}));
const dark = ref(document.documentElement.classList.contains('dark'));
const actions: CommandItem[] = [
    { id: 'toggle-dark', label: 'Toggle dark mode', icon: Moon, run: () => (dark.value = document.documentElement.classList.toggle('dark')) },
    { id: 'clear-recents', label: 'Clear recent searches', run: () => (localStorage.removeItem(recentsKey), (recents.value = [])) },
];
const help: CommandItem[] = [
    { id: 'h-shortcuts', label: 'Keyboard shortcuts', url: '/help/shortcuts' },
    { id: 'h-import', label: 'Importing people from a spreadsheet', url: '/help/import' },
    { id: 'h-billing', label: 'How billing works', url: '/help/billing' },
];
const local = (items: CommandItem[]) => (term: string) => items.filter((item) => matchesWords(term, [item.label, item.description, item.meta, ...(item.keywords ?? [])]));
// A server: answers after 700ms unless the signal aborts first (the person typed on), as fetch would.
const server = (term: string, signal: AbortSignal) =>
    new Promise<CommandItem[]>((resolve, reject) => {
        const timer = setTimeout(() => resolve(local(records)(term).slice(0, 6)), 700);
        signal.addEventListener('abort', () => (clearTimeout(timer), reject(new DOMException('Aborted', 'AbortError'))));
    });
const recentsKey = 'kit-demo-command-recents';
const recents = ref(readRecents(recentsKey));
const sources: CommandSource[] = [
    { key: 'settings', label: 'Settings', order: 1, search: local(settings) },
    { key: 'people', label: 'People', order: 2, prefix: '@', search: local(people), idle: () => people.slice(0, 3) },
    { key: 'records', label: 'Records', order: 3, prefix: '#', search: server },
    { key: 'actions', label: 'Actions', order: 4, prefix: '>', search: local(actions), idle: () => actions },
    {
        key: 'help',
        label: 'Help',
        order: 5,
        prefix: '?',
        search: (term) => {
            if (term.toLowerCase().includes('outage')) throw new Error('Help is unavailable');
            return local(help)(term);
        },
    },
];
const globalIdle = computed<CommandGroup[]>(() => [
    { key: 'recent', label: 'Recent', items: recents.value },
    { key: 'actions', label: 'Actions', items: actions },
]);
const shortcuts = settings.filter((item) => ['profile', 'members', 'billing', 'two-factor'].includes(item.id));
const settingsIdle = computed<CommandGroup[]>(() => [
    { key: 'recent', label: 'Recent', items: recents.value.filter((recent) => recent.url?.startsWith('/settings')) },
    { key: 'shortcuts', label: 'Shortcuts', items: shortcuts },
]);
const settingsOnly: CommandSource[] = [{ key: 'settings', label: 'Settings', search: local(settings) }];

const chosen = ref('');
const globalOpen = ref(false);
const globalQuery = ref('');
const header = ref<HTMLInputElement>();
let returning = false;
function choose(item: CommandItem): void {
    chosen.value = item.label;
    if (item.url) recents.value = rememberRecent(recentsKey, item);
}
function setOpen(now: boolean): void {
    // Closing returns focus to the header field; that focus must not open the palette again.
    if (!now && document.activeElement !== document.body) returning = true;
    globalOpen.value = now;
    if (!now) setTimeout(() => (returning = false), 50);
}
function headerFocus(): void {
    if (returning) return void (returning = false);
    globalOpen.value = true;
}
</script>
<template>
    <div class="min-h-screen bg-background text-foreground">
        <header class="flex items-center gap-3 border-b border-border px-4 py-2">
            <span class="font-semibold">Acme Studio</span>
            <label class="relative ms-auto w-full max-w-xs">
                <span class="sr-only">Search everything</span>
                <input
                    ref="header"
                    readonly
                    placeholder="Search…"
                    aria-haspopup="dialog"
                    class="h-9 w-full cursor-pointer rounded-md border border-border bg-card px-3 pe-12 text-sm placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-ring"
                    data-header-search
                    @focus="headerFocus"
                    @click="globalOpen = true"
                />
                <kbd class="pointer-events-none absolute end-2 top-1/2 -translate-y-1/2 rounded border border-border bg-muted px-1.5 font-mono text-xs text-muted-foreground">⌘K</kbd>
            </label>
        </header>
        <main class="mx-auto max-w-2xl space-y-6 p-4">
            <div>
                <h1 class="text-xl font-semibold">Settings</h1>
                <p class="text-sm text-muted-foreground">Find a setting, or press ⌘K to search everything.</p>
            </div>
            <CommandPalette label="Search settings" placeholder="Search settings" :sources="settingsOnly" :idle="settingsIdle" @select="choose" />
            <section class="grid gap-2 sm:grid-cols-2">
                <a v-for="item in settings" :key="item.id" :href="item.url" class="rounded-lg border border-border bg-card p-3 text-sm hover:bg-accent" @click.prevent="choose(item)">
                    <span class="block font-medium">{{ item.label }}</span>
                    <span class="block text-muted-foreground">{{ item.description }}</span>
                </a>
            </section>
            <p class="text-sm text-muted-foreground" role="status" data-chosen>{{ chosen ? `Chose ${chosen}` : 'Nothing chosen yet' }}</p>
        </main>
        <CommandPalette
            v-model:query="globalQuery"
            :open="globalOpen"
            presentation="dialog"
            label="Search everything"
            placeholder="Search settings, people, records…"
            :sources="sources"
            :idle="globalIdle"
            @update:open="setOpen"
            @select="choose"
            @submit="(term: string) => (chosen = `All results for “${term}”`)"
        />
    </div>
</template>
