---
id: US-87
title: "Merchandise Picking & Member Handover"
status: done
area: merchandise
scope: extra
---

## Story

As an Activity Manager, I want a picking list for stock items and a way to mark ordered (or gifted) items handed to members — including partial handovers across meetings — so that we know what is still outstanding without tracking postage formally.

## Acceptance criteria

- Managers can generate a picking list for approved lines fulfilled from on-hand stock.
- Picking / issuing from stock reduces the simple stock quantity on that size ([US-82](US-82-merchandise-catalogue-and-stock.md)).
- Managers can mark order lines (or quantities on a line) as handed over to the member, including partial handovers over time and across deliveries from [US-86](US-86-merchandise-manufacturer-orders.md).
- Handover writes an issued-item record ([US-24](US-24-equipment-merchandise-allocation.md)).
- Collection versus post is not modelled beyond the handed-over flag.
- Domain terms: [Merchandise & Stash domain note](merchandise-stash-domain.md). Parent: [US-36](US-36-merchandise-stash-requests.md).

## Decisions

- **Handover-first:** the Merchandise **Picking** page is a ready-to-give work queue. There is no separate pick/reserve step; handing over quantity is the fulfilment write.
- **No member notices** for ready or handed over (members are usually present at handover).
- **Reservation:** stock is claimed at handover for cupboard-covered units; shortage may simply become a backorder / supplier board line.
- **Cutoff for stock lines:** once any quantity has been handed over, the member cannot amend or cancel that line ([US-83](US-83-merchandise-member-orders.md)).
- **Returns:** out of scope.
- **Gifts:** stay on Issued — historical record (no stock change) or from cupboard (decrements stock). No free £0 shop-order workflow.

## Progress

Done. **Picking** nav queue lists approved lines that are arrived (`arrived_at`) or coverable from cupboard stock (not on a supplier order). **Hand over** supports partial qty; cupboard path decrements `stock_quantity`; arrived path does not. Each handover writes `MerchandiseHistory` (`OrderHandover`) with qty + order line link. Supplier board excludes fully handed lines and fully stock-coverable unattached lines. Goods-in cannot clear `arrived_at` after handover. Gift create: historical vs from cupboard.
