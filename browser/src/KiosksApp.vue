<script setup lang="ts">
import { Plus, RotateCw } from '@lucide/vue';
import { computed, nextTick, reactive, ref } from 'vue';
import CopyButton from '@/components/Kit/Action/CopyButton.vue';
import CollectionCard from '@/components/Kit/Card/CollectionCard.vue';
import Badge from '@/components/Kit/Feedback/Badge.vue';
import Button from '@/components/Kit/Form/Button.vue';
import Field from '@/components/Kit/Form/Field.vue';
import Input from '@/components/Kit/Form/Input.vue';
import Collapsible from '@/components/Kit/Layout/Collapsible.vue';
import List from '@/components/Kit/Layout/List.vue';
import ListRow from '@/components/Kit/Layout/ListRow.vue';
import SettingsSection from '@/components/Kit/Layout/SettingsSection.vue';
import Dialog from '@/components/Kit/Overlay/Dialog.vue';

// A settings page modelled on a host app's Settings › Kiosks (?kiosks, `&dark`; invented copy and data): two CollectionCards, size section at level 2,
// each with its add button in the header's #actions slot and a List of ListRows whose name, badge and place sit in the default slot and whose Revoke is a
// ghost button in #control; then a SettingsSection of desk codes. Host desks' description is the long one (about 776px on one line at 14px), so at 1280px it
// is wider than the card leaves beside the button. `&empty`: no desks or kiosks. `&pairing`: a desk just added, its code shown large in its row.
// Pair a host desk and Add a kiosk open a small form in the card that adds a row; Revoke asks in a Dialog, then folds the row under the toggle.
const query = new URLSearchParams(window.location.search);
type Desk = { id: number; name: string; location: string; state: 'waiting' | 'paired' | 'revoked' | 'expired'; seen?: string };
type Kiosk = { id: number; name: string; location: string; revoked: boolean; seen?: string };
const states = { waiting: ['Waiting for its code', 'warning'], paired: ['Paired', 'success'], revoked: ['Revoked', 'neutral'], expired: ['Code expired', 'neutral'] } as const;
const desks = reactive<Desk[]>(
    query.has('empty')
        ? []
        : [
              ...(query.has('pairing') ? [{ id: 5, name: 'Reception iPad', location: 'Harbour St', state: 'waiting' as const }] : []),
              { id: 1, name: 'Front desk Mac', location: 'Harbour St', state: 'paired', seen: '2 minutes ago' },
              { id: 2, name: 'Community room laptop', location: 'Lantern Hall', state: 'paired', seen: 'yesterday' },
              { id: 3, name: 'Old reception PC', location: 'Harbour St', state: 'revoked' },
              { id: 4, name: 'Loaner laptop', location: 'Lantern Hall', state: 'expired' },
          ],
);
const kiosks = reactive<Kiosk[]>(
    query.has('empty')
        ? []
        : [
              { id: 1, name: 'Front door', location: 'Harbour St', revoked: false, seen: 'just now' },
              { id: 2, name: 'Side entrance', location: 'Lantern Hall', revoked: false, seen: '3 hours ago' },
              { id: 3, name: 'Lobby tablet', location: 'Harbour St', revoked: true },
          ],
);
const pairingId = ref<number | null>(query.has('pairing') ? 5 : null);
const code = 'K7QM-4XPD';
const liveDesks = computed(() => desks.filter((d) => ['waiting', 'paired'].includes(d.state)));
const doneDesks = computed(() => desks.filter((d) => !['waiting', 'paired'].includes(d.state)));
const liveKiosks = computed(() => kiosks.filter((k) => !k.revoked));
const revokedKiosks = computed(() => kiosks.filter((k) => k.revoked));
const addingDesk = ref(false);
const addingKiosk = ref(false);
const deskName = ref('');
const kioskName = ref('');
const deskCard = computed(() => ({
    title: 'Host desks',
    description: 'A shared computer that shows only the host desk, acting for whoever paired it. It stays paired while used every 90 days.',
    state: desks.length || addingDesk.value ? ('ready' as const) : ('empty' as const),
    empty: { title: 'No host desks yet', description: 'Pair the desk computer and it opens straight to the host desk.' },
}));
const kioskCard = computed(() => ({
    title: 'Kiosks',
    description: 'A tablet by the door that signs guests in. Its link signs the device in.',
    state: kiosks.length || addingKiosk.value ? ('ready' as const) : ('empty' as const),
    empty: { title: 'No kiosks yet', description: 'Add one for a tablet by the door.' },
}));
function open(which: 'desk' | 'kiosk') {
    if (which === 'desk') addingDesk.value = true;
    else addingKiosk.value = true;
    nextTick(() => document.querySelector<HTMLInputElement>(`#${which}-name`)?.focus());
}
function pair() {
    const id = Math.max(0, ...desks.map((d) => d.id)) + 1;
    desks.unshift({ id, name: deskName.value.trim() || 'New desk', location: 'Harbour St', state: 'waiting' });
    pairingId.value = id;
    deskName.value = '';
    addingDesk.value = false;
}
function addKiosk() {
    const id = Math.max(0, ...kiosks.map((k) => k.id)) + 1;
    kiosks.unshift({ id, name: kioskName.value.trim() || 'New kiosk', location: 'Harbour St', revoked: false, seen: 'never' });
    kioskName.value = '';
    addingKiosk.value = false;
}
const asking = ref<{ kind: 'desk' | 'kiosk'; id: number; name: string } | null>(null);
const asked = computed({ get: () => asking.value !== null, set: (v: boolean) => { if (!v) asking.value = null; } });
function revoke() {
    const a = asking.value;
    if (!a) return;
    if (a.kind === 'desk') { const d = desks.find((x) => x.id === a.id); if (d) d.state = 'revoked'; if (pairingId.value === a.id) pairingId.value = null; }
    else { const k = kiosks.find((x) => x.id === a.id); if (k) k.revoked = true; }
    asking.value = null;
}
const codes = [{ id: 1, location: 'Harbour St' }, { id: 2, location: 'Lantern Hall' }];
</script>
<template>
    <main class="bg-background text-foreground min-h-screen p-4 sm:p-8">
        <div class="mx-auto flex max-w-[56rem] flex-col gap-6">
            <h1 class="text-2xl font-semibold">Kiosks</h1>
            <CollectionCard :section="deskCard" :level="2" size="section" data-host-desks>
                <template v-if="!addingDesk" #actions>
                    <Button type="button" size="sm" data-pair-desk @click="open('desk')"><Plus class="size-4" aria-hidden="true" />Pair a host desk</Button>
                </template>
                <form v-if="addingDesk" class="bg-muted mb-4 flex flex-col gap-4 rounded-md p-4" data-pair-desk-form @submit.prevent="pair">
                    <p class="text-muted-foreground text-sm">You get a short code. Type it on the desk computer's host desk page.</p>
                    <Field id="desk-name" label="Name"><Input id="desk-name" v-model="deskName" name="name" placeholder="Front desk Mac" /></Field>
                    <div class="flex gap-2">
                        <Button type="submit" size="sm">Get a code</Button>
                        <Button type="button" size="sm" variant="ghost" @click="addingDesk = false">Cancel</Button>
                    </div>
                </form>
                <List v-if="liveDesks.length" label="Host desks">
                    <ListRow v-for="d in liveDesks" :key="d.id" :data-desk-row="d.id">
                        <div class="flex min-w-0 flex-col gap-3">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="font-medium" data-desk-name>{{ d.name }}</span>
                                <Badge :tone="states[d.state][1]" size="sm">{{ states[d.state][0] }}</Badge>
                                <span class="text-muted-foreground text-sm">{{ d.location }}<template v-if="d.seen"> · last seen {{ d.seen }}</template></span>
                            </span>
                            <div v-if="pairingId === d.id" class="bg-muted flex flex-col gap-2 rounded-md p-4" data-desk-pairing>
                                <p class="text-sm">On the desk computer, open <strong>harbour.example.test/desk</strong> and type this code:</p>
                                <p class="font-mono text-4xl font-semibold tracking-widest whitespace-nowrap" data-desk-short-code>{{ code }}</p>
                                <div class="flex flex-wrap items-center gap-3">
                                    <CopyButton :value="code" label="Copy code" />
                                    <span class="text-muted-foreground text-sm tabular-nums">Works for 9:41 more</span>
                                </div>
                            </div>
                        </div>
                        <template #control>
                            <Button size="sm" variant="ghost" class="text-destructive-text" :aria-label="`Revoke ${d.name}`" data-revoke @click="asking = { kind: 'desk', id: d.id, name: d.name }">Revoke</Button>
                        </template>
                    </ListRow>
                </List>
                <Collapsible v-if="doneDesks.length" :title="`Revoked and expired (${doneDesks.length})`" :level="3" class="mt-4">
                    <List label="Revoked and expired host desks">
                        <ListRow v-for="d in doneDesks" :key="d.id" :data-desk-row="d.id">
                            <span class="text-muted-foreground flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span>{{ d.name }}</span>
                                <Badge :tone="states[d.state][1]" size="sm">{{ states[d.state][0] }}</Badge>
                                <span class="text-sm">{{ d.location }}</span>
                            </span>
                        </ListRow>
                    </List>
                </Collapsible>
            </CollectionCard>
            <CollectionCard :section="kioskCard" :level="2" size="section" data-kiosks>
                <template v-if="!addingKiosk" #actions>
                    <Button type="button" size="sm" variant="secondary" data-add-kiosk @click="open('kiosk')"><Plus class="size-4" aria-hidden="true" />Add a kiosk</Button>
                </template>
                <form v-if="addingKiosk" class="bg-muted mb-4 flex flex-col gap-4 rounded-md p-4" data-add-kiosk-form @submit.prevent="addKiosk">
                    <Field id="kiosk-name" label="Name"><Input id="kiosk-name" v-model="kioskName" name="name" placeholder="Front door" /></Field>
                    <div class="flex gap-2">
                        <Button type="submit" size="sm">Add kiosk</Button>
                        <Button type="button" size="sm" variant="ghost" @click="addingKiosk = false">Cancel</Button>
                    </div>
                </form>
                <List v-if="liveKiosks.length" label="Kiosks">
                    <ListRow v-for="k in liveKiosks" :key="k.id" :data-kiosk-row="k.id">
                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="font-medium">{{ k.name }}</span>
                            <Badge tone="success" size="sm">Live</Badge>
                            <span class="text-muted-foreground text-sm">{{ k.location }}<template v-if="k.seen"> · last seen {{ k.seen }}</template></span>
                        </span>
                        <template #control>
                            <Button size="sm" variant="ghost" class="text-destructive-text" :aria-label="`Revoke ${k.name}`" @click="asking = { kind: 'kiosk', id: k.id, name: k.name }">Revoke</Button>
                        </template>
                    </ListRow>
                </List>
                <Collapsible v-if="revokedKiosks.length" :title="`Revoked (${revokedKiosks.length})`" :level="3" class="mt-4">
                    <List label="Revoked kiosks">
                        <ListRow v-for="k in revokedKiosks" :key="k.id">
                            <span class="text-muted-foreground flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span>{{ k.name }}</span>
                                <Badge tone="neutral" size="sm">Revoked</Badge>
                                <span class="text-sm">{{ k.location }}</span>
                            </span>
                        </ListRow>
                    </List>
                </Collapsible>
            </CollectionCard>
            <SettingsSection title="Desk codes" description="Print one for each location. A member scans it with their phone and checks in from their portal." data-desk-codes>
                <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Desk codes">
                    <li v-for="c in codes" :key="c.id" class="flex flex-col gap-3 rounded-md border p-4">
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate font-medium">{{ c.location }}</p>
                            <Button size="sm" variant="secondary" :aria-label="`Rotate the desk code for ${c.location}`"><RotateCw class="size-4" aria-hidden="true" />Rotate</Button>
                        </div>
                        <div class="mx-auto size-32 rounded-sm bg-[repeating-conic-gradient(#000_0_25%,#fff_0_50%)] bg-[length:16px_16px]" role="img" :aria-label="`Desk code for ${c.location}`" />
                    </li>
                </ul>
            </SettingsSection>
        </div>
        <Dialog v-model:open="asked" variant="danger" :title="`Revoke ${asking?.name ?? ''}?`" description="It stops working at once." confirm-label="Revoke" @confirm="revoke" />
    </main>
</template>
