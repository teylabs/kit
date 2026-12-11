<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormCard from '@/components/Kit/Form/FormCard.vue';

// Cancel on a kit form, on the real Inertia <Form> (leave.html?cancel): a form closed by the form's own `reset` event (a host's `@reset`), one closed by
// FormCard's `cancel`, and one that stays open and counts both, each opened by a button. Inertia fires `reset` only after a field changed, so Cancel on an
// untouched form must still close it, and on a changed one reset the field once.
const open = ref({ reset: false, cancel: false });
const counts = ref({ resets: 0, cancels: 0 });
</script>
<template>
    <main data-page="cancel" class="flex flex-col gap-6">
        <section data-by-reset>
            <button v-if="!open.reset" type="button" data-open @click="open.reset = true">Edit by reset</button>
            <Form v-else action="/cancel" method="put" @reset="open.reset = false">
                <FormCard title="Closed by reset" :sticky="false">
                    <input name="host" value="db.example.test" aria-label="Host" data-host />
                </FormCard>
            </Form>
        </section>
        <section data-by-cancel>
            <button v-if="!open.cancel" type="button" data-open @click="open.cancel = true">Edit by cancel</button>
            <Form v-else action="/cancel" method="put">
                <FormCard title="Closed by cancel" :sticky="false" @cancel="open.cancel = false">
                    <input name="host" value="db.example.test" aria-label="Host" data-host />
                </FormCard>
            </Form>
        </section>
        <section data-counted>
            <Form action="/cancel" method="put" @reset="counts.resets++">
                <FormCard title="Stays open" :sticky="false" @cancel="counts.cancels++">
                    <input name="host" value="db.example.test" aria-label="Host" data-host />
                </FormCard>
            </Form>
            <output data-counts>{{ counts.resets }} {{ counts.cancels }}</output>
        </section>
    </main>
</template>
