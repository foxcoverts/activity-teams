---
id: US-84
title: "Merchandise Order Approval & Discounts"
status: done
area: merchandise
scope: extra
---

## Story

As an Activity Manager, I want to accept or decline member merchandise orders and apply discretionary discounts so that trustee / oversight stash policy (provided items, replacements, or equivalent cost off another line) is reflected before a payment request is sent.

## Acceptance criteria

- Managers of the team can accept an order or decline it with a reason (including when feedback from a manufacturer means the order cannot proceed).
- On accept, managers can adjust line amounts (full or partial discount) at their discretion; there are no fixed subsidy rules in this story.
- Managers can also apply an **order-level value discount** when the credit does not belong to a single line.
- Managers can consult the issued-items log when deciding discounts ([US-24](US-24-equipment-merchandise-allocation.md)).
- Acceptance notifies the member; decline notifies the member with the reason.
- Accepted money (line accepted unit prices, order discount, plus-VAT total when applicable, total due) is stored on the order; creating the member payment request is [US-85](US-85-merchandise-invoices.md).
- Domain terms: [Merchandise & Stash domain note](merchandise-stash-domain.md). Parent: [US-36](US-36-merchandise-stash-requests.md).

## Decisions

- **Discretion only:** managers apply external policy at acceptance (e.g. 100% off a provided polo, or reduce a hoody by that equivalent). Fixed in-app rules, allowance balances, and discount codes are deferred.
- **Line and order discounts:** per-line accepted unit price (set price or enter £ discount off list — same result) plus an optional order-level £ off the items subtotal. For plus-VAT items the snapshotted unit price is **gross**, so a line can be discounted to £0.00 including VAT. Order discount is not auto-allocated across lines.
- **VAT treatment:** **Plus VAT** rolls catalogue net into member-facing gross at the configured rate; **Inc VAT** keeps the entered gross and still contributes to Includes VAT; **No VAT** leaves amounts as entered. Discounts and totals are against what the member owes ([US-85](US-85-merchandise-invoices.md)).
- **No partial line-decline:** if personalisation or availability is wrong, decline the whole order with a clear reason. Member recovery is reopen into the basket ([US-83](US-83-merchandise-member-orders.md)). Manager recovery is **Review** (`Declined` → `Submitted`), then edit / discount / accept / re-decline with the normal Submitted tools. An unchanged member resubmit after a clarifying decline is also valid.
- **Declined ≠ Cancelled:** manager decline is its own status; member cancel stays `Cancelled`.
- **Past issues matter:** acceptance should make it easy to open the member’s issued history ([US-24](US-24-equipment-merchandise-allocation.md)) while setting discounts.
- **Manufacturer decline:** can be recorded as a decline (with reason) after the order was already in flight; exact later state machine is a build choice so long as the member sees a clear outcome.
- **System admin:** does not imply team manager; acceptance requires `manages($team)` (same pattern as other team ops).
- **Manager in-place edit** of variant / personalisation / qty is available on Submitted / Accepted (within cutoff) for conversational fixes; members use Reopen for substantive changes ([US-83](US-83-merchandise-member-orders.md)). Managers restore Declined orders via Review rather than editing while Declined.
- **Triage:** Shop attention on the Manager dashboard covers new orders and related merchandise attention ([domain note](merchandise-stash-domain.md#manager-triage-shop-attention)); amount-due-changed after safe reopen also uses inbox ([US-85](US-85-merchandise-invoices.md) / [US-83](US-83-merchandise-member-orders.md)).

## Progress

Done. Managers can set per-line prices/discounts and an order-level discount on the Items table while pending, accept (optional note) or decline (required reason), Review a Declined order back to Submitted, open History for the member, and the member gets an inbox notice on decline (and on £0 accept). `Declined` is distinct from `Cancelled`. Amount due is locked on accept ([US-85](US-85-merchandise-invoices.md)). Manager conversational line edit and member reopen/resubmit are in [US-83](US-83-merchandise-member-orders.md). Shop attention on Manager covers pending acceptance and related counts.
