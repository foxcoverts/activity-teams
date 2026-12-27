---
id: US-72
title: "Dashboard: Responses Still Needed"
status: done
area: bookings
scope: extra
---

## Story

As a team member, I want my dashboard to show the invitations I have not answered and the bookings I answered Maybe to, so that I can confirm whether I can attend before the organisers have to chase me.

## Acceptance criteria

- Lists non-cancelled bookings starting after the [US-70](US-70-dashboard-this-week.md) window where the member's status is Awaiting response or Maybe. Bookings inside that window are shown by US-70 and are not repeated.
- The booking states are shown separately: **Awaiting response** and **Maybe**. They are not merged into one "outstanding" list.
- A third group, **Tasks**, lists open tasks where the member's assignee status is Awaiting response and the due time has not passed. Overdue invites appear under Overdue instead, and no invite also appears under Your tasks.
- Awaiting response (bookings) has no distance limit. Maybe is shown only up to three months ahead. The three-month limit applies only to the booking Maybe group. Task invites have no distance limit.
- Within each booking group, bookings are ordered by start time, soonest first. Task invites follow the task list order (priority then due).
- Each booking row shows the date and time, activity and audience, venue name, team, and a response action that opens the same modal as [US-70](US-70-dashboard-this-week.md).
- Each task invite row shows the summary with priority icon, due (red when overdue), optional venue and team, and Accept / Decline on the right with a short prompt.
- A Maybe booking row encourages the member to confirm, since they have already answered but not usefully. An Awaiting response booking row asks for a first answer. A task invite asks whether they can take it on.
- A response updates the row immediately. A booking row leaves this section when the member answers Can help or Cannot make it. A task row leaves when they Accept or Decline; Accept may then show the task under Your tasks, or keep it under Overdue if it is already past due.
- Each booking and tasks group shows five rows, with a link to the matching list (member bookings Invites tab, or member Tasks). When more than five items exist in a group, the group shows the total outstanding count.
- What counts as outstanding for bookings (Awaiting response or Maybe on a non-cancelled booking) is one shared definition, used by this section, the Invites tab on the member bookings list, and later by [US-16](US-16-invitation-nudges-reminders.md), so the dashboard, the list, and email reminders always agree. The Invites tab has no three-month limit on Maybe.
- Tentative bookings and bookings with no lead are not given extra emphasis or earlier ordering here. A readiness measure is out of scope; if one arrives later (see [US-41](US-41-tentative-booking-triage.md)) it can be added then.
- Each group is hidden when empty, and the whole section is hidden when all groups are empty, per [US-69](US-69-member-dashboard.md).

## Notes

- The three-month Maybe limit is confirmed.
- Task invites use Accept / Decline only (no Maybe), matching the task invite mail.
- [US-67](US-67-member-notification-inbox.md) now also surfaces booking and task invitations as first-class inbox rows with inline RSVP. This dashboard section remains the focus list for unanswered invitations and Maybe bookings; the notification centre is an additional surface, not a replacement, until product revisit.

## Progress

Dashboard Needs response is done. Relationship to the richer inbox centre is noted above; no criteria change yet.