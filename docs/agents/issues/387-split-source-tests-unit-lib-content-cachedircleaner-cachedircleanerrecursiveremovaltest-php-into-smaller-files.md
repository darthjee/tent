# Issue: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRecursiveRemovalTest.php into smaller files

## Description

Part of Epic #377. Like `CacheDirCleanerRenameTest.php` and `CacheDirCleanerOrphanSweepTest.php` (each split in a sibling sub-issue of this same Epic), this file already lives inside `source/tests/unit/lib/content/CacheDirCleaner/`; only further sibling files are needed, no new subfolder.

## Problem

`CacheDirCleanerRecursiveRemovalTest.php` is 331 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's 11 test methods into sibling files in the same `CacheDirCleaner/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `CacheDirCleanerRecursiveRemovalBasicsTest.php` | Normal recursive removal and already-gone targets (`testDeletingDirThatNoLongerExistsIsSilentNoOp`, `testRefusesPathOutsideCacheLocation`, `testResolvedPathThatIsAFileIsLeftUntouched`) |
| `CacheDirCleanerRecursiveRemovalRaceTest.php` | Concurrent removal mid-walk (`testToleratesFileRemovedBetweenIterationAndUnlink`, `testToleratesSubdirectoryRemovedMidWalk`, `testRestartsWalkAndRemovesUnreachedSiblingsAfterMidWalkRace`, `testLogsSingleWarningWhenWalkFailsOnEveryAttempt`, `testSilentWhenTrashEntryRemovedByConcurrentWriterMidWalk`, `testRealFileFailureLeavesRootAndLogsOnlyHelperWarnings`) |
| `CacheDirCleanerRecursiveRemovalSymlinkSafetyTest.php` | Symlink handling during removal (`testSymlinkInsideTreeIsRemovedAndTargetUntouched`, `testSymlinkedRootIsUnlinkedAndTargetUntouched`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
