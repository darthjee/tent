# Plan: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRecursiveRemovalTest.php into smaller files

Issue: [387-split-source-tests-unit-lib-content-cachedircleaner-cachedircleanerrecursiveremovaltest-php-into-smaller-files.md](../../issues/387-split-source-tests-unit-lib-content-cachedircleaner-cachedircleanerrecursiveremovaltest-php-into-smaller-files.md)

## Overview

Split `CacheDirCleanerRecursiveRemovalTest.php` (331 lines, 11 test methods) into 3 sibling files in the same `CacheDirCleaner/` folder, grouped by scenario, with no change to test logic, assertions, or data providers. Verify test-count parity before and after.

See [tent.md](tent.md) for the full plan.
