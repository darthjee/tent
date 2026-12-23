# Issue: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameTest.php into smaller files

## Description

Part of Epic #377. This file already lives inside `source/tests/unit/lib/content/CacheDirCleaner/`, alongside `CacheDirCleanerOrphanSweepTest.php` and `CacheDirCleanerRecursiveRemovalTest.php` (each split in a sibling sub-issue of this same Epic) and other, already small, `CacheDirCleaner` test files. Only further sibling files are needed, no new subfolder.

## Problem

`CacheDirCleanerRenameTest.php` is 450 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's 18 test methods into sibling files in the same `CacheDirCleaner/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `CacheDirCleanerRenameBasicsTest.php` | The happy-path move-to-trash (`testMovesTargetIntoTrashAndDeletesIt`, `testNamesTrashEntryAfterTheCurrentTime`, `testCustomTargetIsInvalidatedThroughTheTrash`, `testReusesExistingTrashFolder`, `testDeeperTrashNameIsCleanedNormally`) |
| `CacheDirCleanerRenameRaceTest.php` | Concurrent writers/races during rename (`testLostRaceIsSilentAndDoesNotWalk`, `testWriterRecreatingTargetAfterRenameIsLeftUntouched`) |
| `CacheDirCleanerRenameFallbackTest.php` | Falling back to in-place deletion when rename fails (`testRenameFailure*`, `testRenameThrowingIsNotPropagated`, `testNoDebugLineWhenRootVanishesDuringInPlaceDeletion`, `testTrashOccupiedByRegularFileFallsBackAndKeepsTheFile`, `testSymlinkedTrashFallsBackAndLeavesLinkTargetUntouched`, `testUnusableTrashIsSilentWhenTargetDoesNotExist`, `testMissingCacheLocationIsSilentAndNotCreated`) |
| `CacheDirCleanerRenameGuardTest.php` | Reserved/unsafe custom-target rejection (`testReservedCustomTargetIsIgnored`, `testReservedCustomTargetWithDotSegmentsIsRefusedAsUnsafe`, `testReservedCollectionAndEntityTargetsAreIgnored`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
