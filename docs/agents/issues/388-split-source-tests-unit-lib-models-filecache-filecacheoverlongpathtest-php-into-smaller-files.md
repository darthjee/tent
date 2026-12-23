# Issue: Split source/tests/unit/lib/models/FileCache/FileCacheOverlongPathTest.php into smaller files

## Description

Part of Epic #377. This file already lives inside `source/tests/unit/lib/models/FileCache/`, alongside other, already small, `FileCache` test files. Only further sibling files are needed, no new subfolder.

## Problem

`FileCacheOverlongPathTest.php` is 306 lines long, just over the 300-line threshold set in #377.

## Solution

Split the file's 11 test methods into sibling files in the same `FileCache/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `FileCacheOverlongPathMissBehaviorTest.php` | An overlong path is always treated as a miss and left untouched (`testOverlongEntryIsNeverAHit`, `testStoreLeavesTheTreeUnchanged`, `testRemoveDoesNothing`, `testEntryPlantedAtTheTargetIsNeitherServedNorRemoved`, `testUnsafeAndOverlongPathIsOnlyReportedAsUnsafe`) |
| `FileCacheOverlongPathBoundaryTest.php` | The exact byte/character boundaries that still fit (`testSegmentOf255BytesIsStored`, `testDerivedPathOfTheLongestLengthIsStored`, `testHashOf224CharactersIsStored`) |
| `FileCacheOverlongPathLoggingTest.php` | Warning logging and truncation of logged values (`testLogsASingleWarning`, `testLoggedPathIsTruncated`, `testLoggedMethodIsTruncated`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/models/FileCache`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
