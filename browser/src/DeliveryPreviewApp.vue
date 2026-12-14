<script setup lang="ts">
import { onErrorCaptured } from 'vue';
import DeliveryPreview from '@/components/Kit/Deliver/DeliveryPreview.vue';

// DeliveryPreview's frame (?delivery-preview, `&dark`; docs/deliver.md), invented copy: a filled preview (a light email with its document attached), one
// whose html came back empty, none yet (preview null) and one loading. A case that throws is logged to window.kitErrors and drawn as nothing.
const dark = new URLSearchParams(location.search).has('dark');
document.documentElement.classList.toggle('dark', dark);
(window as unknown as { kitErrors: string[] }).kitErrors = [];
onErrorCaptured((error) => {
    (window as unknown as { kitErrors: string[] }).kitErrors.push(String(error));
    return false;
});
const html = `<!doctype html><html><body style="margin:0;padding:24px;background:#f4f4f5;font-family:system-ui,sans-serif;color:#18181b">
<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px">
<h1 style="font-size:20px;margin:0 0 12px">Your report is ready</h1>
<p style="margin:0 0 12px">Hello Robin, here is your report for Main St.</p>
<p style="margin:0"><a href="https://example.test/d/1" style="color:#1d4ed8">Open the report</a></p>
</div></body></html>`;
const filled = { subject: 'Your report: Main St', html, attachment: 'attached' as const, attachmentName: 'report-7.pdf', attachmentBytes: 20480 };
const empty = { ...filled, html: '', attachment: 'none' as const, attachmentName: null, attachmentBytes: null };
</script>
<template>
    <main class="bg-background text-foreground mx-auto grid min-h-screen max-w-2xl content-start gap-6 p-4 sm:p-8">
        <h1 class="text-lg font-medium">Send the report</h1>
        <h2 class="text-base font-medium">Preview</h2>
        <div data-case="filled"><DeliveryPreview :preview="filled" attachment-url="/@acme/deliver/report.deliver/7/attachment" /></div>
        <div data-case="empty"><DeliveryPreview :preview="empty" /></div>
        <div data-case="none"><DeliveryPreview :preview="null" /></div>
        <div data-case="loading"><DeliveryPreview :preview="null" loading /></div>
    </main>
</template>
