<script setup lang="ts">
import { computed, watch } from 'vue';
import Input from './Input.vue';
import InputSelect from './InputSelect.vue';
import type { InputSelectOption } from './inputSelect';

// An AI model for one provider's key (docs/ai-models.md), on the kit's InputSelect: the provider's models by name, each with its id below, from `models`
// (the server's AiModels::picker(), the kit's one list). A blank value becomes the provider's default, shown by name, so the form never posts a blank model;
// choosing another provider moves to its default. A model that isn't listed is typed in ("Use …"); typing a listed id chooses that model. A saved value the
// list doesn't name is kept as an option. A provider `models` doesn't know takes the model as free text.
export type AiModelPicker = Record<
    string,
    {
        label: string;
        default: string;
        models: { value: string; label: string }[];
    }
>;
const props = defineProps<{
    models: AiModelPicker;
    provider: string;
    id?: string;
    name?: string;
    disabled?: boolean;
    invalid?: boolean;
}>();
const model = defineModel<string | null>();
const known = computed(() => props.models[props.provider] ?? null);
const fill = () => {
    if (known.value && !model.value?.trim()) model.value = known.value.default;
};
fill();
watch(
    () => props.provider,
    () => {
        if (known.value) model.value = known.value.default;
    },
);
watch(model, fill);
const options = computed<InputSelectOption[]>(() => {
    if (!known.value) return [];
    const { default: preset, models } = known.value;
    const list = models.map((option) => ({
        value: option.value,
        label: option.label,
        description:
            option.value === preset
                ? `Default · ${option.value}`
                : option.value,
    }));
    return model.value && !models.some((option) => option.value === model.value)
        ? [{ value: model.value, label: model.value }, ...list]
        : list;
});
const use = (typed: string) => {
    const listed = known.value?.models.find(
        (option) => option.value.toLowerCase() === typed.toLowerCase(),
    );
    model.value = listed?.value ?? typed;
};
</script>
<template>
    <InputSelect
        v-if="known"
        :id="id"
        :name="name"
        :model-value="model ?? null"
        :options="options"
        :disabled="disabled"
        :invalid="invalid"
        :messages="{ create: 'Use “:query”', 'live.created': 'Chosen: :label' }"
        searchable
        creatable
        data-model-select
        @update:model-value="
            (value) => (model = value === null ? null : String(value))
        "
        @create="use"
    />
    <Input
        v-else
        :id="id"
        :name="name"
        :model-value="model ?? ''"
        :disabled="disabled"
        :invalid="invalid"
        autocomplete="off"
        data-model-select
        @update:model-value="(value) => (model = String(value ?? ''))"
    />
</template>
