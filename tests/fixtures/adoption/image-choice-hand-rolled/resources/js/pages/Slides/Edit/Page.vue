<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { FileInput } from '@/components/Kit';
import ImagePicker from '../../../components/ImagePicker.vue';
const props = defineProps<{ uploads: { id: string; url: string }[]; cover: string | null }>();
const form = useForm({ cover: props.cover, photo: null as File | null });
</script>
<template>
    <form @submit.prevent="form.post('/slides/1')">
        <ImagePicker :images="uploads" :chosen="form.cover" purpose="cover" @choose="form.cover = $event" />
        <FileInput v-model="form.photo" />
    </form>
</template>
