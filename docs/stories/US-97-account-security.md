---
id: US-97
title: "Account Security: Passwords, Two-Factor & Recovery"
status: partial
area: members
scope: extra
---

## Story

As a member, I want my account protected by a strong password and optional two-factor sign-in, with a clear way back in if I lose a factor, so that someone who learns my password cannot take over my account. As a system admin, I want Admin protected by two-factor and the tools to help a locked-out person recover.

## Acceptance criteria

- Everyone signs in on one Member login. Teams and Admin send guests there and return them to the page they asked for.
- New and changed passwords need at least 12 characters and are rejected if they appear in known data breaches. Local and testing environments are relaxed (8 characters, no breach check). Existing passwords keep working.
- Members can turn on two-factor from their account with an authenticator app (such as 1Password) with recovery codes, email codes, or both.
- Two-factor is optional for members and managers. System admins and oversight must set it up before using Admin (relaxed in local and testing).
- People get an email when their password is changed or reset, or when their two-factor settings change.
- A system admin can send a password reset link and reset someone's two-factor from the Admin person page. Both are recorded in the activity log.
- If the only system admin is locked out, `users:reset-two-factor {email}` on the server resets their two-factor.
- Members can sign in with a passkey.

## Progress

Done except passkeys. Security settings sit in the Account area (Details, Feeds, Notifications, Security and Your data under `/account/`), and the old profile, change-password, notification-settings and feeds URLs redirect there. Passkeys need a new dependency (for example `spatie/laravel-passkeys` with a Filament plugin) and are left for a follow-up. Not done: asking for the password again on sensitive admin actions, a shorter Admin idle timeout, and nudging people with older weak passwords to change them.
