<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { visitModal } from '@inertiaui/modal-vue';
import { Avatar, CopyButton, Stack, DataTable, DateTime, EmptyState, Page } from '@kit/ui';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

// Settings › People: the Members and Invitations tabs as one server-driven table. Concierge decides the rows, the counts and each row's actions (an admin has none on
// the owner); this page only renders them. Removing and revoking ask first (the action's own confirm text, in the table); changing a role, making someone owner and inviting open a dialog.
// An invitation's link (after Invite, Resend or the row's Copy link, which sends no email) is shown once, with Copy link beside it. An invitation's row is
// Resend with a menu of Copy link and Revoke.
const props = defineProps<Tey.Kit.Features.SessionUi.ViewModels.PeopleViewModel>();
// The link lets anyone join, so it stays out of browser history: the page keeps it here and blanks the prop in the current history entry, so Back or Forward onto
// this page on a shared computer shows no link. Leaving the document (signing out, closing the tab) drops it too, so the back/forward cache can't bring it back.
const inviteLink = ref<string | null>(null);
function keep(link: string | null) {
    if (!link) return;
    inviteLink.value = link;
    router.replaceProp('invite_link', null);
}
watch(() => props.invite_link, keep);
const forget = () => (inviteLink.value = null);
onMounted(() => {
    keep(props.invite_link);
    window.addEventListener('pagehide', forget);
});
onBeforeUnmount(() => window.removeEventListener('pagehide', forget));
type Row = Record<string, any>;
// Named, not inline: vue-tsc 2 can't parse an inline object type in a template expression (TS1005).
type RoleLabel = { label: string };
// Server-driven modals over this page, from the descriptors' URLs (the same URL the change is sent to), opened in history so Back closes them. Invite is the page's
// header action and the only-owner EmptyState's, a `dialog` descriptor the kit opens as a modal (showing its own loading state); a row action's modal opens through `visitModal`.
const opening = ref(false);
async function open(url: string) {
    opening.value = true;
    try { await visitModal(url, { navigate: true }); } finally { opening.value = false; }
}
function act(_row: Row, action: { key: string | null; url: string }) {
    // Change role and Make owner open their server-driven modals (Make owner's asks for the workspace's name and your password; the server checks both).
    if (action.key === 'change-role' || action.key === 'transfer-ownership') open(action.url);
}
const members = computed(() => props.tab === 'members');
// Each row's controls are named by the person ("Change role Ana Lopez", "Actions for Ana Lopez"), not the row's number: the member's name, or the invitation's address.
const rowLabel = (row: Row) => row.member?.name ?? row.email;
// Invite, as a `dialog` descriptor: the header's action, and the only-owner EmptyState's.
const inviteAction = computed(() => (props.invite ? { ...props.invite, key: 'invite', intent: 'dialog', priority: 'primary' as const } : null));
// Only the owner so far (one member, no search): the table shows them, and an empty state below says who else could be here.
const onlyOwner = computed(() => members.value && !props.table.search && props.table.rows.length === 1);
</script>
<template>
    <Page md :actions="inviteAction ? [inviteAction] : []">
        <Stack>
            <div v-if="inviteLink" class="flex flex-wrap items-center gap-x-3 gap-y-2" data-invite-link-panel>
                <p class="min-w-0 flex-1 text-sm" role="status" data-invite-link>Invitation link (send it to them; it is shown once): <code class="break-all">{{ inviteLink }}</code></p>
                <CopyButton :value="inviteLink" label="Copy link" copied-label="Copied" />
            </div>
            <DataTable :table="table as never" :empty="members ? null : { title: 'No invitations yet', description: 'Invite someone and they show up here until they join.', icon: 'mail' }" :intercept="['change-role', 'transfer-ownership']" :row-actions="members ? null : { primary: 'resend' }" :row-label="rowLabel" :search-label="members ? 'Search members' : 'Search invitations'" @act="act">
                <template #cell-member="{ row }">
                    <span class="flex min-w-0 items-center gap-3 sm:max-w-72" data-person>
                        <Avatar :initials="row.member.initials" :src="row.member.avatar?.url" :src2x="row.member.avatar?.url_2x" :color="row.member.avatar_color" />
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate font-medium">{{ row.member.name }}<span v-if="row.member.is_you" class="font-normal text-muted-foreground"> (you)</span></span>
                            <span class="truncate text-muted-foreground">{{ row.member.email }}</span>
                            <span v-if="row.member.invited_as" class="truncate text-xs text-muted-foreground" data-invited-as>Invited as {{ row.member.invited_as }}</span>
                        </span>
                    </span>
                </template>
                <!-- The server's role labels, as sent: the page shows them and checks nothing. -->
                <template #cell-roles="{ value }">{{ ((value ?? []) as RoleLabel[]).map((granted) => granted.label).join(', ') }}</template>
                <!-- Delivery as concierge records it: a failed send says so (Resend is in the row's actions), an unsent one says not yet. -->
                <template #cell-sent="{ row }"><span v-if="row.delivery === 'failed'" class="text-destructive-text" data-delivery="failed">Couldn't send</span><span v-else-if="row.sent" data-delivery="sent">Sent <DateTime :value="row.sent" format="relative" /></span><span v-else class="text-muted-foreground" data-delivery="not_sent">Not sent yet</span></template>
                <template #cell-expires="{ row }"><span :class="row.status === 'expired' ? 'text-destructive-text' : ''">{{ row.status === 'expired' ? 'Expired ' : '' }}<DateTime v-if="row.expires" :value="row.expires" format="date" /></span></template>
            </DataTable>
            <EmptyState v-if="onlyOwner" variant="first-use" icon="people" title="It's only you so far" body="Invite your team and they can work here with you." :actions="inviteAction ? [inviteAction] : []" data-people-only-owner />
        </Stack>
    </Page>
</template>
