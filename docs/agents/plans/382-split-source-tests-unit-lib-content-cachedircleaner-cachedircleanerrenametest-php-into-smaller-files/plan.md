# Plan: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameTest.php into smaller files

Issue: [382-split-source-tests-unit-lib-content-cachedircleaner-cachedircleanerrenametest-php-into-smaller-files.md](../../issues/382-split-source-tests-unit-lib-content-cachedircleaner-cachedircleanerrenametest-php-into-smaller-files.md)

## Overview

Split `CacheDirCleanerRenameTest.php` (450 lines, 18 test methods) into 4 sibling files in the same `CacheDirCleaner/` folder, grouped by scenario, with no change to test logic, assertions, or data providers. Verify test-count parity before and after.

See [tent.md](tent.md) for the full plan.
