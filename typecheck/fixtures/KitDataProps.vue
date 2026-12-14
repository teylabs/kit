<script setup lang="ts">
// The server's generated data (types/kit.d.ts) handed to the components that render it, with no cast: an activity entry to the feed, comments and a composer to
// CommentThread, EarlyAccessForm::props() to EarlyAccessForm. Compiled by bin/typecheck-components.sh; never rendered.
import CommentThread from '@/components/Kit/Comment/CommentThread.vue';
import EarlyAccessForm from '@/components/Kit/EarlyAccess/EarlyAccessForm.vue';
import type { ActivityEntry } from '@/components/Kit/Feed/activity';

const props = defineProps<{
    entry: Tey.Kit.Features.Core.Data.ActivityEntryData;
    comments: Tey.Kit.Features.Core.Data.CommentData[];
    composer: Tey.Kit.Features.Core.Data.CommentComposerData;
    earlyAccess: Tey.Kit.Features.EarlyAccess.EarlyAccessFormView;
}>();
const entry: ActivityEntry = props.entry;
</script>
<template>
    <p>{{ entry.id }}</p>
    <CommentThread title="Discussion" :comments="props.comments" :composer="props.composer" />
    <EarlyAccessForm :form="props.earlyAccess" />
</template>
