# Composer

`Composer` is a seamless composer: one quiet field on the page, with no card title and no boxed textarea inside a card. The notes feature's composer is built on it, so every app's note box looks the same.

- **Closed** it is one line: `#avatar`, then the placeholder.
- **Open** (focused, holding text, or `open` set by the host, say while files are chosen) the field grows to a few lines, `#below` shows under it (chosen files, an error), and a toolbar shows `#tools` on the left (attach, colour) and Cancel and the submit button on the right. The whole box draws the focus ring.
- **Keys:** Escape (or Cancel, in post mode) closes it while empty; ⌘/Ctrl+Enter submits. In [chat mode](#chat-modechat) Enter sends.

| Prop | Default | |
| --- | --- | --- |
| `v-model` | `''` | The text. |
| `placeholder`, `label` | `Write something…` | `label` names the field (the placeholder when unset). |
| `submitLabel` | `Post` | The submit button. |
| `busy` | `false` | Disables submit while saving. |
| `open` | `false` | Keeps it open. |
| `as` | `form` | `form` emits `submit` with the text. `div` sits inside the page's own `<Form>`: the textarea is the named field (`name`, default `body`) and the button submits that form. |
| `id`, `maxlength`, `invalid`, `describedby` | | Passed to the textarea. |
| `mode` | `post` | `chat` makes it an assistant's message box (below). |
| `streaming` | `false` | Chat only: a reply is still arriving. Stop stands in Send's place. |
| `stopLabel` | `Stop` | The Stop button. |

Events: `submit` (the text), `cancel`, and `stop` (chat, Stop pressed).

**Other attributes go to the field.** Anything that is not a prop (`data-1p-ignore`, `autocomplete="off"`, `spellcheck`, a `data-*` hook, a listener) lands on the `<textarea>` (`[data-composer-field]`), as on `Input`. `class` and `style`'s custom properties (`--*`, as on every kit component) stay on the box. Since 0.153.0; before, every attribute landed on the box.

```vue
<Composer v-model="draft" data-1p-ignore autocomplete="off" class="max-w-md" @submit="post" />
```

## Chat: `mode="chat"`

In chat mode **Enter sends** and **Shift+Enter adds a line**. An Enter that commits an IME composition (Japanese, Chinese or Korean input) only commits the text: the composer checks `isComposing`, and Safari's `keyCode` 229, which it fires just after the composition ends. ⌘/Ctrl+Enter still sends too.

While `streaming` is true, a **Stop** button replaces Send and emits `stop`; the box stays open so Stop stays in reach, and Send and Enter wait until the reply ends, keeping the next draft in the field. Clear `v-model` in your `submit` handler, as in post mode.

A chat box shows **no Cancel**: Send is its only button, and Stop takes Send's place while a reply streams. Escape still closes it while it's empty. Post mode keeps Cancel.

```vue
<Composer v-model="draft" mode="chat" :streaming="reply.streaming" label="Message the assistant" submit-label="Send" @submit="ask" @stop="reply.abort()" />
```

Browser checks: `browser/run.mjs` (`?composer-chat`, light and dark, 1280 and 390px): Send alone when open (no Cancel) and Stop alone while streaming, Shift+Enter, both IME Enters, Enter sending, Stop replacing Send and emitting by keyboard, Enter waiting while streaming, a post-mode Composer keeping Enter as a new line, and axe with contrast.

## On the dashboard: the seamless widget

A dashboard widget whose body is a Composer is seamless too: its `headless()` returns true, so the card draws no title bar or heading above the Composer (dashboard.md). The widget's `title()` stays the card's accessible name, and passing it as the Composer's `label` names the field the same way. The body is the Composer, as in `resources/js/widgets/Post.vue`:

```php
final class PostWidget extends Widget
{
    public function title(): string { return 'Post an update'; }
    public function component(): string { return 'post'; }
    public function headless(): bool { return true; }
}
```

```vue
<Composer v-model="body" :label="widget.title" placeholder="Post an update…" @submit="post" />
```

Wrap it in a compact `BulkDrop` to take files dropped or pasted onto it, and call the slot's `browse` from an "Attach a file" button in `#tools` (as the notes composer does).

Tests: the browser suite's `?card-drawer` reads `data-1p-ignore` and `autocomplete` on the field and the class and style on the box; its seamless widget check (`dashboard.html?seamless`: no heading or title bar, the title as the card's name, at 1280 and 375px, light and dark, axe-clean) and its notes composer checks (`notes.html`): closed then open on focus, the named colour radios and Attach a file by keyboard, Remove, drop and paste, one save with exactly the listed files, then cleared; axe in light and dark, closed, open and with files.
