---
id: US-22
title: "Team & Multi-Activity Task Management"
status: done
area: safety
scope: required
---

## Story

As an Activity Manager, I want to create, prioritise, assign, and track operational tasks (such as maintenance items and equipment checks) scoped to specific activity teams.

## Acceptance criteria

- Managers add tasks with titles, notes, due dates, priorities, and an optional venue (catalog, Other private venue, or none). Status defaults to needs-action (shown as **Not started**) and is not chosen on the create form; Start / Complete / Cancel / Reopen actions drive status. Delete is only available after cancel, like bookings. The task view hides Venue when none is set. VTODO omits `LOCATION` when there is no venue.
- Team-scoped filtering with collaborative status updates (members can mark complete / incomplete via the status control: open ↔ completed, and cancelled → not started).
- Task view shows a Recent activity timeline (same activitylog pattern as bookings), with teammate links for managers.
- Per-team Features flag controls Tasks navigation and create/attach surfaces without heavy extra queries when the team is already loaded.
- Tasks attach to bookings many-to-many (Add existing / Add new from an Add group on the booking Tasks panel; new tasks inherit the booking venue).
- Todo-list style complete control to the left of the title (radio-style hollow / filled circle).
- Subscription feeds: `tasks.ics` (VTODO) and `everything.ics` (bookings VEVENT + tasks VTODO), sharing `feed_token`. VTODO includes `RELATED-TO` booking UIDs when linked.
- When a task goes overdue, the next daily digest run sends one **Task overdue** notice to the assignee (unless they declined) and each active team manager. The notice is cleared for everyone when the task is completed or cancelled. Moving the due date into the future allows another notice; moving it to another past date does not.
- Legacy `todos` import into team tasks (legacy location becomes a private task venue) and enables the Climbing team Tasks feature.

## Progress

Done for the criteria above, including optional venue-backed location and action-driven status. Single-assignee iMIP, per-task ICS download/force-send, `rota.ics` assigned VTODOs, and the US-61 `tasks` mail group are [US-79](US-79-task-assignees-and-imip.md) (done). The member panel Tasks list defaults to the signed-in user's assignments (including needs-action) across current tasks-enabled memberships, with an All tab for every in-scope task. The team filter lists those memberships and appears when there is more than one. System admin alone does not add teams or tasks. Rows open the teams task view. Member and team dashboards show Overdue first (past-due assignments, including unanswered invites with Accept / Decline), then unanswered invites that are not overdue under Needs your response, then a compact Your tasks preview for remaining accepted work (priority icon, red overdue due chips, one row by default with Show more). Task Recent activity follows the same manager/member audience pattern as bookings: managers see assign/invite and clear events and can **View as member**; members do not see invite or clear events, and assignee responses use the same friendly self / for-you / said-they wording. Overdue notices are inbox rows recorded at the start of the combined digest. A single notice is emailed on its own from the team address, and several are counted in that team's digest. They follow the `tasks.updates` mail preference. Tasks already overdue when this shipped were marked as notified, so they do not send a notice.
