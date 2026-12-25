// Push arrives empty; the newest notice is read from our own server.
self.addEventListener('push', (event) => {
  event.waitUntil(fetch('/app/notifications/latest', { credentials: 'include', headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : {}))
    .catch(() => ({}))
    .then((n) => self.registration.showNotification(n.title || 'Shopbridge', { body: n.body || 'You have a new notice.', data: n.url || '/app/notifications' })));
});
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(clients.openWindow(event.notification.data));
});
