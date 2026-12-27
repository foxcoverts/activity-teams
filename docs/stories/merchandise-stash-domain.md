# Merchandise & Stash — domain note

Per-team shop for branded and personalised clothing and stash. Not booking equipment sets, not an automated entitlement engine, and not online payments. Scope is `extra`; nothing here is a relaunch blocker.

Anchor stories: [US-36](US-36-merchandise-stash-requests.md) (shop), [US-24](US-24-equipment-merchandise-allocation.md) (issued items). Children: [US-82](US-82-merchandise-catalogue-and-stock.md)–[US-87](US-87-merchandise-picking-and-handover.md).

## Glossary

| Term | Meaning |
| --- | --- |
| **Supplier** | A per-team controlled record (name + markdown notes crib sheet). Optional on catalogue items so [US-86](US-86-merchandise-manufacturer-orders.md) can group shortage / restock lines. Covers manufacturers and distributors. No supplier availability lifecycle. |
| **Catalogue item** | A sellable product on one team: title, description, image, optional supplier, optional supplier code (product/catalogue reference), availability, **VAT treatment** (No VAT / Inc VAT / Plus VAT), optional personalisation fields, and one or more variants each with a price and on-hand stock. |
| **Availability** | Lifecycle on items and variants: **draft** (being prepared) → **available** (on sale) → **mothballed** (soft-retired). Draft and mothballed are hidden from the shop; mothballing keeps past orders and issued history intact. |
| **Variant** | An issuable / orderable SKU on an item. Price, availability, and stock quantity sit on the variant. Basket and order lines reference a variant and snapshot its label. Schema: `merchandise_item_variants`. |
| **Option axis** | An optional dimension on a catalogue item (e.g. Size, Colour) with a closed list of values. Each value may carry an optional short **note** (e.g. `S` → `36-38"`) shown in shop/SKU dropdowns; notes are not part of the composed SKU label. Variants bind to one value per axis; the composed label (e.g. `M · Orange`) is derived for display. Zero axes keeps today’s free-text variant labels. Schemas: `merchandise_item_option_axes`, `merchandise_item_option_values`, `merchandise_item_variant_options`. |
| **Personalisation** | Extra free-text fields on an item (e.g. name on shirt) the member fills when ordering. A field may carry an optional per-unit surcharge; it is charged only when that field is answered and is baked into the order line unit price (and therefore into plus-VAT when the item flag is on). Closed-list personalisation is separate from SKU axes and not modelled yet. No special stock rule — personalised lines use the same cover / shortage path. |
| **Order** | A member’s request for one or more line items from that team’s catalogue. |
| **Review decision** | Manager accept or decline (with reason), including discretionary line discounts and an optional order-level value discount. |
| **Payment request** | Amount the member owes after acceptance. Payment is offline (cash, cheque, bank transfer); the site tracks awaiting payment / paid. |
| **Backorder** | Manager-built buy list for **one** supplier from accepted member lines (one open draft per supplier), exported as CSV / on-screen table to send outside the app. Cupboard extras are ordered outside the app. Model `MerchandiseBackorder`. Story file still named manufacturer orders ([US-86](US-86-merchandise-manufacturer-orders.md)). |
| **Picking list** | Ready-to-give queue ([US-87](US-87-merchandise-picking-and-handover.md)): accepted lines covered by on-hand stock (not on a backorder), or backorder lines with `arrived_at` set. Handing over quantity is the fulfilment write (no separate pick/reserve step). |
| **Goods in** | Recording arrivals against a sent backorder. Member-demand lines set `arrived_at` (whole-line) as ready to hand over (no stock bump); cupboard extras are a manual Stock edit. Manager list lives under **Orders → Goods-in**. |
| **Handover** | Marking that an ordered line (or gift) has been given to the member, including partial quantities. Collection vs post is informal. No member ready/handed notices. |
| **History** | Record that a member has received a catalogue item (from order handover or a gift recorded without a shop order). Model `MerchandiseHistory`. Gifts may be historical (no stock change) or from cupboard (decrements stock). Used for manager judgment, not auto free-item rules. Nav **Orders → History** (`/order-history`). |

## Lifecycle (happy path)

```mermaid
flowchart LR
  Browse[Browse catalogue] --> Submit[Submit order]
  Submit --> Accept[Manager accept]
  Accept --> Request[Payment request]
  Request --> Paid[Mark paid]
  Accept --> Cover{On-hand covers line?}
  Cover -->|Yes| Pick[Picking list]
  Cover -->|No| Shortage[Shortage triage]
  Shortage --> Backorder[Backorder]
  Backorder --> GoodsIn{Goods in}
  GoodsIn -->|Member demand| Ready[Ready to pick]
  Ready --> Pick
  Pick --> Hand[Handover]
  Hand --> Issued[Issued log]
```

Amend or cancel is allowed until the line has been sent on a supplier order, or until it is handed over when fulfilled from stock. Decline (manager or after supplier feedback) needs a reason.

Partial fulfilment is normal: one member order may span several supplier deliveries and several handovers.

## Ordering patterns

The same shop flow covers both:

- **Campaign / bulk supplier run** — managers leave relevant items available for a stretch (e.g. a month), members submit and amend orders while the window is open, then managers accept and raise one (or a few) supplier orders. Closing the window is operational (comms, then “send supplier order”), not an automated campaign object in the app.
- **Ad-hoc requests** — a member orders when they need something; managers accept and fulfil from stock or fold the line into the next supplier order.

No separate campaign entity is required for the first build. Availability (mothball / available) and the amend-until-sent cutoff are enough to run either pattern.

## Money and treasurer

- Catalogue items choose a **VAT treatment**: **No VAT** (as entered), **Inc VAT** (catalogue already gross; members see that amount; Includes VAT extracts the embedded portion), or **Plus VAT** (catalogue exclusive; members see gross). Mixed baskets/orders are fine — Includes VAT is computed per line. The standard rate lives in `config/merchandise.php` (`vat_rate`, default 0.20).
- For **Plus VAT**, catalogue variant prices stay **net** (managers see **plus VAT** on price helpers). The shop, basket, and order lines show **gross** to members (e.g. £13.50 net → £16.20). Order lines snapshot the member-facing unit price so managers can discount the full amount due to £0.00. `vatTotal` is the VAT already included in accepted Inc/Plus line totals (informational). **`amount_due`** / `total` = `itemsSubtotal − order_discount` (VAT is not added again). Still simple payment lines for the treasurer — not a tax invoice from the site.
- Acceptance stores accepted unit prices, an optional order-level discount, and locks **`amount_due`** on the order ([US-84](US-84-merchandise-order-approval.md), [US-85](US-85-merchandise-invoices.md)).
- [US-85](US-85-merchandise-invoices.md) tracks awaiting-payment/paid via `paid_at` on the order (no separate invoice table). £0 due is marked paid on accept.
- When due > 0, accept emails the treasurer asking them to arrange payment with the member (Cc member and manager). Optional team `treasurer_email` prefills that send. There is no in-app treasurer role and no card payments.
- Managers filter awaiting-payment orders and mark paid when money has arrived. The treasurer confirms receipt with the member outside the app.
- Partial payment, credit notes, and price disputes after pay are handled by the treasurer outside the site.
- Example without an in-app credit ledger: member paid, supplier shortfall, new order for different items — manager applies an order-level £ discount on acceptance to balance the prior credit.

## Stock

- Stock quantity is a simple integer on every variant (default 0). There is no catalogue fulfilment-type flag.
- Decreases when items are handed over from the cupboard or recorded as a cupboard gift ([US-87](US-87-merchandise-picking-and-handover.md)); managers may edit it manually (returns, sofa finds, forgotten fulfilments). Arrived supplier lines do not change stock on handover.
- Stock is claimed at handover for cupboard units; shortage becomes a supplier-order / backorder queue.
- No fancy stocktake, write-off workflow, or member-returns process in this domain.

## Entitlements and discounts

What the team covers is a **policy decision outside the app** (trustee board and the team manager’s manager). Examples of that policy, not system rules:

- First necker free; replacements charged.
- A polo (or similar) provided to members.
- The equivalent cost of a provided item taken off another (e.g. hoody priced down by the polo allowance).

Team managers apply that policy at acceptance as full or partial **line** discounts and/or an **order-level** value discount when the credit does not attach to one line. They need the issued-items log to see what someone has already had (and what was gifted outside the shop) before deciding. The app does **not** encode entitlement rules, allowance balances, or “spend the polo credit on a hoody” automation. Fixed subsidy rules and discount codes are deferred.

## Catalogue availability

- Items and variants use draft → available → mothballed. Soft-retire with mothball (not hard delete when history exists) so order history, payment records, and issued records keep a stable reference. Unused variants may still be deleted.
- An available item needs at least one available variant (and at least one image). A mothballed item needs at least one available or mothballed variant.
- Members only browse and order **available** items and variants. Managers still see draft and mothballed catalogue rows for prep, history, and re-activating.
- Shop list stays one card per catalogue item. When an item has option axes, the product view uses one select per axis (cascading from available SKUs); a complete selection resolves to a single variant. Sparse matrices are allowed (not every Size×Colour need exist). Zero-axis items keep a flat variant select when there is more than one SKU.

## Team boundary

- Suppliers, catalogue, stock, orders, payment requests, backorders, and history are **per team**.
- All current team members may order. No cross-team shopping.

## Navigation (Teams panel)

Feature-gated **Merchandise** group (Shop flag), first among Teams nav groups (then Manage, Setup, Admin). Hubs: **Items** → **Suppliers**; **Orders** → **Backorders** / **Goods-in** / **History** / **Picking**; **Shop** → **Basket**. Members see **Orders** and **Shop**→**Basket** only. Managers (and system admins for catalogue/suppliers) see staff children. Member panel later may list orders across teams and link into the Teams panel for detail — shopping stays on the team tenant.

## Manager triage {#manager-triage-shop-attention}

Shop-gated **Shop** at-a-glance strip on the Teams **Manager** dashboard and the Orders list (high, above booking triage): New orders, Payment request out of date, Needs ordering, Ready to pick (act-now colour); On order and Awaiting payment (informational). Hide zero tiles and the whole strip when every count is zero. Counts deep-link into Orders filters / Picking / Goods-in. New orders uses Status; Awaiting payment uses Payment; Needs ordering and Payment request out of date share one Orders **Summary** filter. The Shop heading has help that describes every summary, including that sending **Update payment request** clears Payment request out of date. Actionable totals fold into the Manager nav badge. Amount-due-changed also keeps its inbox cue ([US-85](US-85-merchandise-invoices.md) / [US-83](US-83-merchandise-member-orders.md)).

## Explicitly not this domain

- Booking **equipment sets** / equipment set groups (session kit).
- Automated campaign or “order by Friday” batch objects (deadlines stay informal; see Ordering patterns).
- Postage, collection method, or postal address as first-class fulfilment fields.
- Member returns, cross-team catalogue, online payment gateways.

## Notification moments

Members and/or managers should be notified (inbox and/or mail per [US-61](US-61-notification-settings.md) / [US-67](US-67-member-notification-inbox.md)) when an order is submitted, accepted or declined, payment requested, or marked paid. Managers are also notified when a safe accepted reopen changes amount due (update the treasurer). Ready-for-handover and handed-over notices are not used ([US-87](US-87-merchandise-picking-and-handover.md)).

**Digest email:** manager new-order and amount-due-changed notices are always emailable (manager responsibility, like other Manager-group mail — not opt-out via `shop.mail`). Member declined-order and stale-basket nudges use `shop.mail`. Acceptance stays inbox-only.
