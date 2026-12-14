<script setup lang="ts">
import { ref } from 'vue';
import Composer from '@/components/Kit/Form/Composer.vue';

if (new URLSearchParams(window.location.search).get('composer-chat') === 'dark')
    document.documentElement.classList.add('dark');

// An assistant's message box (?composer-chat, `=dark` for the dark tokens): Composer with `mode="chat"`. Each send is logged and starts a reply that
// "streams" until the test calls window.kitFinishReply() or presses Stop; a post-mode Composer sits beside it, where Enter stays a new line.
const body = ref('');
const post = ref('');
const streaming = ref(false);
const sent = ref<string[]>([]);
const stops = ref(0);
function send(text: string) {
    sent.value.push(text);
    body.value = '';
    streaming.value = true;
}
function stop() {
    stops.value++;
    streaming.value = false;
}
(window as unknown as { kitFinishReply: () => void }).kitFinishReply = () => {
    streaming.value = false;
};
(window as unknown as { kitChat: () => unknown }).kitChat = () => ({
    sent: sent.value,
    stops: stops.value,
    posted: post.value,
});
</script>
<template>
    <main class="bg-background text-foreground grid max-w-[40rem] gap-6 p-4">
        <h1 class="text-lg font-semibold">Assistant</h1>
        <div data-test-chat>
            <Composer
                id="chat"
                v-model="body"
                mode="chat"
                :streaming="streaming"
                label="Message the assistant"
                placeholder="Ask anything…"
                submit-label="Send"
                @submit="send"
                @stop="stop"
            />
        </div>
        <div data-test-post>
            <Composer id="post" v-model="post" label="Post an update" />
        </div>
    </main>
</template>
