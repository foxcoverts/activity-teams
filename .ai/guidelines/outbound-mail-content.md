## Outbound mail content

New mail follows these rules.

- Send team mail from that team's address: `mail_from_local`, or `team+{slug}` when the local part is blank. Do not send every team from the bare site address.
- The From name that will be sent is at least two words. That is `mail_from_name`, or the team name when the From name is blank. `Team::mailFromNameIsThin()` is that check. The Admin team form refuses to save a shorter name. Do not rewrite the name when sending.
- The body is more than one sentence: what happened, and what it means or what to do. A session, a comment, or a list already counts.
- A button does not repeat the raw URL underneath. Build notifications with `App\Notifications\Messages\MailMessage`, which uses `mail.notification`. That template has no “copy and paste the URL” subcopy. Do not call `action()` on Laravel's default notification template, or the repeated link comes back.
- Member-facing copy stays British English.
