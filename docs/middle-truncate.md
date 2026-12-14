# Long file names, paths and URLs: MiddleTruncate

`MiddleTruncate` (from `@kit/ui`) shows a long file name, path or URL cut in the middle, so its start and its tail stay visible: `paraframe-brand…final.pdf`, not `paraframe-brand-guidel…`. The end of a name is usually what tells two files apart (`-v2.pdf`, `-final.pdf`), and a CSS end ellipsis hides it.

```vue
<MiddleTruncate :value="file.name" />
<MiddleTruncate :value="link.url" kind="url" />
<MiddleTruncate :value="export.path" kind="path" :min-tail="12" />
```

## What is kept

| `kind` | Head | Tail |
| --- | --- | --- |
| `file` | the start of the name | the whole extension: up to 16 letters and digits after the last dot (`.pdf`, `.tar.gz`, `.webmanifest`) |
| `path` | the root (`/`, a drive's `C:\` or a UNC `\\server\share\`, each one unit that is never cut) and what follows | the last segment, with its extension |
| `url` | the scheme and the start of the host | the last path segment; a query or fragment is cut first, down to its `?` or `#` |
| `auto` (the default) | read from the value: a scheme (`https://`) or a leading `www.` is a URL, a `/` or `\` a path, anything else a file name | |

Room left over goes two thirds to the head, one third to the tail. `min-tail` keeps at least that many characters at the end. A value that fits is shown whole, with no ellipsis. In a box too narrow for one character, the ellipsis and the extension, that much is shown and clipped.

Characters are graphemes: an emoji sequence, a flag or a letter with its accents is never split. They come from `Intl.Segmenter`, or, in a runtime without it, from a pattern that keeps ZWJ sequences, flag pairs, variation selectors, skin tones, emoji tags and combining marks with their character: it may group more than `Intl.Segmenter`, never less. Right-to-left text is cut in logical order, and the element takes its direction from the value (`dir="auto"`).

## Width, not a character count

It fits the width it is given. It measures the text with a canvas in the element's own font (size, weight, family and letter spacing), and measures again when its own box resizes (a `ResizeObserver` on the element, not the window) and when the fonts loading at mount settle or a web font later loads or fails to load (`document.fonts.ready`, `loadingdone`, `loadingerror`). After it paints, any overflow left by the browser's own shaping (an Arabic letter's joining form at the cut, kerning across it) is taken off the width and the value is cut again. A new `value`, `kind` or `min-tail` starts again with no correction.

It is a block element: give it a bounded width, as a flex child with `min-w-0`, in a table cell, or in a box of fixed width.

## Server rendering

On the server, and in the browser until it mounts, it renders the whole value with a CSS end ellipsis (`truncate`). It starts no observer or timer and touches no DOM until `onMounted`, and stops observing when it unmounts.

## Accessibility, selection and copy

The cut text stays in the element at zero size, and the drawn ellipsis is `aria-hidden`. So the accessible name (of a link around it, say), a selection and a copy are all the whole value, never the shortened one. `title` shows the whole value on hover.

## Without a component

`middleTruncate(value, width, measure, { kind, minTail })` returns `{ head, middle, tail, end, truncated }`, where `measure(text)` is the width of a string in the same unit as `width`. `head + middle + tail + end` is always the whole value; show `head`, an ellipsis when `middle` is cut, `tail`, and an ellipsis when `end` is. `truncationKind(value)` is how `auto` reads a value.

## On the server

For a label the server builds itself, `Tey\Kit\Support\MiddleTruncate` cuts to a character count instead of a width: each grapheme counts one (an emoji sequence, a flag or an accented letter is never split), and so does the ellipsis. It is opt-in: nothing in the kit calls it for you. A model calls it in its own label:

```php
use Illuminate\Support\Str;

public function label(): string
{
    return Str::middleTruncate("{$this->code} · {$this->title}", 30);
    // "A-8377 · 2009 Chevrolet Silverado C1500 LT" → "A-8377 · 2009 Chevr…o C1500 LT"
}
```

- `MiddleTruncate::cut($value, $maxChars, kind: 'auto', minTail: 0)` returns the shown string; `Str::middleTruncate()` is the same, registered by the kit's service provider unless the host has a macro of that name.
- `MiddleTruncate::parts(...)` returns `['head', 'middle', 'tail', 'end', 'truncated']`, as `middleTruncate()` does.
- The rules are the component's: a file keeps its extension, a path or URL its last segment, a URL drops its query or fragment first, and the kinds are `auto`, `file`, `path` and `url`.

Tests: `tests/MiddleTruncateCheck.php` (`composer test:middle-truncate`) holds it to the TypeScript on 2000 cases in `tests/fixtures/middle-truncate/parity.json`, which `node tests/js/middle-truncate-parity.mjs` writes from `middleTruncate.ts`; the node test fails when that file is stale.

Tests: `tests/js/middle-truncate.test.mjs` covers the truncation math (every width keeps the extension and fits, graphemes stay whole, URLs, paths, RTL, `minTail`) and the component's markup. The browser job (`?middle-truncate`) resizes each row from 120 to 400px with no overflow, reads the accessible name and a copied selection, runs axe in light and dark, and renders the component under Vue's server renderer.

## Tap to reveal

While a value is cut, MiddleTruncate is a button (`aria-expanded`, named by the whole value): a tap, click, Enter or Space shows the whole value inline,
wrapped; another tap, Escape or a tap elsewhere cuts it again. An uncut value is plain text. Inside a link, button, menu, listbox, option or tab it stays plain, so the click is theirs.
The hover `title` stays. The server twin (`Str::middleTruncate`) is plain text and has nothing to reveal.
