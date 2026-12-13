# Notification centre

The shell can show a bell in its top bar with the signed-in person's notifications: an unread count on the bell, a panel with the list, **Mark all as read** and an empty state. Opening a notification visits its url and marks it read. The bell is [inertiaui/notifications](https://inertiaui.com/inertia-notifications/docs)' own `NotificationCenter`, on the package's inbox channel, tables and endpoints, styled with the kit's tokens. It is off by default, and an app that doesn't turn it on gets no route, no prop and no bell.

## Turning it on

1. **Config.** Set `kit.notification_centre.enabled` to true, or `KIT_NOTIFICATION_CENTRE=true` in the environment:

   ```php
   // config/kit.php
   'notification_centre' => [
       'enabled' => (bool) env('KIT_NOTIFICATION_CENTRE', false),
   ],
   ```

2. **The migration.** The kit requires inertiaui/notifications, so Composer already has it. Publish the package's migrations and run them. They create `inbox_notifications`, `inbox_mutes`, the announcement tables, `notification_preferences`, `notification_digest_items` and `push_subscriptions`:

   ```sh
   php artisan vendor:publish --tag=inertia-notifications-migrations
   php artisan migrate
   ```

   A user model with UUID or ULID keys needs `uuidMorphs()` or `ulidMorphs()` in place of `morphs('notifiable', …)` in the published files before you run them. The kit's workspaces have integer keys, so the `context` columns need no change.

3. **The user model.** Add the package's `HasInbox` beside Laravel's `Notifiable`:

   ```php
   use Illuminate\Notifications\Notifiable;
   use InertiaUI\Notifications\Concerns\HasInbox;

   class User extends Authenticatable
   {
       use HasInbox, Notifiable;
   }
   ```

4. **The client.** `npm install @inertiaui/notifications-vue` (it needs `@inertiajs/vue3` 3.11+ and Tailwind 4.3+). In `resources/css/app.css`, import the package's theme before the kit's stylesheet and let Tailwind scan its components:

   ```css
   @import '@inertiaui/notifications-vue/theme.css';
   @import './kit.css';
   @source '../../node_modules/@inertiaui/notifications-vue/dist';
   ```

   In `resources/js/app.ts`, before `createInertiaApp()`, hand the package's component to the shell. The kit never imports the package itself, so an app without the centre builds without it:

   ```ts
   import { NotificationCenter } from '@inertiaui/notifications-vue';
   import { bridgeNotificationCentre } from '@kit/ui';

   bridgeNotificationCentre({ NotificationCenter });
   ```

   An app on the `inertiaui` toasts driver already calls `initNotifications()` and `bridgeInertiaUIToasts()` there ([toasts.md](toasts.md#moving-an-app)); keep them. With the config on but no bridge, the shell shows no bell and warns once in the console.

   [Real-time updates](#real-time-updates) and [the notifications page](#the-notifications-page) add parts to the same call.

Real-time updates and the page are off until you turn them on, each on its own:

```php
// config/kit.php
'notification_centre' => [
    'enabled' => (bool) env('KIT_NOTIFICATION_CENTRE', false),
    'broadcast' => (bool) env('KIT_NOTIFICATION_CENTRE_BROADCAST', false), // Echo over Reverb
    'poll' => env('KIT_NOTIFICATION_CENTRE_POLL'),                        // seconds, for an app without broadcasting
    'page' => (bool) env('KIT_NOTIFICATION_CENTRE_PAGE', false),           // /me/notifications
],
```

Don't call `Route::inertiaNotifications()` yourself: the kit registers the package's endpoints at `/_inertia-notifications` while the centre is on, behind `auth:web` (and `concierge.active` with workspaces). An app that already registered them keeps its own and gets none twice.

## Sending through the `inbox` channel

Any Laravel Notification reaches the bell by listing `inbox` in `via()` and building an `InboxMessage` in `toInbox()`. The title is required; the url is what opening the notification visits. `php artisan make:inbox-notification ClientAccepted` generates one.

```php
use Illuminate\Notifications\Notification;
use InertiaUI\Notifications\InboxMessage;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

class ClientAccepted extends Notification
{
    public function __construct(public Quote $quote) {}

    public function via(object $notifiable): array
    {
        return ['inbox', 'mail'];
    }

    public function toInbox(object $notifiable): InboxMessage
    {
        return InboxMessage::make(':client accepted quote :number', ['client' => $this->quote->client->name, 'number' => $this->quote->number])
            ->body('Book the job while they are keen.')
            ->url(WorkspaceUrl::full($this->quote->workspace, 'quotes/'.$this->quote->id))
            ->for($this->quote->workspace)
            ->category('clients');
    }
}

$operator->notify(new ClientAccepted($quote));
```

- **`for($workspace)`** puts the notification in that workspace's inbox. Leave it out for something personal, such as a password change, which shows in every workspace.
- **`url()`** takes a path. Use `WorkspaceUrl::full()` for a workspace page, so the link works for a person with any number of workspaces.
- **Queued sends** work as usual (`ShouldQueue`). The package's other options (`once()`, `key()`, `group()`, `collapse()`, `toast()`, `unlessReadWithin()`) are in its [sending guide](https://inertiaui.com/inertia-notifications/docs/notification-center/sending-notifications).

An operator alert that a Filament panel's bell used to show moves by adding `inbox` to the notification's `via()` and a `toInbox()` beside its `toDatabase()`. Drop `database` once the panel is gone.

## Who sees what

The package reads and changes only the signed-in person's own notifications: another person's are never listed, and opening or marking one by its id is a 404. With workspaces adopted, the kit makes the current workspace the inbox's context (`Workspaces\InboxContext`), and only one the person is an active member of, so a stale session never opens another workspace's. In a workspace, the bell, the list and **Mark all as read** cover that workspace's notifications and the ones sent for no workspace. Outside every workspace they cover all of the person's own. An app with its own idea of context sets `Inbox::resolveContextUsing()` in its `AppServiceProvider`, which boots later and wins.

## Real-time updates

Without either switch, the bell's count and list change only on an Inertia visit. With `broadcast`, a notification sent through `inbox` reaches every open page of its person the moment it is stored, so a queued job's failure shows on the bell without anyone navigating. A notification marked read in one browser shows read in the person's others too. With `poll`, the bell asks for its count every few seconds instead. The package does the work: its `InboxNotificationArrived` and `InboxChanged` broadcasts, and its client's `echo` and `poll` options. The kit turns them on and authorizes the channel.

### Broadcasting over Reverb

1. **Install broadcasting.** `php artisan install:broadcasting` installs Reverb, adds `withBroadcasting()` to `bootstrap/app.php` (the `/broadcasting/auth` route) and writes `routes/channels.php`. When it asks, install Laravel Echo too, or run `npm install @laravel/echo-vue pusher-js`. Set the Reverb connection in `.env`:

   ```sh
   BROADCAST_CONNECTION=reverb
   REVERB_APP_ID=…
   REVERB_APP_KEY=…
   REVERB_APP_SECRET=…
   REVERB_HOST=localhost
   REVERB_PORT=8080
   REVERB_SCHEME=http
   VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
   VITE_REVERB_HOST="${REVERB_HOST}"
   VITE_REVERB_PORT="${REVERB_PORT}"
   VITE_REVERB_SCHEME="${REVERB_SCHEME}"
   KIT_NOTIFICATION_CENTRE_BROADCAST=true
   ```

2. **Run Reverb and a queue worker.** `php artisan reverb:start` serves the sockets. The package's broadcasts are queued (`ShouldBroadcast`) and leave only once the transaction that stored the notification commits, so a worker must be running (`php artisan queue:work`), as in production.

3. **The client.** Configure Echo, then hand it and the package's `initNotifications` to the shell beside the bell:

   ```ts
   import { configureEcho, echo } from '@laravel/echo-vue';
   import { NotificationCenter, NotificationList, initNotifications } from '@inertiaui/notifications-vue';
   import { bridgeNotificationCentre } from '@kit/ui';

   configureEcho({ broadcaster: 'reverb' });
   bridgeNotificationCentre({ NotificationCenter, NotificationList, initNotifications, echo });
   ```

   `echo` may also be a function that returns it, such as `() => window.Echo` with `laravel-echo`. The bell listens on the channel the server names in the shared inbox and starts once the first signed-in page shows. It switches when another person signs in and stops when they sign out. After a dropped connection it asks for the count again, since Reverb doesn't replay what it missed.

**Who may listen.** The package broadcasts on Laravel's own notification channel for the user model, `App.Models.User.{id}`. While `broadcast` is on, the kit registers that channel's check after the app's `routes/channels.php`, so it replaces the starter's own line. The check admits the signed-in person whose id is in the channel name, on the `web` guard, and with workspaces adopted only while their account is active. Anyone else, a guest included, gets a 403 from `/broadcasting/auth`. A user model with its own `receivesBroadcastNotificationsOn()` names its own channel, and the app authorizes that one itself.

**Which workspace.** Each arrival carries its workspace's key, and the bell keeps only those of the workspace the page is in and those sent for no workspace, as the list does. The person's own notifications for their other workspaces do reach their socket, since one person may have two tabs in two workspaces; the bell drops them. Nobody receives another person's.

### Polling, without broadcasting

`KIT_NOTIFICATION_CENTRE_POLL=30` refreshes the bell's count every 30 seconds from the package's counts endpoint, paused while the tab is hidden. Anything under 5 seconds counts as off. Hand `initNotifications` to `bridgeNotificationCentre` as above, without `echo`. The panel loads the new notifications when it opens. With `broadcast` on as well, both run.

Without `initNotifications` in the bridge, the bell warns once in the console and updates only on a visit. With `broadcast` on and no `echo`, it warns once and listens for nothing.

## The notifications page

`KIT_NOTIFICATION_CENTRE_PAGE=true` adds `/me/notifications` (route `me.notifications`), behind the same middleware as the endpoints. The panel then ends with a **View all notifications** link to it, opened with Inertia. It is the shell's `Workspace/Notifications/Page.vue` (the shell feature installs it), which renders the package's own `NotificationList` over its `Inbox::page()` props:

- the panel's tabs (All, Unread, and Snoozed and Archived as `inbox.actions` allows) as links, `?filter=unread` and so on, with **Mark all as read** and the More actions menu;
- 20 notifications at a time (`inbox.per_page`), the next loading as the person scrolls, for history the panel's list never reaches;
- the same scope as the bell: the signed-in person's own, in the workspace they are in, and those sent for no workspace. It is an account page, so the shell offers the way back to that workspace, and its trail is home, Account, Notifications (with workspace-ui; else the page is its own root);
- with `broadcast` on, an arrival at the top, or behind a **1 new** button once the person has scrolled down;
- the kit's tokens, as on the panel, and on a phone a single column with the actions above the tabs.

Hand `NotificationList` to `bridgeNotificationCentre`, as above. Without it, the page lists nothing and warns once. An app that already has a route named `me.notifications` keeps its own.

## What the shell renders

The Workspace Layout mounts `NotificationCentre` in its top bar's actions, before the account menu, at every width: it never moves into the phone drawer. It renders only while the centre is on (`kitNotificationCentre`), the page carries a signed-in inbox (`inertiauiInbox`, null for a guest) and the app bridged the component.

- **The look.** kit.css maps every one of the package's inbox tokens onto the kit's on `[data-inbox]`: a popover surface, primary for the unread marks and the active tab, destructive for the count, the kit's `--ring` for focus. The bell takes the bar's own control styling and a 44px target. A theme changes it through the kit's tokens, not the package's.
- **Phones.** Under 40rem the panel opens as a sheet that drops from under the shell's pinned top (`--shell-top`: the bar, any [ShellNotices](shell.md#notices) and the trail), so a notice such as "Test mode" stays in view. It is as tall as its content, up to the foot of the screen, where its list scrolls; its tabs stay put while the list changes. Its footer has a **Close** button (named "Close notifications", a 44px target) beside **View all notifications**; Escape and a tap outside close it too. The package's own sheet, a fixed 85dvh from the foot of the screen, applies only outside the shell.
- **Keyboard and screen readers** are the package's: the bell is named with its count ("Notifications, 2 new"), the panel is a dialog named Notifications that takes focus, Escape closes it and returns to the bell, the tabs follow the ARIA tabs pattern, and J and K move between notifications.
- **View all notifications** ends the panel while [the page](#the-notifications-page) is on.
- **The rest of the package's panel** (the Unread, Snoozed and Archived tabs, snooze, archive and mute, selection) follows its `inbox` config (`config/inertia-notifications.php`).

## Coverage

- `composer test:notification-centre` boots a synthetic app three times. Off: no route, no `kitNotificationCentre`, a null `inertiauiInbox` and no context resolver. On: the endpoints sit behind `auth:web` and `concierge.active`, a guest is refused, and notifications sent through `inbox` from a Laravel Notification list only the person's own, scoped to the workspace they are in. Marking another person's is a 404, and Mark all as read in one workspace leaves another's unread. With only the centre on, there is no live prop, no page and nothing broadcast. Live, with a fake broadcaster in place of Reverb: each alert is broadcast as it is sent, to its own person's channel only, carrying its workspace's key (none for a personal one); Mark all as read reaches the person's other sessions; through the real `/broadcasting/auth`, the person may listen on their own channel, while another member of the same workspace, a guest and the person once deactivated get a 403, even though the app's own `channels.php` line lets anyone in. The page renders `Workspace/Notifications/Page` with only the person's own in the current workspace, the Unread filter, and 25 alerts as 20 then 5 by cursor, none repeated and none of another person's.
- `composer test:token-contrast` checks the token mapping: every text pair 4.5:1, the focus ring and unread mark 3:1, light and dark.
- The browser job (`shell.html?notifications`) runs the real package components in the real Workspace Layout at 1280 and 390px. It checks the bell's place, 44px target and name, the panel's dialog name and fit, axe with contrast, opening a notification (an Inertia visit and its read), Mark all as read, Escape back to the bell, the empty state, and no bell while the centre is off. `&live=echo`, light and dark, delivers broadcasts through a stand-in for Echo: an arrival for the workspace raises the count and leads the panel with no visit, and one for another workspace stays out. `&live=poll` raises the count from the counts endpoint with no Echo. `&page` checks the View all link and its Inertia visit, and its absence without `page`. At 390px, light and dark, under two ShellNotices, with 1 and with 25 notifications, the sheet starts at `--shell-top` with every notice uncovered, fits one notification with no blank space, runs to the foot of the screen with 25, and has a visible, named Close with a 44px target that closes it, axe-clean; at 1280 there is no Close. `&notifications-page`, light and dark, runs the shell's page with the package's `NotificationList` over 25 alerts: the title, the tabs, the kit's tokens, no sideways scroll, axe with contrast, 20 then all 25 on scrolling, and the Unread tab.
- **Not covered:** a real Reverb server and Echo client (the broadcaster and Echo are fakes), a listener whose account is deactivated while its socket stays open (the check runs when it subscribes), web push, digests and preferences, a real database other than SQLite, the RLS transaction on PostgreSQL, Safari and Firefox, and a consumer app's own build.
