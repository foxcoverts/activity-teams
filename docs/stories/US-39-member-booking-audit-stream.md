---
id: US-39
title: "Member Booking Transparency & Audit Stream"
status: done
area: audit
scope: required
---

## Story

As a team member, I want to view contextual activity logs and change histories on specific bookings so that I can understand when and why details or attendance states were updated.

## Acceptance criteria

- Displays a contextual recent activity history feed directly on individual booking detail views.
- Clearly records timeline events such as attendance status updates, description changes, or scheduling adjustments.

## Progress

The booking view, for a manager and for a member, shows a timeline of that booking. Managers see the full audit feed (invites, removals, lead instructor notes, lead-needed markers) and can toggle **View as member** to preview the quieter member feed. Members do not see invite or removal events; lead instructor notes stay hidden unless the viewer is the lead. Attendance reads as a sentence that names who recorded it, the member, and the status. Self-responses and overrides shown to other members read as what the attendee said (for example that they can help); when a manager records attendance for you, it reads as that they recorded that you can help. Self-invites on the manager feed use “themself”. Other changes name the field, such as the start, the notes, or the status, and a cancellation keeps its reason. The member timeline keeps those names as text. The manage timeline links each teammate it names, the person who made the change and the person it is about, to that team's member page, and it does not link into the site user directory. The team-wide manager feed remains [US-38](US-38-manager-activity-audit-feed.md).

Rollcall confirmation (debrief / Confirm attendees) only writes an activity row when the attendee’s status actually changes. Those rows use past-tense “confirmed **Helped** / **Did not attend**” wording on the manager feed and are hidden from members (and from **View as member**). Confirming someone who already said they can help stamps `attendance_confirmed_at` without a timeline line.

The phone booking screen shows the same member feed, collapsed under Recent activity. A team manager on the phone sees that member feed, with lead instructor notes changes visible as they are to the lead. The manager's full audit feed and View as member stay on the full site.
