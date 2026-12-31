---
id: US-99
title: "Lead Instructor on the Day"
status: done
area: bookings
scope: extra
---

## Story

As a lead instructor, I want everything I need to run a session in one place, before, on the day and after, whether I am on the full site at home or on my phone at the venue, so I can prepare, open up, keep everyone safe and close the session off without hunting for it.

This story is about the lead's journey across clients. It links to the stories that own each capability rather than repeating them. A criterion is met only when it works on both the full site and the phone client (`/m`, [US-98](US-98-mobile-phone-app.md)).

## Acceptance criteria

### Before the session

- The lead can see the next session they lead ([US-73](US-73-dashboard-next-led-booking.md)) and open it.
- The booking shows its notes and, for the lead, the lead instructor notes.
- The booking shows the weather forecast for the session.
- The lead can get directions to the venue in the map app of their choice.
- The lead can see whether someone attending holds a key that opens the venue, using the Keys rule in [US-03](US-03-booking-venue-access-logistics.md).

### On the day

- The lead can reach attendees' contact details and emergency contacts within the windows in [US-18](US-18-lead-instructor-contact-access.md) and [US-19](US-19-participant-lead-contact-access.md), behind the [US-58](US-58-personal-data-viewing-acknowledgement.md) acknowledgement.
- The lead can see who is qualified for the activity and audience, and who holds keys ([US-52](US-52-lead-instructor-session-roster.md)).
- The lead can see who attending has the keys today.
- On the phone, all of the above can be read with no connection after one online visit, as [US-98](US-98-mobile-phone-app.md) describes for today's and tomorrow's bookings.

### After the session

- The lead can confirm attendees (the roll call).
- The lead can complete the debrief ([US-42](US-42-post-session-debrief.md)).

## Progress

Done on both clients: the lead can prepare and open the session, access notes, lead notes, contact details and emergency contacts in their authorized windows, review qualifications and keys, get directions, and see the weather forecast. The phone also shows who attending has the keys today and keeps the authorized read data available offline. The lead can confirm attendees and complete the debrief on the phone while online, using the same attendance and debrief actions as the full site.

Offline rollcall/debrief writes remain deferred; they are not required by this story's acceptance criteria and are tracked in the [mobile PWA roadmap](../mobile-pwa.md).
