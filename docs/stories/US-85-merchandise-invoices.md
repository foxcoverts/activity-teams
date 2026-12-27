---
id: US-85
title: "Merchandise Payment Requests & Treasurer Handoff"
status: done
area: merchandise
scope: extra
---

## Story

As an Activity Manager, I want accepted merchandise orders to lock what is owed, ask the treasurer to arrange payment with the member, and let me mark payment received so that we track who still owes money without taking payments on the site.

## Acceptance criteria

- On accept, the order locks **amount due** from accepted line amounts (member-facing, already gross for Plus VAT) and order-level discount ([US-84](US-84-merchandise-order-approval.md)).
- When amount due is greater than zero, accept collects a treasurer email (prefilled from the team default when set) and queues a **request that the treasurer arrange payment with the member** (To treasurer; Cc member and manager; Reply-To manager). Simple payment lines with an optional “includes VAT” note — not a tax invoice from the site.
- When amount due is zero, the order is marked paid immediately; the member gets an accepted / nothing-to-pay inbox notice; no treasurer mail.
- Managers can filter awaiting-payment orders, mark paid when cash/cheque/transfer is in, and resend the treasurer request while awaiting payment. If amount due has changed since the last request, the action and mail ask the treasurer to **update** the payment request; otherwise they stay a normal request.
- No member paid notice from the app (treasurer confirms receipt outside). No amount-due inbox notice when due > 0 (member is Cc’d on the treasurer request).
- The site does not process card or other online payments. There is no separate invoice entity or Invoices navigation.
- Domain terms: [Merchandise & Stash domain note](merchandise-stash-domain.md). Parent: [US-36](US-36-merchandise-stash-requests.md).

## Decisions

- **Money on the order:** `amount_due` (default 0) and `paid_at`; payment status None / Awaiting payment / Paid. No `merchandise_invoices` table.
- **Request vs invoice:** the app asks the treasurer to arrange payment; it does not send an invoice on their behalf. Each send stores the amount due that was emailed (`treasurer_invoice_amount_due`); a later send uses update wording only when amount due differs.
- **Safe reopen amount change:** when a member’s safe reopen keeps the order Accepted but changes amount due, managers get an inbox notice to update the treasurer; sending that update clears the notice. Triage-widget home still open — see [domain note](merchandise-stash-domain.md#manager-triage-widgets-open).
- **Team `treasurer_email`:** optional Admin field, visible only when Shop is on (live). Prefills accept/resend.
- **Payment methods / credit notes / expire awaiting-payment orders:** out of scope; treasurer owns real invoicing and receipt confirmation.
- **Outstanding triage widget:** still open with other merchandise widgets — see [domain note](merchandise-stash-domain.md#manager-triage-widgets-open).
- **“Invoice sent” chase state / treasurer login:** deferred until needed.

## Progress

Done for this slice. Accept locks amount due (including plus-VAT when catalogue lines require it); £0 auto-paid with notice; due > 0 queues treasurer request (with VAT row when applicable) and shows awaiting payment on Orders; mark paid and resend on the order view (update wording only when amount due changed since the last request); optional team treasurer email. Shop summary **Payment request out of date** lists unpaid orders whose amount due no longer matches the last treasurer request; sending **Update payment request** clears that status.
