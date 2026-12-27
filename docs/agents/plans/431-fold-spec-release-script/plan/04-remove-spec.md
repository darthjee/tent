# Remove the spec and verify
Last, remove the topic directory and the spec's row in `docs/agents/specs.md` (the row still says `Ready`; remove it whatever it says). Keep the index file and its table header. Check that nothing outside historical issues and plans, and the footers, still links to the removed files. Then verify:

```bash
<arcanum>/arcanum/_lib/spec_fold_check.sh <repo_path> --verify docs/agents/specs/release-script/specs.md 431
```

## Files to Change
- `docs/agents/specs/release-script/` — removed.
- `docs/agents/specs.md` — row removed.
