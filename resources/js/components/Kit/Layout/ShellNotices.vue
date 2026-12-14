<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { TONE_BADGE } from '@/components/Kit/Feedback/tones';
import { shellNotices } from './shellNotices';

/*
 * Where the shell draws its notices (docs/shell.md#notices): every mounted ShellNotice, in mount order, one thin strip each in its tone, with the action
 * after the text. The Workspace Layout renders it inside its pinned top stack, between the bar and the breadcrumb bar, so the notices count toward
 * `--shell-top` and toasts start below them. Nothing renders while no notice is mounted.
 */
</script>
<template>
    <div v-if="shellNotices.length" data-shell-notices>
        <div
            v-for="notice in shellNotices"
            :key="notice.id"
            role="status"
            :class="[
                'border-b px-4 py-1.5 text-center text-sm text-pretty',
                TONE_BADGE[notice.props.tone] ?? TONE_BADGE.info,
            ]"
            :data-tone="notice.props.tone"
            data-shell-notice
        >
            <span>{{ notice.props.text }}</span>
            <template v-if="notice.props.action">
                {{ ' '
                }}<Link
                    v-if="notice.props.action.href"
                    :href="notice.props.action.href"
                    class="focus-visible:outline-ring rounded-sm font-medium whitespace-nowrap underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                    data-shell-notice-action
                    >{{ notice.props.action.label }}</Link
                ><button
                    v-else
                    type="button"
                    class="focus-visible:outline-ring rounded-sm font-medium whitespace-nowrap underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                    data-shell-notice-action
                    @click="notice.act()"
                >
                    {{ notice.props.action.label }}
                </button>
            </template>
        </div>
    </div>
</template>
