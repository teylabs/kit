<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import {
    nextNoticeId,
    shellNotices,
    type ShellNoticeAction,
    type ShellNoticeTone,
} from './shellNotices';

/*
 * A thin status strip in the shell's pinned top stack (docs/shell.md#notices): "Test mode: messages only go to your team", "You're viewing as Ada", a demo's
 * note. It renders nothing where it is mounted; the Workspace Layout draws every mounted notice under its bar, above the breadcrumb bar, in mount order, so
 * several stack. `tone` is neutral, info (the default), success, warning or danger; `text` is the line; `action` is one link (`href`) or button (emits
 * `action`) after it. Each strip is a status region. Outside the shell (no ShellNotices mounted) nothing shows.
 */
const props = withDefaults(
    defineProps<{
        tone?: ShellNoticeTone;
        text: string;
        action?: ShellNoticeAction | null;
    }>(),
    { tone: 'info', action: null },
);
const emit = defineEmits<{ action: [] }>();
// Not useId: a module mount may be its own Vue app, whose ids would repeat the page's.
const id = nextNoticeId();
onMounted(() => {
    shellNotices.push({ id, props, act: () => emit('action') });
});
onBeforeUnmount(() => {
    const index = shellNotices.findIndex((entry) => entry.id === id);
    if (index >= 0) shellNotices.splice(index, 1);
});
</script>
<template>
    <!-- Drawn by the shell's ShellNotices. -->
</template>
