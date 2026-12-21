/* Shows reminders and blood requests while the site is closed. */

const ICON = "/default/android-chrome-192x192.png";

self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (event) =>
    event.waitUntil(self.clients.claim()),
);

self.addEventListener("push", (event) => {
    const message = event.data?.json() ?? {};

    event.waitUntil(
        self.registration.showNotification(message.title ?? "Medi RX", {
            body: message.body,
            tag: message.tag,
            renotify: Boolean(message.tag),
            icon: ICON,
            badge: ICON,
            data: { url: message.url, actions: message.actions ?? [] },
            actions: (message.actions ?? []).map(({ action, title }) => ({
                action,
                title,
            })),
        }),
    );
});

self.addEventListener("notificationclick", (event) => {
    const { url, actions } = event.notification.data ?? {};
    const button = actions?.find(({ action }) => action === event.action);

    event.notification.close();
    event.waitUntil(
        button
            ? answer(button.url, event.notification, url)
            : self.clients.openWindow(url ?? "/"),
    );
});

/** The signed link records the answer without opening the site. */
async function answer(link, notification, page) {
    let body;

    try {
        const response = await fetch(link, {
            method: "POST",
            headers: { Accept: "application/json" },
        });

        // The button is too old: the page shows what can still be done.
        if (response.status === 403) {
            await self.clients.openWindow(page);
            return;
        }

        body = (await response.json()).message;
    } catch {
        // Without internet the answer is not saved, so the reminder stays.
        await self.registration.showNotification(notification.title, {
            body: notification.body,
            tag: notification.tag,
            icon: ICON,
            badge: ICON,
            data: notification.data,
            actions: notification.data.actions.map(({ action, title }) => ({
                action,
                title,
            })),
        });
        return;
    }

    await self.registration.showNotification(notification.title, {
        body,
        tag: notification.tag,
        icon: ICON,
        badge: ICON,
        data: { url: page, actions: [] },
    });
}
