## Inbox notifications

Every deferrable notice stored through `RecordsInbox` has a URL from `inboxUrl()`. The inbox row opens the resource view page. That page marks the row read and redirects to the URL. It does not render the notice.

When the record that notice points at has since been removed, delete the inbox row instead of redirecting. That includes a booking, task, news post, or key, and a comment that has been removed completely. Clear the row when the record is deleted, and again when the inbox or notification panel is shown, so a row already left behind does not open a missing page. A soft-deleted comment still opens its booking or task, so that notice stays.

Give every new notice a destination: the booking, key, team, person, or list the reader should open. Do not send a notice from a branch where `inboxUrl()` would return null.

If a notice truly cannot have a destination, stop and change `ViewNotification` so it shows the message instead of redirecting. Do not add that screen before such a notice exists.

The unread badge and inbox list use `read_at`. The digest outstanding queue is rows with both `read_at` and `digest_notified_at` null. When you send that notice's own email (immediate optional mail, or a one-item digest replay) and the member can clear it in-app, call `InboxNotification::markDigestNotified()` so only `digest_notified_at` is set and the unread badge stays. Use `markReadForDelivery()` when the member opens the destination, takes an action, or marks it read. Preference-blocked sends leave both null.
