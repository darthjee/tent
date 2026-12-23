# Plan: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildTest.php into smaller files

Issue: [385-split-source-tests-unit-lib-middlewares-cachestalenessmiddleware-cachestalenessmiddlewarebuildtest-php-into-smaller-files.md](../../issues/385-split-source-tests-unit-lib-middlewares-cachestalenessmiddleware-cachestalenessmiddlewarebuildtest-php-into-smaller-files.md)

## Overview

Split the 369-line, 19-method `CacheStalenessMiddlewareBuildTest.php` into four sibling files inside the same `CacheStalenessMiddleware/` folder, grouped by scenario, with no change to test logic, assertions, or data providers.

See [tent.md](tent.md) for the full plan.
