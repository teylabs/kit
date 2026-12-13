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
 */
let centre: Component | null = null;

export function bridgeNotificationCentre(parts: {
    NotificationCenter: Component;
}): void {
    centre = parts.NotificationCenter;
}

// The server turned the centre on but the app never handed the component over: no bell, and one warning saying how.
let centreWarned = false;
export function inertiaUINotificationCentre(): Component | null {
    if (!centre && !centreWarned) {
        centreWarned = true;
        console.warn(
            "kit.notification_centre.enabled is on, but the app has not called bridgeNotificationCentre({ NotificationCenter }) from '@inertiaui/notifications-vue' in app.ts: the shell shows no bell (docs/notification-centre.md).",
        );
    }
    return centre;
}

// Unbridged, the shell's Toaster falls back to the kit's own rendering (kit toasts still show; the package's own don't) and warns once, so an app that
// upgraded before its client setup keeps working.
let warned = false;
export function inertiaUIToasts(): InertiaUIToasts | null {
    if (!bridged && !warned) {
        warned = true;
        console.warn(
            "kit.toasts.driver is inertiaui, but the app has not called bridgeInertiaUIToasts({ Toaster, toast }) from '@inertiaui/notifications-vue' in app.ts: rendering kit toasts with the kit's Toaster (docs/toasts.md#moving-an-app).",
        );
    }
    return bridged;
}
