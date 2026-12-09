# Host components

An app's own shadcn-vue components, as Laravel's Vue starter kit writes them into `resources/js/components/ui`. The kit doesn't ship them, so `shims.d.ts` types the rest as `any`; the ones here resolve through `tsconfig.json`'s `paths` instead, so the kit's components are type-checked against the props a real app's copy declares (an app's `Input` takes `modelValue?: string | number`, never `null`). Keep each file byte-for-byte as the starter kit has it.
