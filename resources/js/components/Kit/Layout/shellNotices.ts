import { shallowReactive } from 'vue';

/*
 * The shell's notices (docs/shell.md#notices): every mounted ShellNotice, in mount order, for ShellNotices (the outlet the Workspace Layout draws in its pinned
 * top stack) to render. One list per page, so a notice may be mounted anywhere: a page, a layout slot, or a module mount rendered beside the app.
 */
export type ShellNoticeTone =
    'neutral' | 'info' | 'success' | 'warning' | 'danger';
export type ShellNoticeAction = { label: string; href?: string | null };
export type ShellNoticeEntry = {
    id: string;
    props: {
        tone: ShellNoticeTone;
        text: string;
        action?: ShellNoticeAction | null;
    };
    act: () => void;
};

export const shellNotices = shallowReactive<ShellNoticeEntry[]>([]);

let last = 0;
export const nextNoticeId = () => `shell-notice-${++last}`;
