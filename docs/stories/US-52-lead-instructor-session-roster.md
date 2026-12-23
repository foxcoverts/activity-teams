---
id: US-52
title: "Lead Instructor Session Roster"
status: done
area: bookings
scope: required
---

## Story

As a lead instructor, I want to see the qualifications and keys of the people on a booking I lead, including Scout permit restrictions, so I can decide how to deploy the team on the day.

## Acceptance criteria

- On a booking they lead, the lead can see the people on that session.
- Each person shows whether they meet the activity for this audience. Opening that shows the in-date qualifications that meet the pairing, and the lead can open a qualification's detail, including Scout permit restrictions. They can also ask to see that person's other qualifications.
- Each person shows whether they hold a key this booking needs. Opening that shows the rings they hold. The lead can also see the keys the booking needs and every ring that opens them, including a ring held by someone who is not on the session.
- A manager of the booking's team sees the same as the lead ([role order](README.md#role-order-on-a-booking)).
- A member who is neither the lead nor a manager cannot see those qualifications, restrictions, or key rings.
- Phone numbers and emergency contacts stay out of this view.
- Any other personal details about someone on the roster are shown only after the lead instructor acknowledges their proper use as required by [US-58](US-58-personal-data-viewing-acknowledgement.md).

## Progress

On the booking they lead, the lead sees the people on the session. Each person shows whether they meet the activity for its audience and whether they hold a key the session needs (award and key icons beside the name, matching the phone affordance). Tapping the row opens a compact person modal with tabs for qualifications, keys, and contact when each is allowed; markers can open the matching tab. Qualifications show the in-date ones that meet that pairing, with a way to see the others and a permit's restrictions. The pairing is [US-66](US-66-audience-qualification-requirements.md). Keys on the booking lists every ring that opens a required key, including one held by someone who is not on the session. Another member on that booking does not see the roster or those keys. A manager of the team sees the same as the lead, on the full site's manager guest list and on the phone's guest list and person screens. [US-18](US-18-lead-instructor-contact-access.md) remains the story for a lead's access to phone numbers and emergency contacts. On the phone client (`/m`), the lead's person screens include the same qualifications and keys, and are stored for offline reading for bookings today and tomorrow, with no change to who may see them. The [US-94](US-94-replayable-in-app-tours.md) **Leading a session** tour walks leads through this roster and person modal when a suitable led booking (with at least one other attendee) is on the dashboard.
