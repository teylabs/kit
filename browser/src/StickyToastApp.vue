<script setup lang="ts">
import { toast } from 'vue-sonner';
import { usePage } from '@inertiajs/vue3';
import Workbench from '@/components/Kit/Workbench/Workbench.vue';
import Toaster from '@/components/Kit/Feedback/Toaster.vue';
import StickyBar from '@/components/Kit/Layout/StickyBar.vue';
import FormCard from '@/components/Kit/Form/FormCard.vue';
import { reactive } from 'vue';
import type { ActionDescriptor } from '@/components/Kit/Action/actionPlacement';
import type { WorkbenchItem } from '@/components/Kit/Workbench/workbench';

// A filling Workbench (?sticky-toast) whose actions bar sits at the viewport's foot by layout, not by scroll, with the shell's Toaster. `position` sets the
// shell's toast position (kitToasts.position, `auto` by default); `header` adds that many pixels of shell above the Workbench, so the bar's foot sits above the
// viewport's (a taller shell header than the Workbench's 8rem allowance). window.kitToast(message) shows a toast; emitted actions land in window.kitEvents.
const query = new URLSearchParams(window.location.search);
const page = usePage<{ kitToasts?: { position?: string } }>();
page.props.kitToasts = { position: query.get('position') ?? 'auto' };
const header = Number(query.get('header') ?? 0);
// `docked`: the host lays the Workbench out itself (`:fill="false"` in its own full-height flex column), so its actions bar ends at the viewport's foot.
const docked = query.has('docked');
// `form`: twelve fields above a scroll-pinned StickyBar, for the covered-focus reveal.
const form = query.has('form');
// `form-card`: a long FormCard whose Save bar is pinned by scroll, with the shell's Toaster (a toast must sit above Save).
const formCard = query.has('form-card');
const cardForm = reactive({ processing: false, isDirty: true, hasErrors: false, recentlySuccessful: false, progress: null, reset() {} });
const events = ((window as unknown as { kitEvents: string[] }).kitEvents = []);
(window as unknown as { kitToast: (message: string) => void }).kitToast = (message) => { toast.success(message); };
const act = (key: string, label: string, extra: Partial<ActionDescriptor> = {}): ActionDescriptor => ({ key, label, url: `#${key}`, method: 'post', ...extra });
const actions: ActionDescriptor[] = [act('duplicate', 'Duplicate'), act('present', 'Present', { priority: 'secondary' }), act('save', 'Save slide', { priority: 'primary' })];
const items: WorkbenchItem[] = ['Slide 1', 'Slide 2'].map((label, index) => ({ id: `s${index + 1}`, label }));
const onAction = (action: ActionDescriptor) => events.push(action.key);
</script>
<template>
    <main v-if="formCard" class="p-4">
        <h1>Settings</h1>
        <form @submit.prevent>
            <FormCard title="General" :form="cardForm" :warn-on-leave="false">
                <input v-for="n in 20" :id="`card-field-${n}`" :key="n" :aria-label="`Field ${n}`" class="block w-full border p-3" />
            </FormCard>
        </form>
        <Toaster />
    </main>
    <main v-else-if="form" class="p-4">
        <h1>Form</h1>
        <div class="space-y-8">
            <input v-for="n in 12" :id="`field-${n}`" :key="n" :aria-label="`Field ${n}`" class="block w-full border p-3" />
        </div>
        <StickyBar><button type="button">Save</button></StickyBar>
    </main>
    <main v-else-if="docked" class="flex h-dvh flex-col overflow-hidden p-4 pb-0">
        <h1>Deck</h1>
        <Workbench workbench-key="sticky-deck" label="Deck" :items="items" current="s1" :actions="actions" :fill="false" class="min-h-0 flex-1" @action="onAction" />
        <Toaster />
    </main>
    <main v-else class="p-4">
        <h1>Deck</h1>
        <div v-if="header" :style="{ height: `${header}px` }" data-tall-header />
        <Workbench workbench-key="sticky-deck" label="Deck" :items="items" current="s1" :actions="actions" @action="onAction" />
        <Toaster />
    </main>
</template>
