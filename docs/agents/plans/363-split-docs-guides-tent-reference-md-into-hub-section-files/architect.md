# architect Plan: Split docs/guides/tent/reference.md into hub + section files

Main plan: [plan.md](plan.md)

## Shared contracts

Relies on `product-dev-extending`'s old-anchor → new-file mapping in `plan.md`'s "Shared contracts" — do not run this step until the section files it produces exist, so the target paths are real.

## Implementation Steps

### Step 1 — Update inbound links in root-level and docs/agents/ files

Retarget every link below to the new file from `plan.md`'s mapping, keeping the same anchor fragment:

- `README.md:334` — `[Access log](docs/guides/tent/reference.md#access-log)` → `docs/guides/tent/reference/access-log.md#access-log`
- `README.md:335` — `[Error log](docs/guides/tent/reference.md#error-log)` → `docs/guides/tent/reference/error-log.md#error-log`
- `README.md:336` — `[Stray output](docs/guides/tent/reference.md#stray-output)` → `docs/guides/tent/reference/stray-output.md#stray-output`
- `DOCKERHUB_DESCRIPTION.md:147` — `[upgrade note](https://github.com/darthjee/tent/blob/main/docs/guides/tent/reference.md#upgrade-note)` → the same absolute-URL form, pointed at `docs/guides/tent/reference/php-error-output.md#upgrade-note`
- `DOCKERHUB_DESCRIPTION.md:183` — `[PHP error output](https://github.com/darthjee/tent/blob/main/docs/guides/tent/reference.md#php-error-output)` → the same absolute-URL form, pointed at `docs/guides/tent/reference/php-error-output.md#php-error-output`
- `docs/agents/architecture.md:285` — `[Error log](../guides/tent/reference.md#error-log)` → `../guides/tent/reference/error-log.md#error-log`
- `docs/agents/architecture.md:309` — `[PHP error output](../guides/tent/reference.md#php-error-output)` → `../guides/tent/reference/php-error-output.md#php-error-output`
- `docs/agents/architecture.md:324` — `[Server identity](../guides/tent/reference.md#server-identity)` → `../guides/tent/reference/server-identity.md#server-identity`

`docs/agents/architecture.md:275` links to `reference.md` with no anchor (`[Tent reference guide](../guides/tent/reference.md)`) — no change needed, the hub stays at the same path.

## Files to Change

- `README.md` — update 3 anchors (lines 334–336)
- `DOCKERHUB_DESCRIPTION.md` — update 2 absolute-URL anchors (lines 147, 183)
- `docs/agents/architecture.md` — update 3 anchors (lines 285, 309, 324)

## Notes

- Re-grep the repo for `reference.md` before finishing, in case a link was added since this plan was written.
- `AGENTS.md` does not list `docs/guides/tent/*.md` at all in its developer-docs table, and has no link to `reference.md` — confirmed, no change needed there.
