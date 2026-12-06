# Done state

A finished step shown as a page of its own: a thank-you after a public form, "request sent", "you're all set". Use `DoneState` from `@kit/ui`.

```vue
<DoneState
    :title="heading"
    :body="body"
    :notice="updates ? 'We’ve sent you an email to confirm your updates. Open the link in it to join the list.' : null"
    :notice-icon="Mail"
    :action="{ label: 'Back to the home page', href: '/' }"
/>
```

The pattern:

- **One column, top of the page.** A done state gets its own page (for example `kit.early_access.thanks_url`), so a phone shows it first and never below a form.
- **A success tick, not a grey one.** The icon uses the success colour, so the page reads as done and not as empty.
- **The title is the page's h1**, in the display face. Below it, one line on what happens next.
- **At most one thing still to do goes in an info notice** (an Alert): "We've sent you an email…". Wording works on any device: "Open the link", not "Tap".
- **One way on, secondary.** Nothing is left to do here, so nothing is filled. No extra margins: the layout's gap spaces it.

`DoneState` is `EmptyState` with `size="page"` and `tone="success"`. Those two props are also available on EmptyState directly. Slots: `notice` replaces the notice text, `action` the button.
