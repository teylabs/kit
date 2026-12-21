import {
    Archive,
    ArchiveRestore,
    Ban,
    Banknote,
    Download,
    ChartColumn,
    Check,
    CircleCheck,
    Copy,
    CreditCard,
    Crown,
    Eye,
    EyeOff,
    FileText,
    FlaskConical,
    History,
    ArrowDown,
    ArrowUp,
    Image,
    Link,
    Link2,
    LockOpen,
    Mail,
    Merge,
    MessageSquare,
    Pause,
    Pencil,
    Play,
    Plug,
    Plus,
    RefreshCw,
    Replace,
    Send,
    TextAlignCenter,
    TextAlignEnd,
    TextAlignStart,
    Trash,
    Unlink,
    Unplug,
    UserCog,
    Vote,
    X,
    type LucideIcon,
} from '@lucide/vue';

// The icons an action descriptor or a toolbar item may name (`icon`, kebab case), imported by name so a bundler keeps only these. An unknown name renders no icon
// rather than an unrelated one. The editor set: align-left/center/right, arrow-up/down (move earlier or later), trash, image, eye/eye-off (a visibility toggle),
// plus, copy, chart and poll; history and mail; and every name the menu's verb defaults use (actionIconName): lock-open, x, merge, download, ban, plug, unplug,
// refresh-cw, replace, link, unlink, link-2, check, circle-check, flask-conical, play, pause, archive, archive-restore, send and crown; and user-cog (People's
// Change role).
export const actionIcons: Record<string, LucideIcon> = {
    'align-center': TextAlignCenter,
    'align-left': TextAlignStart,
    'align-right': TextAlignEnd,
    'arrow-down': ArrowDown,
    'arrow-up': ArrowUp,
    archive: Archive,
    'archive-restore': ArchiveRestore,
    ban: Ban,
    banknote: Banknote,
    chart: ChartColumn,
    check: Check,
    'circle-check': CircleCheck,
    copy: Copy,
    download: Download,
    'credit-card': CreditCard,
    crown: Crown,
    eye: Eye,
    'eye-off': EyeOff,
    'file-text': FileText,
    'flask-conical': FlaskConical,
    history: History,
    image: Image,
    link: Link,
    'link-2': Link2,
    'lock-open': LockOpen,
    mail: Mail,
    merge: Merge,
    'message-square': MessageSquare,
    pause: Pause,
    pencil: Pencil,
    play: Play,
    plug: Plug,
    plus: Plus,
    poll: Vote,
    'refresh-cw': RefreshCw,
    replace: Replace,
    send: Send,
    trash: Trash,
    unlink: Unlink,
    unplug: Unplug,
    'user-cog': UserCog,
    x: X,
};

/**
 * Dev builds only: a menu whose rows mix icons and no icons warns once (per menu instance, through the returned function), since every menu row should carry an
 * icon. The iconless rows still indent to the icon column. Production never warns.
 */
export function mixedIconsWarning(menu: string): (withIcon: boolean[]) => void {
    let warned = false;
    return (withIcon) => {
        if (warned || !import.meta.env?.DEV) return;
        if (!withIcon.includes(true) || !withIcon.includes(false)) return;
        warned = true;
        console.warn(
            `[kit] ${menu}: some menu items have an icon and some do not. Give every item an icon.`,
        );
    };
}
