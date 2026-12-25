<script setup lang="ts">
import { computed } from 'vue';
import type { ExplanationNode } from './explanation.generated';
import { ledgerRows, humanNote } from './working';
const props = defineProps<{ node: ExplanationNode }>();
const rows = computed(() => ledgerRows(props.node));
</script>
<template>
    <div class="grid min-w-0 gap-3 text-sm" data-human-working>
        <!-- Each row is a <div> holding only its <dt> and <dd>s (a valid definition list group): the label and value on one line, the notes in a second <dd> under them. -->
        <dl class="grid min-w-0 gap-3">
            <div
                v-for="row in rows"
                :key="row.id"
                class="border-border flex min-w-0 flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b pb-3 last:border-b-0 last:pb-0"
                data-working-row
            >
                <dt
                    class="min-w-0 flex-1 wrap-anywhere"
                    :class="row.children.length ? 'font-semibold' : ''"
                >
                    {{ row.label }}
                </dt>
                <dd
                    class="max-w-full min-w-0 wrap-anywhere tabular-nums"
                    :class="row.children.length ? 'font-semibold' : ''"
                >
                    {{ row.value.display }}
                </dd>
                <dd
                    v-if="humanNote(row) || row.exclusions.length"
                    class="text-muted-foreground grid min-w-0 basis-full gap-1"
                >
                    <p v-if="humanNote(row)" class="min-w-0 wrap-anywhere">
                        {{ humanNote(row) }}
                    </p>
                    <p
                        v-for="excluded in row.exclusions"
                        :key="excluded.key"
                        class="wrap-anywhere"
                    >
                        Excluded: {{ excluded.label }} — {{ excluded.reason }}
                    </p>
                </dd>
            </div>
        </dl>
    </div>
</template>
