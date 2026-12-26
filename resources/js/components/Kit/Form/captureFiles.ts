// The shared intake path behind BulkDrop: files from a paste, a drop or the picker all land in the one native file input.

/**
 * Whether `accept` (a native input's `accept`, split on commas) takes the file, as the browser's picker reads it: `.md` matches the name's extension, `image/*`
 * any type under `image/`, anything else the exact MIME type, all ignoring case. An empty list takes any file. A file a browser reports with no type (a `.md`
 * or a `.csv` on many systems) is still taken by its extension.
 */
export function acceptsFile(
    file: Pick<File, 'name' | 'type'>,
    accept: readonly string[],
): boolean {
    const entries = accept
        .map((entry) => entry.trim().toLowerCase())
        .filter(Boolean);
    if (!entries.length) return true;
    const name = file.name.toLowerCase();
    const type = file.type.toLowerCase();
    return entries.some((entry) =>
        entry.startsWith('.')
            ? name.endsWith(entry)
            : entry.endsWith('/*')
              ? type.startsWith(entry.slice(0, -1))
              : type === entry,
    );
}

/** Files `accept` takes (acceptsFile) from a paste. Ordinary text pastes are left alone. */
export function capturePaste(
    event: ClipboardEvent,
    accept: readonly string[],
): File[] {
    const files = Array.from(event.clipboardData?.files ?? []).filter((file) =>
        acceptsFile(file, accept),
    );
    if (files.length) event.preventDefault();
    return files;
}

/** The files from a drop (preventing the browser from opening them). */
export function captureDrop(event: DragEvent): File[] {
    const files = Array.from(event.dataTransfer?.files ?? []);
    if (files.length) event.preventDefault();
    return files;
}

/** Puts `files` into the native input as its value and fires `change`, so a form posts them like a picked selection. */
export function setCaptureFiles(input: HTMLInputElement, files: File[]): void {
    const transfer = new DataTransfer();
    files.forEach((file) => transfer.items.add(file));
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

/** Why a selection was refused: too many files, or the first file with an unaccepted type or over the size limit. */
export type SelectionProblem =
    { kind: 'count' } | { kind: 'type' | 'size'; name: string };

type SelectionLimits = {
    accept: readonly string[];
    maxBytes: number;
    maxFiles?: number;
};

/** Null when a selection fits: at most `maxFiles` (one by default), every file accepted (acceptsFile) and within `maxBytes`. Otherwise the first problem. A client hint only: the server checks again. */
export function checkSelection(
    files: readonly Pick<File, 'name' | 'type' | 'size'>[],
    limits: SelectionLimits,
): SelectionProblem | null {
    if (files.length > (limits.maxFiles ?? 1)) return { kind: 'count' };
    for (const file of files) {
        if (!acceptsFile(file, limits.accept))
            return { kind: 'type', name: file.name };
        if (file.size > limits.maxBytes)
            return { kind: 'size', name: file.name };
    }
    return null;
}

/** Bytes in megabytes of 1024² bytes (shown as plain "MB", the unit people read), rounded down to one decimal place so it never promises more, whole
 * numbers without one: 10, 1.5. The server's UploadLimit::message() counts the same way. */
const mebibytes = (bytes: number) => {
    const value = Math.floor((bytes / 1_048_576) * 10 + 1e-9) / 10;
    return Number.isInteger(value) ? String(value) : value.toFixed(1);
};

/** The alert sentence for a refused selection, naming the file and the reason ("setup.exe isn't an accepted type"). */
export function describeProblem(
    problem: SelectionProblem,
    limits: SelectionLimits,
): string {
    if (problem.kind === 'count')
        return `Only ${limits.maxFiles ?? 1} ${(limits.maxFiles ?? 1) === 1 ? 'file' : 'files'} at once`;
    return problem.kind === 'type'
        ? `${problem.name} isn't an accepted type`
        : `${problem.name} is over ${mebibytes(limits.maxBytes)} MB`;
}

/** "Up to 10 MB each": the fallback hint when the host supplies none. */
export function sizeHint(maxBytes: number): string {
    return `Up to ${mebibytes(maxBytes)} MB each`;
}
