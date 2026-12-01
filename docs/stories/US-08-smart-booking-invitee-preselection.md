---
id: US-08
title: "Smart Booking Invitee Pre-Selection & Management"
status: done
area: bookings
scope: required
---

## Story

As an Activity Manager, I want the system to automatically evaluate activity rules and qualifications upon booking creation so that appropriate team members are pre-selected on a targeted invite screen rather than managing a bulk select-all list.

## Acceptance criteria

- When a new booking is initialised, the system runs filtering logic based on activity type, venue, and required permits.
- Presents the manager with an initial invite screen where relevant qualified members are pre-targeted.
- Replaces generic select-all or none checkbox grids with a streamlined management interface allowing smooth add and remove actions.

## Progress

The invite modal starts with people who meet the activity when it has qualification rows, and add and remove replace the checkbox list. **Remove all** clears the to-be-invited queue in one click so a manager can rebuild a smaller list. An activity with no rows starts with an empty list. A member is not assigned to a venue, so the invite list is not filtered by venue membership. The booking already has its venue: that choice selects the keys, and when the venue requires centre qualifications the Qualified check also AND-s the pairing’s additional centre rows ([US-95](US-95-venue-additional-centre-qualifications.md)). Key holders only narrows the team list to people who hold one of those keys, without changing who starts in the queue. A Qualified icon (award, shared with Qualifications navigation) opens that person's in-date qualifications for this activity, and from there their other qualifications and a permit's restrictions. A warning **No email** badge marks people whose booking mail is off, so inviting them still records the attendance without sending mail ([US-61](US-61-notification-settings.md)). A lead seeing the same details on their own booking is [US-52](US-52-lead-instructor-session-roster.md). The guest list does not show that email badge.
