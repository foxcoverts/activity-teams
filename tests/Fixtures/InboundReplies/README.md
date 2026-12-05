# Inbound reply fixtures

Fixture-driven cases for `App\Support\EmailReply\EmailReplyParser`.

## Layout

Each subdirectory is one case:

- `meta.json` — `id`, `description`, `source` (`plain` | `imip`), `expected_flags`, optional `expected_source_used`
- `input.txt` — plain reply text, **or**
- `input.ics` — iMIP COMMENT value (ICS-escaped), with optional `email-body.txt` fallback
- `expected.txt` — cleaned body the parser should return
- optional `payload.json` — anonymised ForwardEmail snippet for feature tests

`tests/Unit/EmailReply/EmailReplyFixtureTest` discovers every folder with `meta.json`.

## Adding a case from Admin

1. Open the inbound mail in Admin and use **Export parser fixture**.
2. Unzip into this directory under a stable slug.
3. Review `expected.txt` (seeded from the linked comment body when present — a starting point, not an accepted oracle).
4. Improve the parser if needed; keep the fixture.
5. Open a PR.

The export scrubber replaces emails, ULIDs, long tokens, and known production hosts with placeholders while keeping quote / disclaimer structure. Always spot-check before committing.
