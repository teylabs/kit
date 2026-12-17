# ConnectionCard

One external connection (an accounting, payments or agent provider) on a settings page. Props: `title`, `description`, `status` (`connected`, `disconnected`, `checking`, `error`), `account`, `connectedAt`, `lastCheckedAt`, `error`, `actions` (connect or disconnect descriptors) and `level`.

- The status shows as a Badge with its text (Connected, Not connected, Checking…, Failed), never colour alone.
- `disconnected` with no facts shows "Not connected yet."
- `checking` sets `aria-busy` and holds the actions busy.
- `error` is shown as an alert.
- The default slot holds extra settings; a FormCard for credentials stays a sibling section.
- The `actions` sit in the header, as an ActionCard's do (0.159): at the end, after the status badge, centred on the title and description. Below `sm` (a phone) they stack on their own line under the text, from its start edge, and the badge stays on the title's line. Before 0.159 they sat at the bottom of the body, under the facts. With no facts, state line, error or slot content the card has no body at all.

It draws its own card. It replaces the hand-rolled bordered status row on pages such as Square and Accounting settings.

Tailwind and the theme tokens only. Browser specimen: `?section-shapes` (`&dark`), with `KIT_SECTION_SHAPES_SCREENSHOT=<path prefix>` saving each scheme at 1440 and 390px.
