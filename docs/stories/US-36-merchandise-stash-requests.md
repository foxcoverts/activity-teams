---
id: US-36
title: "Merchandise & Stash Shop"
status: done
area: merchandise
scope: extra
---

## Story

As a team member, I want a team shop where I can browse stash and branded clothing and place an order so that I can request kit through the team without informal side channels.

As an Activity Manager, I want that shop backed by catalogue, acceptance/decline decisions, payment-request workflows, supplier, and handover tools so that orders move from request to paid and received in one place.

## Acceptance criteria

- Members of a team can browse that team’s merchandise catalogue and submit orders ([US-82](US-82-merchandise-catalogue-and-stock.md), [US-83](US-83-merchandise-member-orders.md)).
- Managers are notified when a new order is submitted, and can accept or decline it with discretionary discounts ([US-84](US-84-merchandise-order-approval.md)).
- Accepted orders produce payment requests that managers can track and mark paid, and can email onward to the treasurer ([US-85](US-85-merchandise-invoices.md)).
- Managers can raise supplier orders and picking lists, record goods in, and hand items to members, including partial fulfilment ([US-86](US-86-merchandise-manufacturer-orders.md), [US-87](US-87-merchandise-picking-and-handover.md)).
- Handed-over and gifted items appear on the issued-items log ([US-24](US-24-equipment-merchandise-allocation.md)).
- Domain terms and deferred behaviour are defined in the [Merchandise & Stash domain note](merchandise-stash-domain.md).

## Decisions

- **Umbrella:** this story is the shop-facing anchor. Build work is sliced in US-82–US-87 and US-24; this file stays the map and high-level member outcome.
- **Audience:** all current members of the team may order. Catalogue and stock are per team; no cross-team shopping.
- **Not booking kit:** unrelated to equipment sets used on bookings.
- **Payments:** offline only; the site tracks paid / awaiting payment.
- **Stale basket nudge:** baskets persist across visits, sessions, and devices (including a reopened order sitting in the basket). The daily combined digest records an emailable inbox nudge when a basket has been idle ≥12 hours since the last line update. Fresh and reopen baskets both qualify. Copy distinguishes a paused amending order from a forgotten draft. Focused mail lists basket lines when that notice is the only emailable item; otherwise the digest notification count covers it. No re-nudge until the member changes the basket after the previous nudge. Members can opt out of Shop mail; the inbox row still appears.

## Progress

Done. Per-team Shop feature flag; Teams **Merchandise** hubs (**Items**→**Suppliers**, **Orders**→**Backorders**/**Goods-in**/**History**/**Picking**, **Shop**→**Basket**). Children US-82–US-87 and US-24 are `done`. Manager Shop attention (dashboard + Orders header). Stale-basket nudge via combined digest (Shop mail preference + inbox).
