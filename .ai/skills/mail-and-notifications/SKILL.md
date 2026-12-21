---
name: mail-and-notifications
description:
  Rules for outbound email, mail notifications and in-app inbox notices. Use
  when adding or changing a mailable, a notification, a RecordsInbox notice,
  digest or read-state behaviour, or tests that assert mail is queued or sent.
---

# Mail and notifications

## Queued Mail

Outbound email must leave the request on the queue. New mailables and mail notifications implement `ShouldQueue`, call `$this->afterCommit()` in the constructor, and set `$deleteWhenMissingModels = true`. `use Queueable` alone does not queue delivery.

Booking invite, update, confirm, and cancel mail already leaves the request through `SendBookingNotification`. Do not add `ShouldQueue` to those mailables, or the debounce job will enqueue a second hop. Keep `Mail::send()` inside that job.

Account emails the person is waiting for are sent immediately, not queued: the two-factor sign-in code (`EmailAuthenticationCodeNotification`), the password reset link (`PasswordResetLinkNotification`), and email verification (`VerifyEmailAddressNotification`). Each is one email to the person on screen, and the queue worker can add up to a minute. The last two replace Filament's queued `ResetPassword` and `VerifyEmail` through container bindings in `AppServiceProvider`. Do not add `ShouldQueue` to them, and do not send Filament's originals directly.

Use `Mail::assertQueued()` for queued mailables and `Mail::assertSent()` for mail sent inside `SendBookingNotification`.

## Outbound mail content

New mail follows these rules.

- Send team mail from that team's address: `mail_from_local`, or `team+{slug}` when the local part is blank. Do not send every team from the bare site address.
- The From name that will be sent is at least two words. That is `mail_from_name`, or the team name when the From name is blank. `Team::mailFromNameIsThin()` is that check. The Admin team form refuses to save a shorter name. Do not rewrite the name when sending.
- The body is more than one sentence: what happened, and what it means or what to do. A session, a comment, or a list already counts.
- A button does not repeat the raw URL underneath. Build notifications with `App\Notifications\Messages\MailMessage`, which uses `mail.notification`. That template has no “copy and paste the URL” subcopy. Do not call `action()` on Laravel's default notification template, or the repeated link comes back.
- Member-facing copy stays British English.

## Inbox notifications

Every deferrable notice stored through `RecordsInbox` has a URL from `inboxUrl()`. The inbox row opens the resource view page. That page marks the row read and redirects to the URL. It does not render the notice.

When the record that notice points at has since been removed, delete the inbox row instead of redirecting. That includes a booking, task, news post, or key, and a comment that has been removed completely. Clear the row when the record is deleted, and again when the inbox or notification panel is shown, so a row already left behind does not open a missing page. A soft-deleted comment still opens its booking or task, so that notice stays.

Give every new notice a destination: the booking, key, team, person, or list the reader should open. Do not send a notice from a branch where `inboxUrl()` would return null.

If a notice truly cannot have a destination, stop and change `ViewNotification` so it shows the message instead of redirecting. Do not add that screen before such a notice exists.

The unread badge and inbox list use `read_at`. The digest outstanding queue is rows with both `read_at` and `digest_notified_at` null. When you send that notice's own email (immediate optional mail, or a one-item digest replay) and the member can clear it in-app, call `InboxNotification::markDigestNotified()` so only `digest_notified_at` is set and the unread badge stays. Use `markReadForDelivery()` when the member opens the destination, takes an action, or marks it read. Preference-blocked sends leave both null.
