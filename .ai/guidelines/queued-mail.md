## Queued Mail

Outbound email must leave the request on the queue. New mailables and mail notifications implement `ShouldQueue`, call `$this->afterCommit()` in the constructor, and set `$deleteWhenMissingModels = true`. `use Queueable` alone does not queue delivery.

Booking invite, update, confirm, and cancel mail already leaves the request through `SendBookingNotification`. Do not add `ShouldQueue` to those mailables, or the debounce job will enqueue a second hop. Keep `Mail::send()` inside that job.

Account emails the person is waiting for are sent immediately, not queued: the two-factor sign-in code (`EmailAuthenticationCodeNotification`), the password reset link (`PasswordResetLinkNotification`), and email verification (`VerifyEmailAddressNotification`). Each is one email to the person on screen, and the queue worker can add up to a minute. The last two replace Filament's queued `ResetPassword` and `VerifyEmail` through container bindings in `AppServiceProvider`. Do not add `ShouldQueue` to them, and do not send Filament's originals directly.

Use `Mail::assertQueued()` for queued mailables and `Mail::assertSent()` for mail sent inside `SendBookingNotification`.
