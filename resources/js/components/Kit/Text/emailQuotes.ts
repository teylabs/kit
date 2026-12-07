/*
 * Splits a plain-text reply at its quoted tail (docs/text.md, EmailMessage `quoted`). Plain TypeScript, no DOM.
 * The tail starts at an attribution line ("On Mon, Nov 9, 2026 at 3:14 PM, Ana Lopez <ana@example.test> wrote:", which a client may wrap over two
 * lines) or, without one, at the first line of the last run of "> " lines. Everything after it must be quoted or blank: a "> " line followed by new
 * text (an inline, bottom-posted reply) is not a tail and is left alone. The quote is returned with one level of "> " removed.
 */
export type QuoteSplit = {
    body: string;
    attribution: string | null;
    quoted: string | null;
};

const QUOTED = /^\s*>/;
const WROTE = /^\s*On\b.*\bwrote:\s*$/i;

const unquote = (lines: string[]) =>
    lines
        .map((line) => line.replace(/^\s*> ?/, ''))
        .join('\n')
        .replace(/^\s*\n/, '')
        .replace(/\s+$/, '');

export function splitQuotes(text: string | null | undefined): QuoteSplit {
    const source = text ?? '';
    const lines = source.split(/\r?\n/);
    let last = lines.length - 1;
    while (last >= 0 && lines[last].trim() === '') last--;
    if (last < 0 || !QUOTED.test(lines[last]))
        return { body: source, attribution: null, quoted: null };
    // The last run of quoted (or blank) lines, back from the end.
    let start = last;
    while (
        start > 0 &&
        (QUOTED.test(lines[start - 1]) || lines[start - 1].trim() === '')
    )
        start--;
    while (lines[start].trim() === '') start++;
    // An attribution just above it, on one line or wrapped over two.
    let above = start - 1;
    while (above >= 0 && lines[above].trim() === '') above--;
    let attribution: string | null = null;
    if (above >= 0 && WROTE.test(lines[above])) {
        attribution = lines[above].trim();
        start = above;
    } else if (
        above >= 1 &&
        /wrote:\s*$/i.test(lines[above]) &&
        /^\s*On\b/i.test(lines[above - 1])
    ) {
        attribution = `${lines[above - 1].trim()} ${lines[above].trim()}`;
        start = above - 1;
    }
    const quoteFrom = attribution
        ? lines.findIndex((line, i) => i > start && QUOTED.test(line))
        : start;
    return {
        body: lines.slice(0, start).join('\n').replace(/\s+$/, ''),
        attribution,
        quoted: unquote(lines.slice(quoteFrom, last + 1)),
    };
}

// "Earlier message from Ana Lopez" from the attribution's sender, else "Earlier message".
export function quoteSummary(attribution: string | null): string {
    const match = attribution
        ? /,\s*([^,]+?)\s*(?:<[^>]*>)?\s*wrote:\s*$/i.exec(attribution)
        : null;
    const name = match?.[1].replace(/^["'\s]+|["'\s]+$/g, '');
    return name && !/^\d/.test(name) && !/\b(AM|PM)$/i.test(name)
        ? `Earlier message from ${name}`
        : 'Earlier message';
}
