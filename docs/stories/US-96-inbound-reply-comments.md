---
id: US-96
title: "Inbound Email & iMIP Reply Comments"
status: partial
area: communications
scope: extra
---

## Story

As a booking or task participant, I want replies I send to invitation mail (including calendar replies) to appear as clean thread comments, so discussion is not lost in signatures and quoted threads.

## Acceptance criteria

- Plain replies to `booking+` / `task+` can become thread comments when `CommentPolicy` allows. An iMIP `REPLY` uses only a calendar comment (`X-RESPONSE-COMMENT`, then VEVENT/VTODO `COMMENT`). Its email body is not a comment, including when the calendar has no comment or that comment strips to nothing.
- Quotes, Outlook `--` signatures, and Microsoft 365 / org disclaimer blocks are stripped by a local versioned parser; short genuine replies are kept.
- Non-empty cleaned comments are posted immediately (`CommentVia` `email` or `imip`) and notify as in-app comments do. Empty cleaned bodies do not create comments. A signature or org disclaimer that leaves nothing to post, including the Hinckley District Scouts disclaimer, is not a comment and does not queue for review. A Google Calendar organiser notice (“has accepted/declined this invitation”) is not a comment and does not queue for review; a note on that RSVP is kept.
- Ambiguous / heavily quoted / over-trimmed parses use inbound `Queued` (“Needs Review”) with detail starting **Comment needs review:**. Policy / routing failures use **Comment not posted:** (or existing unmapped wording). Attendance may still have been recorded.
- Comments store `via`, `inbound_mail_id`, and `parser_version` only. Raw mail stays on `InboundMail`.
- Admin inbound mail view offers Comment / Parsed / Raw body tabs, edit/delete for a linked comment, and **Export parser fixture**.
- `comments:reparse-inbound` can silently refresh non-edited comments and tidy inbox rows when a re-parse clears the body.
- Fixture corpus under `tests/Fixtures/InboundReplies/` backs unit tests; live payloads are anonymised before commit.

## Progress

Parser, provenance columns, posting from `ProcessInboundMailAction`, Admin preview/export, and re-parse command are in this repository. An iMIP `REPLY` ignores the email body and posts only a calendar comment. A reply that is only a signature or org disclaimer is applied without a review row. Remaining: product-owner acceptance on live M365 / Gmail samples, and any follow-up parser rules from exported fixtures.
