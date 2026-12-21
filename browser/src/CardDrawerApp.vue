<script setup lang="ts">
import { ref } from 'vue';
import ActionCard from '@/components/Kit/Card/ActionCard.vue';
import Button from '@/components/Kit/Form/Button.vue';
import Composer from '@/components/Kit/Form/Composer.vue';

// ActionCard as a floating drawer (?card-drawer, `&dark` for the dark tokens), invented copy: three height-capped drawers whose close X sits at one spot
// (`dismissible` with actions and a scrolling body, `dismissible` alone with a long title and a smaller `--kit-card-title`, and a `#dismiss` of the page's
// own), a confirm step holding the filled red button with tone unset, and a Composer given a caller's `data-1p-ignore`, `autocomplete`, class and style.
const dismissed = ref<string[]>([]);
const note = ref('');
(window as unknown as { kitDismissed: () => string[] }).kitDismissed = () =>
    dismissed.value;
const lines = Array.from(
    { length: 14 },
    (_, i) => `Line ${i + 1}: desk 4B, 09:00 to 17:00, booked by Ada.`,
);
</script>
<template>
    <main
        class="bg-background text-foreground grid min-h-screen content-start gap-6 p-4 sm:p-8"
    >
        <h1 class="text-lg font-medium">Bookings</h1>
        <h2 class="text-base font-medium">Desk 4B</h2>
        <div class="grid items-start gap-6 lg:grid-cols-3">
            <ActionCard
                data-case="scroll"
                class="max-h-80"
                title="Booking details"
                description="Desk 4B, Tuesday."
                align="top"
                dismissible
                dismiss-label="Close booking details"
                body="scroll"
                @dismiss="dismissed.push('scroll')"
            >
                <template #actions
                    ><Button variant="secondary">Edit</Button></template
                >
                <ul class="grid gap-2 text-sm">
                    <li v-for="line in lines" :key="line">{{ line }}</li>
                </ul>
            </ActionCard>
            <ActionCard
                data-case="long"
                class="max-h-80"
                style="--kit-card-title: 0.875rem"
                title="Recurring booking for the quiet room on the third floor, every weekday"
                dismissible
                @dismiss="dismissed.push('long')"
            />
            <ActionCard data-case="slot" class="max-h-80" title="Filters">
                <template #dismiss
                    ><Button
                        variant="ghost"
                        aria-label="Hide filters"
                        class="size-9 px-0 max-sm:size-11"
                        data-own-dismiss
                        @click="dismissed.push('slot')"
                        >×</Button
                    ></template
                >
                <template #actions
                    ><Button variant="secondary">Reset</Button></template
                >
            </ActionCard>
        </div>
        <ActionCard
            data-case="confirm"
            title="Delete this booking?"
            description="Ada loses the desk on Tuesday."
            dismissible
            dismiss-label="Cancel"
            @dismiss="dismissed.push('confirm')"
        >
            <template #actions
                ><Button variant="secondary">Keep it</Button
                ><Button variant="destructive">Delete booking</Button></template
            >
        </ActionCard>
        <Composer
            v-model="note"
            data-case="composer"
            data-1p-ignore
            autocomplete="off"
            class="max-w-md"
            style="--composer-probe: 1"
            label="Add a note"
            placeholder="Add a note…"
        />
    </main>
</template>
