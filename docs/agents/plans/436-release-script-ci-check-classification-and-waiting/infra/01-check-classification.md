# Check classification

Add `scripts/release/checks.sh` with `classify_checks`. It reads lines from standard input, makes no `gh` call and prints the verdict on the first line, followed by the failed names (`red`) or pending names (`pending`), one per line.

Input line: `kind<TAB>state<TAB>name`. Kind is `check:<app slug>` or `status`.

| Kind | Passes | Pending | Fails |
| --- | --- | --- | --- |
| `check:*` | `success`, `neutral`, `skipped` | `pending` | anything else |
| `status` | `success` | `pending` | `failure`, `error`, anything else |

- Names starting with `Codacy` (case sensitive) are ignored.
- The required item is `test-and-release` with kind `check:circleci-checks`; it must be `success`. `neutral` or `skipped` makes the verdict `red`.
- Precedence: `red`, then `missing` (no required item), then `pending`, then `green`.
- Empty input is `missing`. An unknown kind or a malformed line is `red`.
- Read with `IFS=$'\t' read -r`; never evaluate a name.

Add the scenarios in `scripts/tests/release/checks_scenarios.sh`: every row of the table, the required check (success, neutral, skipped, absent, other app), the `Codacy*` exclusion, `GitGuardian` counting when present, precedence, empty and malformed input.

Relies on: [Check classification](../../../specs/release-script/ci-and-recovery.md#check-classification)

## Files to Change
- `scripts/release/checks.sh` — new classifier
- `scripts/tests/release/checks_scenarios.sh` — new scenarios
