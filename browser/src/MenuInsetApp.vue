<script setup lang="ts">
import { ref } from 'vue';
import ButtonGroup from '@/components/Kit/Action/ButtonGroup.vue';
import DropdownAction from '@/components/Kit/Menu/DropdownAction.vue';
import DropdownMenu from '@/components/Kit/Menu/DropdownMenu.vue';
import InlineDropdown from '@/components/Kit/Menu/InlineDropdown.vue';
import ConnectionCard from '@/components/Kit/Layout/ConnectionCard.vue';
import { DropdownMenu as HostMenu, DropdownMenuContent as BarrelContent, DropdownMenuItem as HostItem, DropdownMenuTrigger as HostTrigger } from '@kit/ui';

// Menus near the screen's edges, for run.mjs (?menu-inset, `&dark` for the dark tokens), invented labels: a ConnectionCard whose More actions opens the
// 256px menu (the reported case), a menu-only ButtonGroup flush against the right edge and one flush against the left, a DropdownMenu and an InlineDropdown
// flush right, and the `@kit/ui` barrel's DropdownMenuContent (the shell's user menu and workspace switcher) flush right with `align="start"`. Each row has no side padding, so each trigger touches its edge and only the menu's own inset keeps it off the screen's edge.
const post = (key: string, label: string, extra = {}) => ({ key, label, url: `/connections/3/${key}`, method: 'post', destructive: false, confirm: null, ...extra });
const card = [
    post('reconnect', 'Reconnect'),
    post('replace', 'Replace connection', { menu: true }),
    post('test', 'Test webhook', { menu: true }),
    post('disconnect', 'Disconnect Square', { menu: true, destructive: true }),
];
const rows = [
    { label: 'Edit details', url: '/people/2/edit', method: 'get' },
    { label: 'Make owner', url: '/people/2/owner', method: 'post' },
    { label: 'Revoke access', url: '/people/2/access', method: 'delete', destructive: true },
];
const sort = ref('due');
const sorts = [
    { key: 'due', label: 'Due soonest' },
    { key: 'created', label: 'Newest first' },
    { key: 'title', label: 'Title, A to Z' },
];
</script>
<template>
    <main class="flex min-h-screen flex-col gap-6 bg-background py-4 text-foreground">
        <h1 class="px-4 text-lg font-semibold">Connections</h1>
        <div class="px-4" data-card>
            <ConnectionCard title="Square" description="Front-desk sales come in once each." status="connected" account="Hub café" :actions="card" />
        </div>
        <div class="flex justify-end" data-right>
            <ButtonGroup menu-label="More actions for Ana Lopez">
                <template #menu><DropdownAction v-for="action in rows" :key="action.label" :action="action" /></template>
            </ButtonGroup>
        </div>
        <div class="flex justify-start" data-left>
            <ButtonGroup menu-label="More actions for Ben Okafor">
                <template #menu><DropdownAction v-for="action in rows" :key="action.label" :action="action" /></template>
            </ButtonGroup>
        </div>
        <div class="flex justify-end" data-dropdown>
            <DropdownMenu align-left>
                <a href="#edit">Edit project details</a>
                <a href="#archive">Archive project</a>
            </DropdownMenu>
        </div>
        <div class="flex justify-end" data-inline>
            <InlineDropdown v-model="sort" :items="sorts" label="Sort by" subject="Sort cases by" />
        </div>
        <div class="flex justify-end" data-barrel>
            <HostMenu>
                <HostTrigger class="rounded-md border px-3 py-2 text-sm">Workspace</HostTrigger>
                <BarrelContent align="start" class="w-64">
                    <HostItem>Acme Hub</HostItem>
                    <HostItem>Northside Studio</HostItem>
                </BarrelContent>
            </HostMenu>
        </div>
    </main>
</template>
