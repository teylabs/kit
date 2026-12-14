<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, useSlots } from 'vue';

/*
 * The product lockup, shared by the signed-in bar and the GuestShell: the platform's SYMBOL (no name text by default; the name is in the document title, the guest
 * card and the footer), linking home and named for the product. A fixed box (--shell-mark-height, capped by --shell-mark-max-width) with the logomark scaling
 * inside it (`logomark_dark` under .dark). Without a logomark (the server sends none while `kit.brand.logomark` is still the kit's placeholder and the app has no such
 * file) there is no symbol: the product's name stands in, its `wordmark` image or else its name, at every width. In the bar the logomark is painted to the bar's mark colour with brightness/invert filters;
 * `logomark_bar` (kit.brand.logomark_bar), when set, is a mark drawn for the bar and replaces it there, unfiltered and in both modes. The brand `lockup` option adds the wordmark beside the mark (`wordmark_dark` under .dark),
 * or the product's name where there is no wordmark image; in the bar the lockup is capped (16rem, or 45vw on a narrow screen) and its name truncates, so a long
 * workspace name beside it still has room (the server shows the lockup in the bar only with kit.brand.lockup_scope `everywhere`). `tone` is where it sits: `bar` takes the bar's mark treatment and focus colour, `page` (the guest page)
 * the page's. `label` names the link in place of the product (a tenant-branded app's own name). The default slot replaces the symbol (the host's own mark).
 * With the lockup on, the mark's box is the wordmark's height (--shell-lockup-height, falling back to --shell-mark-height, then 2rem), so a mark drawn on a square
 * canvas with empty padding is not dwarfed by the wordmark; a mark with a tight viewBox fills that height. `lockup_image` (kit.brand.lockup given as a path) is a
 * full lockup image, shown as it is, named for the product, in place of the mark and the wordmark. The lockup's wordmark shows from sm up, so the signed-in bar keeps
 * its room on a phone; `every-width` (the PublicShell and the GuestShell) shows it at every width, and the link may shrink (on the page tone, capped on a phone to leave a header's
 * call to action and appearance switch their row) so a long name truncates instead.
 */
const props = withDefaults(
    defineProps<{ product: { name: string; url: string; logomark: string | null; logomark_dark?: string | null; logomark_bar?: string | null; wordmark?: string | null; wordmark_dark?: string | null; lockup?: boolean; lockup_image?: string | null }; tone?: 'bar' | 'page'; label?: string; everyWidth?: boolean }>(),
    { tone: 'bar', label: undefined, everyWidth: false },
);
const slots = useSlots();
// No symbol to draw and none from the host: the name is the lockup.
const named = computed(() => !slots.default && !props.product.logomark && !(props.tone === 'bar' && props.product.logomark_bar));
const lockup = computed(() => Boolean(props.product.lockup) || named.value);
</script>
<template>
    <Link :href="props.product.url" :aria-label="props.label || props.product.name" :class="[props.everyWidth ? 'flex min-w-0' : 'flex shrink-0', lockup ? 'h-[var(--shell-lockup-height,var(--shell-mark-height,2rem))]' : 'h-(--shell-mark-height)', 'items-center rounded-md px-1 focus-visible:ring-2 focus-visible:outline-none', lockup && props.tone === 'page' ? (props.everyWidth ? 'max-w-[calc(100vw-11rem)] sm:max-w-full' : 'max-w-none') : lockup ? 'max-w-[min(16rem,45vw)]' : 'max-w-[min(var(--shell-mark-max-width),7rem)] sm:max-w-(--shell-mark-max-width)', props.tone === 'bar' ? 'focus-visible:ring-shell-bar-foreground' : 'focus-visible:ring-ring']" data-shell-wordmark>
        <img v-if="props.product.lockup && props.product.lockup_image" :src="props.product.lockup_image" :alt="props.product.name" class="h-full w-auto max-w-full object-contain" data-shell-lockup-image />
        <template v-else><slot><img v-if="props.tone === 'bar' && props.product.logomark_bar" :src="props.product.logomark_bar" alt="" class="h-full w-auto max-w-full object-contain" data-shell-mark-bar /><template v-else-if="props.product.logomark"><img :src="props.product.logomark" alt="" :class="['h-full w-auto max-w-full object-contain', props.tone === 'bar' ? 'brightness-(--shell-mark-brightness) invert-(--shell-mark-invert)' : '', props.product.logomark_dark && 'dark:hidden']" /><img v-if="props.product.logomark_dark" :src="props.product.logomark_dark" alt="" :class="['hidden h-full w-auto max-w-full object-contain dark:block', props.tone === 'bar' ? 'brightness-(--shell-mark-brightness) invert-(--shell-mark-invert)' : '']" /></template></slot>
        <span v-if="lockup" :class="['h-full min-w-0 items-center overflow-hidden', !named && 'ml-2', props.everyWidth || named ? 'flex' : 'hidden sm:flex']" data-shell-lockup :data-shell-named="named || undefined">
            <template v-if="props.product.wordmark"><img :src="props.product.wordmark" alt="" :class="['h-full w-auto object-contain', props.product.wordmark_dark && 'dark:hidden']" /><img v-if="props.product.wordmark_dark" :src="props.product.wordmark_dark" alt="" class="hidden h-full w-auto object-contain dark:block" /></template>
            <span v-else class="truncate text-sm font-semibold">{{ props.product.name }}</span>
        </span></template>
    </Link>
</template>
