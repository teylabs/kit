<script setup lang="ts">
import { computed, onMounted, ref, useAttrs } from 'vue';
import BulkDrop from './BulkDrop.vue';
import { customProperties } from './inputSelect';
import { fileSize } from './locked';
import { useLocked } from './useLocked';
import { useFieldAria } from './fieldAria';
import { PASSWORD_MANAGER_IGNORE } from './passwordManagers';
import { cn } from '@/components/Kit/utils';

// A file chooser: a button that opens the browser's picker and reports the chosen file (`v-model`: File or null). `accept` filters the picker. `current` is the file the
// record already holds (name, size and, when the host gives one, a link to open or download it), shown in place of the picker while locked.
// Inside a locked LockedForm (the LockedForm spec) there is no picker, no choose, replace or remove: the current file shows as its name, size and link, or a muted "No file".
// Caller attributes (`aria-describedby`, `required`, `name`, `data-*` and the rest) land on the file input; `invalid` sets its `aria-invalid`. Only the custom properties (`--*`) of a `style` are kept. While locked, only `class` and those carry over, to the file line.
// `dropzone` draws the kit's dropzone (BulkDrop) in place of the native picker, taking one file by drop, paste or browse; `maxBytes` (10 MB by default)
// refuses a larger file in the browser, before any upload, and `label` names the field in the zone's text. The zone is then the control: it takes the
// Field's description and error (`aria-describedby`, plus any the caller passes), `aria-invalid` and the error border from `invalid` or the Field's error, and
// is named by the Field's label (or a caller's `aria-labelledby`). `accept` matches as the picker does: `.md` by the name, `image/*` as a prefix.
// The native picker's classes go through cn(), so a caller's own `file:` classes win; its button has an --input edge (an inset ring, so its height is unchanged), so it stays visible on a muted card,
// where --secondary is the card's own colour (the same in dark mode).
defineOptions({ inheritAttrs: false });
const props = defineProps<{
    id: string;
    accept?: string;
    disabled?: boolean;
    invalid?: boolean;
    autofocus?: boolean;
    dropzone?: boolean;
    maxBytes?: number;
    label?: string;
    current?: {
        name: string;
        size?: number | null;
        url?: string | null;
    } | null;
}>();
const model = defineModel<File | null>();
const attrs = useAttrs();
// Inside a Field: described only by what it renders, and invalid while it has an error.
const aria = useFieldAria(attrs, () => props.invalid);
const inputAttrs = computed(() => {
    const rest: Record<string, unknown> = { ...attrs };
    delete rest.style;
    delete rest.class;
    return { ...rest, ...PASSWORD_MANAGER_IGNORE };
});
const input = ref<HTMLInputElement | null>(null);
const zoneKey = ref(0);
const acceptList = computed(() =>
    (props.accept ?? '')
        .split(',')
        .map((type) => type.trim())
        .filter(Boolean),
);
const lock = useLocked();
const locked = computed(() => lock.locked && !props.disabled);
const shown = computed(() =>
    model.value
        ? { name: model.value.name, size: model.value.size, url: null }
        : (props.current ?? null),
);
// With `dropzone` the input sits hidden inside BulkDrop, so focus goes to the drop target (the zone, a tab stop).
onMounted(() => {
    if (!props.autofocus) return;
    if (input.value) return input.value.focus();
    const hidden = document.getElementById(props.id);
    hidden?.closest<HTMLElement>('[data-dropzone]')?.focus();
});
function chosen(event: Event) {
    model.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}
defineExpose({
    clear: () => {
        model.value = null;
        if (input.value) input.value.value = '';
        zoneKey.value++;
    },
});
</script>
<template>
    <p
        v-if="locked"
        :id="id"
        :style="customProperties(attrs.style)"
        :class="attrs.class as string | undefined"
        class="flex min-h-9 flex-wrap items-center gap-x-3 gap-y-1 text-sm"
        data-file-current
    >
        <template v-if="shown">
            <span class="text-foreground">{{ shown.name }}</span>
            <span v-if="shown.size != null" class="text-muted-foreground">{{
                fileSize(shown.size)
            }}</span>
            <a
                v-if="shown.url"
                :href="shown.url"
                target="_blank"
                rel="noopener noreferrer"
                class="text-primary focus-visible:ring-ring underline underline-offset-4 focus-visible:ring-2 focus-visible:outline-none"
                >Open</a
            >
        </template>
        <span v-else class="text-muted-foreground">No file</span>
    </p>
    <div v-else-if="dropzone" class="grid gap-1" data-file-input-dropzone>
        <BulkDrop
            :input-id="id"
            :key="zoneKey"
            :name="String(attrs.name ?? id)"
            :label="label ?? 'this field'"
            :accept="acceptList"
            :max-bytes="maxBytes ?? 10 * 1048576"
            :has-files="Boolean(model)"
            :disabled="disabled"
            :invalid="aria['aria-invalid'] === 'true'"
            :aria-describedby="aria['aria-describedby']"
            :aria-labelledby="attrs['aria-labelledby']"
            handle-drops
            @files="(files) => (model = files[0] ?? null)"
        />
        <p
            v-if="!model && shown"
            class="text-muted-foreground text-sm"
            data-file-chosen
        >
            {{ shown.name }}
        </p>
    </div>
    <input
        v-else
        v-bind="inputAttrs"
        :style="customProperties(attrs.style)"
        :id="id"
        ref="input"
        type="file"
        :accept="accept"
        :disabled="disabled"
        :aria-describedby="aria['aria-describedby']"
        :aria-invalid="aria['aria-invalid']"
        :class="
            cn(
                'text-muted-foreground file:bg-secondary file:text-secondary-foreground hover:file:bg-secondary/80 file:ring-input block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:px-3 file:py-2 file:text-sm file:font-medium file:ring-1 file:ring-inset',
                attrs.class as string | undefined,
            )
        "
        @change="chosen"
    />
</template>
