// The focus of a kit control drawn on the host's shadcn-vue Button or Checkbox. Their own focus is a 3px ring at half strength (about 2:1 on white, under WCAG
// 1.4.11's 3:1) that also turns the border to the ring. This is one solid 2px outline in `--ring`, 2px outside the control, so it never merges into a filled
// control of the same colour (a primary button, a checked box); `focus-visible:ring-0` drops the host's ring through its `cn()`. Red on an invalid control.
export const controlFocus =
    'focus-visible:ring-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-solid focus-visible:outline-ring aria-invalid:focus-visible:outline-destructive';
// On the shell's bar the outline is the bar's foreground, at full strength: `--ring` is chosen for the page and the card, not for a dark or branded bar.
export const barFocus =
    'focus-visible:outline-[color:var(--shell-bar-foreground)]';
// On an inverse surface (FloatingToolbar's pill) it is the control's own text colour, which is drawn to read on that surface.
export const inverseFocus = 'focus-visible:outline-current';
