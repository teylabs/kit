<script setup lang="ts">
import { ref } from 'vue';
import Field from '@/components/Kit/Form/Field.vue';
import Select from '@/components/Kit/Form/Select.vue';
import ModelSelect from '@/components/Kit/Form/ModelSelect.vue';
import type { AiModelPicker } from '@/components/Kit/Form/ModelSelect.vue';

// ModelSelect (?model-select, &dark under .dark): Settings › Agent Integration's "Add a key" and "Edit" forms, as bakery/ai draws them. `models` is the
// shape AiModels::picker() gives, two providers of it. Adding starts blank (the default is preselected); the saved key was stored blank before the picker;
// the third holds a model the list doesn't name. `mistral` is a provider the list doesn't know (free text).
const query = new URLSearchParams(window.location.search);
if (query.has('dark')) document.documentElement.classList.add('dark');
const models: AiModelPicker = {
    anthropic: {
        label: 'Anthropic',
        default: 'claude-sonnet-5-5',
        models: [
            { value: 'claude-opus-5-6', label: 'Claude Opus 5.6' },
            { value: 'claude-sonnet-5-5', label: 'Claude Sonnet 5.5' },
            { value: 'claude-haiku-5-5', label: 'Claude Haiku 5.5' },
        ],
    },
    openai: {
        label: 'OpenAI',
        default: 'gpt-6.2-sol',
        models: [
            { value: 'gpt-6.3-astra', label: 'GPT-6.3 Astra' },
            { value: 'gpt-6.2-sol', label: 'GPT-6.2 Sol' },
        ],
    },
};
const provider = ref('anthropic');
const added = ref<string | null>(null);
const blank = ref<string | null>('');
const custom = ref<string | null>('claude-sonnet-5-5-20261101');
const other = ref<string | null>('');
</script>
<template>
    <div class="bg-background text-foreground min-h-screen">
        <main class="mx-auto grid max-w-2xl content-start gap-6 p-4 sm:p-8">
            <h1 class="text-xl font-semibold">Add a key</h1>
            <form class="grid gap-6" data-form @submit.prevent>
                <Field id="provider" label="Provider">
                    <Select
                        id="provider"
                        v-model="provider"
                        name="provider"
                        :options="[
                            { value: 'anthropic', label: 'Anthropic' },
                            { value: 'openai', label: 'OpenAI' },
                            { value: 'mistral', label: 'Mistral' },
                        ]"
                    />
                </Field>
                <Field id="model" label="Model" description="The provider's default is chosen. Type a model's id to use one that isn't listed.">
                    <ModelSelect id="model" v-model="added" name="model" :models="models" :provider="provider" />
                </Field>
                <Field id="saved-blank" label="Office Claude's model" error="Choose a model this key can use.">
                    <ModelSelect id="saved-blank" v-model="blank" name="saved_blank" :models="models" provider="anthropic" />
                </Field>
                <Field id="saved-custom" label="Dated snapshot's model">
                    <ModelSelect id="saved-custom" v-model="custom" name="saved_custom" :models="models" provider="anthropic" />
                </Field>
                <Field id="other" label="Mistral key's model">
                    <ModelSelect id="other" v-model="other" name="other" :models="models" provider="mistral" />
                </Field>
            </form>
            <p data-chosen>{{ added ?? 'none' }}</p>
            <p data-blank>{{ blank }}</p>
            <button type="button" data-after>After</button>
        </main>
    </div>
</template>
