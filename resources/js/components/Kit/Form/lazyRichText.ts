import { defineAsyncComponent, defineComponent, h } from 'vue';

// InputRichText as the barrel exports it: its own chunk, loaded when a page first renders it, so tiptap and ProseMirror never weigh on a page that has no
// rich-text field, even one that reaches the barrel unshaken. Until it loads, a box of the field's resting height (its toolbar and the editor's min-h-32)
// holds its place, so nothing below moves; a ref's focus() works once the field has loaded. A page that wants it in its first paint imports
// './InputRichText.vue' itself.
export default /* @__PURE__ */ defineAsyncComponent({
    loader: () => import('./InputRichText.vue'),
    loadingComponent: defineComponent({
        render: () =>
            h('div', {
                class: 'min-h-44 rounded-md border border-[color:var(--kit-field-edge,var(--input))]',
                'aria-hidden': 'true',
                'data-rich-text-loading': '',
            }),
    }),
    delay: 0,
});
