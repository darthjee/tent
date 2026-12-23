# Issue: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepTest.php into smaller files

## Description

Part of Epic #377. This file already lives inside `source/tests/unit/lib/content/CacheDirCleaner/`, alongside `CacheDirCleanerRenameTest.php` and `CacheDirCleanerRecursiveRemovalTest.php` (each split in a sibling sub-issue of this same Epic). Only further sibling files are needed, no new subfolder.

## Problem

`CacheDirCleanerOrphanSweepTest.php` is 383 lines long, over the 300-line threshold set in #377.

## Solution

Split the file's 18 test methods into sibling files in the same `CacheDirCleaner/` folder, namespace unchanged:

| Section file | Scenario covered |
| --- | --- |
| `CacheDirCleanerOrphanSweepBasicsTest.php` | Which orphans get swept and when (`testSweepsOrphanOlderThanTheGracePeriod`, `testSweepsOrphanExactlyAsOldAsTheGracePeriod`, `testLeavesYoungEntriesAlone`, `testSweepsOnlyOneOrphanPerCall`, `testLeavesForeignNamesAlone`, `testKeepsTheTrashFolder`) |
| `CacheDirCleanerOrphanSweepClaimRaceTest.php` | Claiming an orphan under concurrent sweepers (`testClaimsOrphanUnderAFreshEntryName`, `testOrphanClaimedByAnotherSweeperIsSilent`, `testTriesNextOrphanAfterLosingAClaim`, `testClaimFailureIsLoggedAndStopsTheSweep`) |
| `CacheDirCleanerOrphanSweepSymlinkSafetyTest.php` | Symlink handling while sweeping (`testUnlinksTopLevelLinkWithoutFollowingIt`, `testDoesNotFollowLinksNestedInAnOrphan`, `testRemovesOrphanWhichIsAPlainFile`, `testDoesNotSweepThroughASymlinkedTrash`) |
| `CacheDirCleanerOrphanSweepTrashInteractionTest.php` | Interaction with the trash folder during/after sweeping (`testSweepDoesNotCreateTheTrash`, `testSweepsAfterDeletingTheTarget`, `testSweepsAfterTheInPlaceFallback`, `testSweepsWhenTheCallHasNothingToDelete`) |

Refine the exact grouping during `discuss-issue`/`plan-issue` if a better split emerges.

## Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner`) before and after and confirm the same number of tests and assertions pass.

## Scope

In scope: moving test methods into new sibling files in the existing folder.

Out of scope: changing any test logic, assertions, or data providers.

Owning agent: `tent`.
