---
id: US-98
title: "Mobile Phone App (PWA)"
status: done
area: bookings
scope: extra
---

## Story

As a member on my phone, I want a simple app for what needs my attention, my bookings and the people on them, including when I have no signal at the venue, so that I do not have to work through the full site on a small screen.

## Acceptance criteria

- The app lives at `/m` on the same site and sign-in as the full site. It can be added to the home screen and opens on Home. Tabs are Home, Bookings, Inbox and More.
- Home shows the same sections as the member dashboard ([US-69](US-69-member-dashboard.md) to [US-74](US-74-dashboard-latest-news.md)). Booking rows, the latest news and tasks open in the app. Debriefs and teams open on the full site. My Teams lists only teams the member belongs to.
- A member can open a booking, see its details and guest list as policy allows, and respond (yes, maybe, no). A lead instructor stepping down is asked to confirm.
- On the day, the lead instructor (and an attending manager, for the lead's phone) can open people from the guest list. Contact and emergency details follow [US-18](US-18-lead-instructor-contact-access.md) / [US-19](US-19-participant-lead-contact-access.md), behind the [US-58](US-58-personal-data-viewing-acknowledgement.md) acknowledgement. Leads also see qualifications and keys ([US-52](US-52-lead-instructor-session-roster.md)).
- The inbox lists notices and opens them in the app when the destination is there, otherwise on the full site.
- After one online visit, today's and tomorrow's bookings, their guest lists and the permitted people can be read with no connection. Contact details stay behind US-58 offline, and acknowledgements sync when back online. Responding is disabled offline and the header says the phone is offline. While online, the header shows when a save is running or incomplete.
- View full site opens the full site and keeps the member there until they open the app again.
- Behind the `mobile.auto_switch` flag, phones (not tablets) opening a full-site page that the app has are sent to the app, including the landing after sign-in. Admin is never switched.
- Every page links outwards to the full site for anything the app does not have yet; Report an incident is always on More.

## Progress

Done. Design, slices and rollout are in [mobile-pwa.md](../mobile-pwa.md). Release is setting `MOBILE_AUTO_SWITCH=true` in production. Later work (today-anchored agenda filter, calendar, profile, logbook, rollcall and debrief with an offline outbox) is listed there under After MVP and is not part of this story.

Since MVP, the booking screen also shows Under 18 and Parent on guest rows and the completed debrief in a collapsed section, online and offline. Tapping the venue opens directions in the map app of the member's choice, remembered on the device if they ask; a long press also offers Copy address. A Share button in the booking header copies or sends the booking link and, for someone invited who has not declined, adds it to their calendar or emails them the invite. Comments can be read on the booking, including offline, and posted, edited or removed while online. A `?comment=` link opens that row. Home, More and Inbox open tasks in the app: `/m/tasks` lists the member's assignments by default and can show every in-scope task from a header filter sheet, and `/m/tasks/{task}` shows the task, respond, complete, comments, share, calendar and related bookings. The booking screen lists related bookings and attached tasks; those rows stay in the app. After one online visit, a task attached to today's or tomorrow's booking can be opened from that booking with no connection. The Inbox tab shows the unread count while notices remain unread. The booking screen shows the cached weather forecast in Facts, and a collapsed Recent activity timeline as the member feed sees it, including offline. A lead or team manager also sees a Key holders group under the guest list, listing who attending has the keys today and which keys they hold, with a warning when nobody attending holds a key.
