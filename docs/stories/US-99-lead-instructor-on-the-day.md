---
id: US-99
title: "Lead Instructor on the Day"
status: partial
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

Partial. Met on both clients: the next session I lead, notes and lead instructor notes, contact and emergency details in their windows behind US-58 (including offline on the phone), the qualifications and keys of each person on the session, directions to the venue (a venue map on the full site; on the phone, tapping the venue opens a choice of map app that can be remembered in Settings), the weather forecast (the full site can refresh it; the phone shows the cached forecast, including offline), and who attending has the keys today (the full site Keys modal; on the phone, a Key holders group under the guest list listing attending key holders and the keys they hold, or a warning when none, including offline).

Still open, because the phone does not have them yet:

- Confirm attendees and complete the debrief. Both are on the full site. The phone keeps sending the lead there until the separate roll call and debrief plans ship, which are likely where offline writes begin ([mobile-pwa.md](../mobile-pwa.md)).
