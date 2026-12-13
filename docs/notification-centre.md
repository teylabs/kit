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

## What the shell renders

The Workspace Layout mounts `NotificationCentre` in its top bar's actions, before the account menu, at every width: it never moves into the phone drawer. It renders only while the centre is on (`kitNotificationCentre`), the page carries a signed-in inbox (`inertiauiInbox`, null for a guest) and the app bridged the component.

- **The look.** kit.css maps every one of the package's inbox tokens onto the kit's on `[data-inbox]`: a popover surface, primary for the unread marks and the active tab, destructive for the count, the kit's `--ring` for focus. The bell takes the bar's own control styling and a 44px target. A theme changes it through the kit's tokens, not the package's.
- **Phones.** Under 40rem the panel opens as a sheet at the foot of the screen.
- **Keyboard and screen readers** are the package's: the bell is named with its count ("Notifications, 2 new"), the panel is a dialog named Notifications that takes focus, Escape closes it and returns to the bell, the tabs follow the ARIA tabs pattern, and J and K move between notifications.
- **The rest of the package's panel** (the Unread, Snoozed and Archived tabs, snooze, archive and mute, selection) follows its `inbox` config (`config/inertia-notifications.php`).

## Coverage

- `composer test:notification-centre` boots a synthetic app twice. Off: no route, no `kitNotificationCentre`, a null `inertiauiInbox` and no context resolver. On: the endpoints sit behind `auth:web` and `concierge.active`, a guest is refused, and notifications sent through `inbox` from a Laravel Notification list only the person's own, scoped to the workspace they are in. Marking another person's is a 404, and Mark all as read in one workspace leaves another's unread.
- `composer test:token-contrast` checks the token mapping: every text pair 4.5:1, the focus ring and unread mark 3:1, light and dark.
- The browser job (`shell.html?notifications`) runs the real package component in the real Workspace Layout at 1280 and 390px. It checks the bell's place, 44px target and name, the panel's dialog name and fit, axe with contrast, opening a notification (an Inertia visit and its read), Mark all as read, Escape back to the bell, the empty state, and no bell while the centre is off.
- **Not covered:** real-time updates (broadcasting), web push, digests and preferences, a real database other than SQLite, the RLS transaction on PostgreSQL, Safari and Firefox, and a consumer app's own build.
