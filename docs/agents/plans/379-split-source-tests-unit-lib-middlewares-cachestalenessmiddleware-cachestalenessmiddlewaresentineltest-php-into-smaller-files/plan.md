# Plan: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelTest.php into smaller files

Issue: [379-split-source-tests-unit-lib-middlewares-cachestalenessmiddleware-cachestalenessmiddlewaresentineltest-php-into-smaller-files.md](../issues/379-split-source-tests-unit-lib-middlewares-cachestalenessmiddleware-cachestalenessmiddlewaresentineltest-php-into-smaller-files.md)

## Overview

Splits the 775-line `CacheStalenessMiddlewareSentinelTest.php` (29 test methods) into four sibling test files inside the existing `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/` folder, grouped by scenario, with no logic changes.

See [tent.md](tent.md) for the full plan.
