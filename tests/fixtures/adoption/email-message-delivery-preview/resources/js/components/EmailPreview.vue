<script setup lang="ts">
import DeliveryPreview from '@/components/Kit/Deliver/DeliveryPreview.vue';
import { format } from 'date-fns';

// The app's own wrapper: a "Sends at" line above the kit's DeliveryPreview (512px frame).
defineProps<{ preview: { subject: string; html: string | null; attachment: 'attached' | 'linked' | 'none'; attachmentName: string | null; attachmentBytes: number | null } | null; sendsAt: string; loading?: boolean }>();
</script>
<template>
    <p class="text-sm">Sends at {{ format(new Date(sendsAt), 'PPpp') }}</p>
    <DeliveryPreview :preview="preview" :loading="loading" />
</template>
