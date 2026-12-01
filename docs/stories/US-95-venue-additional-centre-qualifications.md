---
id: US-95
title: "Venue Additional Centre Qualifications"
status: done
area: qualifications
scope: required
---

## Story

As an Activity Manager, I want venues that require governing-body instructor qualifications to add that bar on top of the activity’s normal lead rules so that Scout permit requirements still apply while centre rules are enforced too.

## Acceptance criteria

- A catalog venue can be marked **Requires centre qualifications?** (default off). Private / Other booking venues stay off and do not show the field.
- When the flag is off, lead and Qualified checks use the activity–audience pairing’s default qualification rows only ([US-02](US-02-activity-specific-qualification-staffing.md), [US-66](US-66-audience-qualification-requirements.md)).
- An activity–audience pairing may define an optional **additional** centre qualification set. When the booking’s venue has the flag on and that set exists, a person must meet the default rows **and** the additional rows (OR within each set, AND across sets). Scout permit rows are not dropped or replaced.
- Pairings that already use only non-Scout requirements (for example Climbing + Public with Mountain Training) need no additional set; the flag does not force a second copy of those rows.
- An additional set must include at least one requirement row, or be removed. An empty additional set cannot be saved.
- Keys stay on the activity and venue. The centre-qualification flag does not change which locks a booking needs.
- Invite preselect, guest-list Qualified, confirm, and change-lead use the same resolved rule for the booking’s venue ([US-08](US-08-smart-booking-invitee-preselection.md)).

## Progress

Done. Catalog venues have `requires_centre_qualifications` (Admin/Teams forms, list, and infolist). Activity–audience edit supports an optional centre qualification set (min one row). `ActivityAudience::metBy` AND-s defaults with centre rows when the booking venue has the flag and the set exists. Private venues are forced off. No bootstrap seed changes.
