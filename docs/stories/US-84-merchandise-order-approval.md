---
id: US-84
title: "Merchandise Order Approval & Discounts"
status: done
area: merchandise
scope: extra
---

## Story

As an Activity Manager, I want to approve or reject member merchandise orders and apply discretionary discounts so that trustee / oversight stash policy (provided items, replacements, or equivalent cost off another line) is reflected before an invoice is raised.

## Acceptance criteria

- Managers of the team can approve an order or reject it with a reason (including when feedback from a manufacturer means the order cannot proceed).
- On approve, managers can adjust line amounts (full or partial discount) at their discretion; there are no fixed subsidy rules in this story.
- Managers can also apply an **order-level value discount** when the credit does not belong to a single line.
- Managers can consult the issued-items log when deciding discounts ([US-24](US-24-equipment-merchandise-allocation.md)).
- Approval notifies the member; rejection notifies the member with the reason.
- Approved money (line approved unit prices, order discount, plus-VAT total when applicable, total due) is stored on the order; creating the member invoice is [US-85](US-85-merchandise-invoices.md).
- Domain terms: [Merchandise & Stash domain note](merchandise-stash-domain.md). Parent: [US-36](US-36-merchandise-stash-requests.md).

## Decisions

- **Discretion only:** managers apply external policy at approval (e.g. 100% off a provided polo, or reduce a hoody by that equivalent). Fixed in-app rules, allowance balances, and discount codes are deferred.
- **Line and order discounts:** per-line approved unit price (set price or enter £ discount off list — same result) plus an optional order-level £ off the items subtotal. For plus-VAT items the snapshotted unit price is **gross**, so a line can be discounted to £0.00 including VAT. Order discount is not auto-allocated across lines.
- **VAT treatment:** **Plus VAT** rolls catalogue net into member-facing gross at the configured rate; **Inc VAT** keeps the entered gross and still contributes to Includes VAT; **No VAT** leaves amounts as entered. Discounts and totals are against what the member owes ([US-85](US-85-merchandise-invoices.md)).
- **No partial line-reject:** if personalisation or availability is wrong, reject the whole order with a clear reason. Member recovery is reopen into the basket ([US-83](US-83-merchandise-member-orders.md)). Manager recovery is **Review** (`Rejected` → `Submitted`), then edit / discount / approve / re-reject with the normal Submitted tools. An unchanged member resubmit after a clarifying reject is also valid.
- **Rejected ≠ Cancelled:** manager rejection is its own status; member cancel stays `Cancelled`.
- **Past issues matter:** approval should make it easy to open the member’s issued history ([US-24](US-24-equipment-merchandise-allocation.md)) while setting discounts.
- **Manufacturer reject:** can be recorded as a rejection (with reason) after the order was already in flight; exact later state machine is a build choice so long as the member sees a clear outcome.
- **System admin:** does not imply team manager; approval requires `manages($team)` (same pattern as other team ops).
- **Manager in-place edit** of variant / personalisation / qty is available on Submitted / Approved (within cutoff) for conversational fixes; members use Reopen for substantive changes ([US-83](US-83-merchandise-member-orders.md)). Managers restore Rejected orders via Review rather than editing while Rejected.
- **Triage:** Shop attention on the Manager dashboard covers new orders and related merchandise attention ([domain note](merchandise-stash-domain.md#manager-triage-shop-attention)); amount-due-changed after safe reopen also uses inbox ([US-85](US-85-merchandise-invoices.md) / [US-83](US-83-merchandise-member-orders.md)).

## Progress

Done. Managers can set per-line prices/discounts and an order-level discount on the Items table while pending, approve (optional note) or reject (required reason), Review a Rejected order back to Submitted, open History for the member, and the member gets an inbox notice on reject (and on £0 approve). `Rejected` is distinct from `Cancelled`. Amount due is locked on approve ([US-85](US-85-merchandise-invoices.md)). Manager conversational line edit and member reopen/resubmit are in [US-83](US-83-merchandise-member-orders.md). Shop attention on Manager covers pending approval and related counts.
