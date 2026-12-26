# Waiting for CI, stopping and resuming

Part of the [release script spec](specs.md). The steps that wait for CI are in [release-flow.md](release-flow.md).

## Waiting for CI

The script waits twice: on the PR head, and on the merge commit in `main`.

- Green requires the `test-and-release` check run to have succeeded, plus every other check run and commit status to be finished and passing (`SUCCESS`, `NEUTRAL` or `SKIPPED`). `test-and-release` is the name of the only workflow in `.circleci/config.yml`.
- `Codacy*` checks are ignored.
- A failed `gh` query is retried and is never read as green.
- A red check, a conflict or a closed PR stops the script at once.
- Poll every 30 seconds, with a 45 minute timeout for each wait. A run on `main` takes about 16 minutes.

## Stopping

On failure the script prints the reason and the PR URL, then exits. There is no automatic recovery.

| Exit code | Meaning |
| --- | --- |
| `1` | General failure |
| `2` | Wrong arguments |
| `3` | CI failed |
| `4` | Conflicts |
| `5` | Cannot merge, or timed out |

## Resuming

- Running the script again while there is an open release PR for that version resumes it instead of bumping twice. Only PRs from this repository are resumed, never PRs from forks.
- A merged but untagged release is finished by hand. The script detects this state and prints the command:

  ```bash
  git tag X.Y.Z <merge commit> && git push origin X.Y.Z
  ```

- A release branch with no PR, left by `--dry-run` or by an early failure, makes the script stop and say how to delete it.
- A tag already on the right commit is skipped. A tag on another commit stops everything. Tags are never moved.

## Open points

- Which check runs and commit statuses CircleCI reports on a PR head, compared with `main`.
- Which exit code a closed PR, a declined confirmation and an existing tag on another commit use.
- How long, and how many times, a failed `gh` query is retried, and whether retries count against the 45 minutes.
- What happens if checks have not been registered yet when a wait starts.
- How the script detects a merged but untagged release, in particular with `major`, `minor` or `patch`, which count from a version on `origin/main` that the merge has already raised.
- How a tag already on the right commit can be skipped when the version must also be higher than every existing tag.
