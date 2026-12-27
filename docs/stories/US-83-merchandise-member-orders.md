---
id: US-83
title: "Merchandise Member Orders"
status: done
area: merchandise
scope: extra
---

## Story

As a team member, I want to place and, when still allowed, amend or cancel an order for catalogue items — including size and any personalisation — so that the team receives a clear request without chasing messages.

## Acceptance criteria

- Any current member of the team can browse that team’s **available** catalogue items and submit an order with line items (item, size, quantity, personalisation when required). Answered personalisation fields that carry a surcharge increase the line unit price ([US-82](US-82-merchandise-catalogue-and-stock.md)). Mothballed items are not offered for new orders.
- Submitting an order notifies relevant managers ([US-36](US-36-merchandise-stash-requests.md) notification moments).
- The member can amend or cancel an order (or its lines) until those lines have been sent on a manufacturer order, or until handed over when fulfilled from stock ([US-86](US-86-merchandise-manufacturer-orders.md), [US-87](US-87-merchandise-picking-and-handover.md)).
- The member can see the status of their own orders (submitted, accepted, declined, payment requested, awaiting handover, complete, etc.).
- Domain terms: [Merchandise & Stash domain note](merchandise-stash-domain.md). Acceptance/decline decisions: [US-84](US-84-merchandise-order-approval.md).

## Decisions

- **Who may order:** all current team members; not restricted to managers or leads.
- **Campaign and ad-hoc:** same order flow. A month-long push to assemble a large supplier order is just many member orders left open until managers send the manufacturer order; one-off requests use the same path ([merchandise-stash-domain.md](merchandise-stash-domain.md) Ordering patterns).
- **Cutoff:** changes stop once a line is on a sent manufacturer order, or once it is handed over from stock — whichever applies to that line.
- **Collection vs post:** informal; this story does not require postage or address fields.
- **Member amend = Reopen:** substantive member changes use **Reopen** into the basket (`Amending`), then submit. That pauses review (Submitted) or fulfilment (Accepted awaiting payment). Declined recovery uses the same path — including an unchanged resubmit after a manager query (sizes were correct), so the order returns to Submitted for review. Cancelled orders use **Reorder** (new order), not resurrecting the cancelled row.
- **Manager declined recovery:** managers use **Review** (`Declined` → `Submitted`) then normal Submitted tools. When a manager can Review, member basket Reopen is hidden for that viewer (including on their own order).
- **Safe accepted reductions in place:** awaiting-payment Accepted lines that are still amendable may qty-down / remove / cancel without re-acceptance; clamp order discount and refresh amount due. A safe reopen submit that changes amount due notifies managers to update the treasurer ([US-85](US-85-merchandise-invoices.md)). Paid locks member changes — contact the manager.
- **Managers** edit order lines in place (not via the member basket). Catalogue issues on Submitted are highlighted but Accept stays allowed.

## Progress

Done. Shop browse, basket (with catalogue issue blockers and edit), submit, Orders list/view, cancel, reopen/reorder, Accepted safe in-place reduce/remove, manager conversational line edit, resubmission callout after Accepted/Declined needs-look. Acceptance/decline/discounts remain [US-84](US-84-merchandise-order-approval.md). Stale-basket nudge and Shop mail preference are in [US-36](US-36-merchandise-stash-requests.md).
