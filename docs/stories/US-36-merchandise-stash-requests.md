---
id: US-36
title: "Merchandise & Stash Shop"
status: partial
area: merchandise
scope: extra
---

## Story

As a team member, I want a team shop where I can browse stash and branded clothing and place an order so that I can request kit through the team without informal side channels.

As an Activity Manager, I want that shop backed by catalogue, approval, invoicing, supplier, and handover tools so that orders move from request to paid and received in one place.

## Acceptance criteria

- Members of a team can browse that team’s merchandise catalogue and submit orders ([US-82](US-82-merchandise-catalogue-and-stock.md), [US-83](US-83-merchandise-member-orders.md)).
- Managers are notified when a new order is submitted, and can approve or reject it with discretionary discounts ([US-84](US-84-merchandise-order-approval.md)).
- Approved orders produce invoices that managers can track and mark paid, and can email onward to the treasurer ([US-85](US-85-merchandise-invoices.md)).
- Managers can raise supplier orders and picking lists, record goods in, and hand items to members, including partial fulfilment ([US-86](US-86-merchandise-manufacturer-orders.md), [US-87](US-87-merchandise-picking-and-handover.md)).
- Handed-over and gifted items appear on the issued-items log ([US-24](US-24-equipment-merchandise-allocation.md)).
- Domain terms and deferred behaviour are defined in the [Merchandise & Stash domain note](merchandise-stash-domain.md).

## Decisions

- **Umbrella:** this story is the shop-facing anchor. Build work is sliced in US-82–US-87 and US-24; this file stays the map and high-level member outcome.
- **Audience:** all current members of the team may order. Catalogue and stock are per team; no cross-team shopping.
- **Not booking kit:** unrelated to equipment sets used on bookings.
- **Payments:** offline only; the site tracks invoice paid / unpaid.
- **Stale basket nudge (consider later):** baskets persist across visits, sessions, and devices (including a reopened order sitting in the basket). Consider nudging the member if the basket has been non-empty for more than ~24 hours (or another sensible threshold) — whether that basket is a new draft or a reopened order — so they submit, cancel the reopen, or clear it. Not in the first amend/reopen slice; optional shop mail / inbox may be the channel.

## Progress

Partial. Per-team Shop feature flag; Teams **Merchandise** nav (Issued, Items, Orders, Picking, Shop with nested Basket, Supplier orders, Suppliers). Members can browse, personalise, basket, submit, and cancel submitted orders. Approval and treasurer payment tracking are in ([US-84](US-84-merchandise-order-approval.md), [US-85](US-85-merchandise-invoices.md)); catalogue suppliers + stock qty are in ([US-82](US-82-merchandise-catalogue-and-stock.md)); supplier orders (draft / send / CSV / whole-line goods in) are in ([US-86](US-86-merchandise-manufacturer-orders.md)); picking / handover are in ([US-87](US-87-merchandise-picking-and-handover.md)). **Open:** explore a goods-in entry path from **Orders** (IA) now that US-86 is closed; manager merchandise triage widgets placement — see [domain note](merchandise-stash-domain.md#manager-triage-widgets-open); consider stale-basket nudge (~24h) for new or reopened baskets. Member amend / reopen is in [US-83](US-83-merchandise-member-orders.md) (`done`).
