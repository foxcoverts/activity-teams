---
id: US-69
title: "Member Dashboard: What Needs My Attention"
status: done
area: bookings
scope: extra
---

## Story

As a team member, I want my dashboard to show what needs my attention, most urgent first, so that I can act on this week's commitments, notices, and outstanding responses without searching through lists.

## Acceptance criteria

- The member panel dashboard is the member's landing page and replaces the current default. It is composed of Debriefs due ([US-42](US-42-post-session-debrief.md)), [US-70](US-70-dashboard-this-week.md), Overdue (open assignments whose due time has passed, including unanswered invites), [US-72](US-72-dashboard-needs-response.md), Your tasks (open tasks the member has accepted, including maybe / in process, that are not overdue), [US-73](US-73-dashboard-next-led-booking.md), and [US-74](US-74-dashboard-latest-news.md), plus the My Teams section below. Unread notices are handled by the header bell and inbox in [US-67](US-67-member-notification-inbox.md) (the Home preview in [US-71](US-71-dashboard-unread-inbox.md) is retired). Each attention section is a short preview that links to the full list; the dashboard does not duplicate booking or task management.
- Sections always appear in this order: Debriefs due, This week, Overdue, Needs your response, Your tasks, Next booking you lead, You're all caught up (when it applies), My Teams, Latest news. The order is fixed. Only visibility changes. Members cannot hide or reorder sections.
- A section with no content is not rendered at all: no heading, count, or placeholder.
- A booking appears in at most one section. A booking with an incomplete debrief appears only under Debriefs due (not This week). A booking in This week is not repeated in a later section, even if it also needs a response or is led by the member.
- "Today", "the next seven days", and the led-booking day are decided by each booking's own timezone, not the member's profile timezone.
- Every place that links to the member panel root (post-login redirect, invitation acceptance, email footers) lands on this dashboard. Nothing sends a member to the public welcome page.
- The dashboard is one combined view across all the member's teams, with the team named on each item. It has no team filter. Team filters belong on the full lists, such as news, bookings, and tasks.
- When Debriefs due, This week, Overdue, Needs your response, Your tasks, and Next booking you lead are all empty, and the member has no unread inbox notices, a single "You're all caught up" message is shown with that text as the section heading. It is not dismissible and is always shown whenever it applies. Unread inbox notices still count as attention even though they are not a dashboard section. My Teams and Latest news are informational and do not count as something needing attention, so they can appear below that message.
- My Teams lists each of the member's current teams as a card with the team avatar, name, and membership role. Each card opens that team's Teams-panel dashboard. The section is omitted when the member has no current teams. It does not affect all-caught-up visibility.
- If the attention sections are empty, the all-caught-up message points the member to open a team from My Teams below. It does not send them to the personal rota list under a "browse team bookings" label.
- A section that fails to load shows an error or is left out and logged. It is never presented as empty or as all caught up.
- Responding to a booking or task invite updates the affected sections without a page reload, and a section disappears when its last item is removed. Marking inbox notices read (header panel or Inbox page) updates badges and all-caught-up without a Home inbox section.
- Each section shows only data the member may already see. Bookings, tasks, news, and inbox rows are scoped to the member's own teams and rows, and suspended or removed team memberships contribute nothing. Phone numbers, emails, and emergency details are not shown.
- Cancelled bookings never appear. Past bookings appear only under Debriefs due while the debrief is still outstanding; elsewhere past rows are not shown (except This week's same-day ended rows that do not need a debrief, which stay dimmed per [US-70](US-70-dashboard-this-week.md)).
- Dates and times follow the display rules already used on the booking screens and omit seconds.
- The manage and admin panels are out of scope. Their attention needs differ, so each needs its own dashboard stories.

## Notes

- The news feed (`/news/{team:slug}`) and the member bookings and tasks lists (Filament team filters) already have team filters. The member Tasks list and `/m/tasks` default to assignments and can show every in-scope task; the team filter appears when the member is on more than one current tasks-enabled team. Overdue lists every open assignment past its due time, including unanswered invites, one row by default with Show more revealing up to four, then All tasks when more remain. Overdue invite rows keep Accept / Decline. Your tasks lists the remaining accepted work with the same preview. Task invites that are not overdue live under [US-72](US-72-dashboard-needs-response.md) Needs your response. `/m` Home and `/m/tasks` use the same grouping and order.
- Teams manager attention is delivered on the Teams **Manager** dashboard ([US-41](US-41-tentative-booking-triage.md), [US-80](US-80-manager-bounce-triage-dashboard.md)). Admin triage is [US-91](US-91-admin-dashboard-triage.md).
