import type { Component } from 'vue';
import { applyFormDefaults } from '../Form/formDefaults';

/*
 * The client half of `kit.toasts.driver` `inertiaui` (docs/toasts.md#inertia-notifications). The kit never imports @inertiaui/notifications-vue itself, so a
 * host on the kit's own Toaster builds without it; a host that moved hands the package's Toaster and toast() over once, in app.ts, with
 * `bridgeInertiaUIToasts({ Toaster, toast })` (both from @inertiaui/notifications-vue; docs/toasts.md has the setup).
 * The shell's <Toaster> then mounts the package's Toaster at the kit's resolved position and offsets, and keeps the trigger (pulse, fly-out, anchored),
 * the `kit:toast` history event, `kit:toast:show` and the new-version notice working on top of it.
 */
type ToastCall = (title: string, options?: Record<string, unknown>) => string;
export type InertiaUIToastFunction = ToastCall & {
    dismiss: (id?: string) => void;
};
export type InertiaUIToasts = {
    Toaster: Component;
    toast: InertiaUIToastFunction;
};

let bridged: InertiaUIToasts | null = null;

// Every app entry on the default toasts driver calls this before mounting, so it also applies the kit's <Form> defaults (saved forms stop being dirty):
// an opt-in line of its own was easy to miss (docs/submit-form.md).
export function bridgeInertiaUIToasts(parts: InertiaUIToasts): void {
    bridged = parts;
    applyFormDefaults();
}

/*
 * The client half of `kit.notification_centre.enabled` (docs/notification-centre.md): the app hands inertiaui/notifications' NotificationCenter over once, in
 * app.ts, with `bridgeNotificationCentre({ NotificationCenter })`, and the shell's NotificationCentre mounts it in the top bar on the kit's tokens. It is a
 * call of its own, so an app on the `kit` toasts driver can have the bell without handing over the package's Toaster.
 * Two more parts are optional, each for a switch of its own: `initNotifications` (and `echo`, Laravel Echo or a function returning it) for real-time updates
 * (`broadcast` or `poll`), which the bell configures from `kitNotificationCentreLive`; `NotificationList` for the notifications page (`page`); and
 * `NotificationPreferences` for the preferences page (`preferences`).
 */
// The parts of Laravel Echo the package uses, mirrored from @inertiaui/notifications-vue's own EchoChannelLike and EchoLike (the kit never imports the package,
// not even its types, so an app without it still type-checks). Its initNotifications takes these, so they must match: private() returns a channel.
export type EchoChannelLike = {
    listen(event: string, callback: (payload: unknown) => void): unknown;
    stopListening(
        event: string,
        callback?: (payload: unknown) => void,
    ): unknown;
};
export type EchoLike = {
    private(channel: string): EchoChannelLike;
    socketId(): string | null | undefined;
    connector?: {
        onConnectionChange?(callback: (status: string) => void): unknown;
    };
};
export type NotificationCentreParts = {
    NotificationCenter: Component;
    NotificationList?: Component;
    // With `kit.notification_centre.preferences`: the account's notification preferences page.
    NotificationPreferences?: Component;
    initNotifications?: (options: {
        inbox: {
            echo?: EchoLike | (() => EchoLike | undefined) | null;
            poll?: number | false;
        };
    }) => void;
    echo?: EchoLike | (() => EchoLike | undefined);
};
// What the server shares while broadcasting or polling is on (`kitNotificationCentreLive`).
export type NotificationCentreLive = {
    broadcast: boolean;
    poll: number | null;
};

let centre: NotificationCentreParts | null = null;

export function bridgeNotificationCentre(parts: NotificationCentreParts): void {
    centre = parts;
    configured = null;
}

// The server turned the centre on but the app never handed the component over: no bell, and one warning saying how.
const warned = new Set<string>();
function warnOnce(key: string, message: string): void {
    if (!warned.has(key)) {
        warned.add(key);
        console.warn(message);
    }
}

export function inertiaUINotificationCentre(): Component | null {
    if (!centre)
        warnOnce(
            'centre',
            "kit.notification_centre.enabled is on, but the app has not called bridgeNotificationCentre({ NotificationCenter }) from '@inertiaui/notifications-vue' in app.ts: the shell shows no bell (docs/notification-centre.md).",
        );
    return centre?.NotificationCenter ?? null;
}

export function inertiaUINotificationList(): Component | null {
    if (!centre?.NotificationList)
        warnOnce(
            'list',
            "kit.notification_centre.page is on, but the app has not handed NotificationList from '@inertiaui/notifications-vue' to bridgeNotificationCentre in app.ts: the notifications page lists nothing (docs/notification-centre.md#the-notifications-page).",
        );
    return centre?.NotificationList ?? null;
}

// The preferences page shows but the app handed over no preferences component: the page says so, and the console says how, once.
export function inertiaUINotificationPreferences(): Component | null {
    if (!centre?.NotificationPreferences)
        warnOnce(
            'preferences',
            "kit.notification_centre.preferences is on, but the app has not handed NotificationPreferences from '@inertiaui/notifications-vue' to bridgeNotificationCentre in app.ts: the preferences page shows no preferences (docs/notification-centre.md#preferences-and-digests).",
        );
    return centre?.NotificationPreferences ?? null;
}

/*
 * Real-time updates, configured on the package's own client once per setting (a visit that shares the same one changes nothing): Echo on the person's private
 * channel (the shared inbox names it) while `broadcast` is on, else none, and the count refresh every `poll` milliseconds, which the package pauses while the
 * tab is hidden. Without broadcasting or polling (null) nothing is configured, so the package keeps whatever the app set itself.
 */
let configured: string | null = null;
export function configureNotificationCentreLive(
    live: NotificationCentreLive | null | undefined,
): void {
    if (!live || !centre) return;
    const key = JSON.stringify(live);
    if (key === configured) return;
    if (!centre.initNotifications) {
        warnOnce(
            'init',
            "kit.notification_centre's broadcast or poll is on, but the app has not handed initNotifications from '@inertiaui/notifications-vue' to bridgeNotificationCentre in app.ts: the bell updates only on a visit (docs/notification-centre.md#real-time-updates).",
        );
        return;
    }
    if (live.broadcast && !centre.echo)
        warnOnce(
            'echo',
            'kit.notification_centre.broadcast is on, but the app has not handed its Laravel Echo to bridgeNotificationCentre({ echo }) in app.ts: the bell listens for nothing (docs/notification-centre.md#real-time-updates).',
        );
    configured = key;
    centre.initNotifications({
        inbox: {
            echo: live.broadcast ? (centre.echo ?? null) : null,
            poll: live.poll ?? false,
        },
    });
}

// Unbridged, the shell's Toaster falls back to the kit's own rendering (kit toasts still show; the package's own don't) and warns once, so an app that
// upgraded before its client setup keeps working.
export function inertiaUIToasts(): InertiaUIToasts | null {
    if (!bridged)
        warnOnce(
            'toasts',
            "kit.toasts.driver is inertiaui, but the app has not called bridgeInertiaUIToasts({ Toaster, toast }) from '@inertiaui/notifications-vue' in app.ts: rendering kit toasts with the kit's Toaster (docs/toasts.md#moving-an-app).",
        );
    return bridged;
}
