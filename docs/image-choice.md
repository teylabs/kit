# ImageChoice

`<ImageChoice>` picks one image the page already has, such as a slide's cover from the images already uploaded to the presentation. It shows a wrap of square thumbnails. The core feature owns it in `Kit/Form/ImageChoice.vue`.

```vue
<script setup lang="ts">
import { Field, ImageChoice } from '@/components/Kit';
const cover = ref<string | null>(null);
</script>
<template>
    <Field id="cover" label="Cover image" name="cover" description="A photo beside the slide's content.">
        <ImageChoice
            id="cover"
            v-model="cover"
            name="cover"
            size="small"
            none-label="No cover"
            :images="uploads.map((upload, index) => ({ value: upload.id, url: upload.url, label: `Use image ${index + 1} as the cover` }))"
        />
    </Field>
</template>
```

- `images` is `{ value, url, label }[]` (`ImageChoiceImage`). `label` is the image's alternative text and the name a screen reader reads for its tile. Write what the image shows, or what choosing it does ("Use image 3 as the cover").
- `v-model` is the chosen image's `value`, or `null`. `none-label` adds a first tile, with a crossed-out image icon, that chooses `null` and is named by that text. Without it, a group can't be cleared from the keyboard.
- `size` is `medium` (64px tiles, the default) or `small` (56px). The tiles wrap.
- With `name`, a hidden input posts the value, or `''` for none, with a plain or Inertia `<Form>`.

## Keyboard and screen readers

- It's a `role="radiogroup"` of `role="radio"` buttons. Its Field's label names it (`<id>-label`), or `label` does outside a Field. The Field's description and error describe it, and the Field's error sets `aria-invalid`. Other attributes you pass land on the radiogroup.
- The group has one tab stop, on the chosen tile or the first one. The arrow keys move to the next or previous tile and choose it, wrapping at the ends; Home and End go to the first and last. A click or Space chooses too. This is the APG radio group.
- The chosen tile has a 2px primary border and a check mark, so the choice doesn't rest on colour alone. Focus is the kit's control outline (`controlFocus`), 2px outside the border.
- Thumbnails load lazily (`loading="lazy"`, `decoding="async"`) with their width and height set, so the wrap doesn't shift as they arrive.

## When to use something else

- RadioCardGroup's image tiles are larger cards, laid out in columns, with a label and description under each image: avatars, plans, a poll's options.
- MediaGallery shows files without choosing one, and MediaCollection adds, removes and reorders them.
- To upload a new image, put a FileInput or PhotoField next to the ImageChoice. ImageChoice only picks from images that already exist.
