# Plan: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseTest.php into smaller files

Issue: [381-split-source-tests-unit-lib-middlewares-cachestalenessmiddleware-cachestalenessmiddlewareprocessresponsetest-php-into-smaller-files.md](../issues/381-split-source-tests-unit-lib-middlewares-cachestalenessmiddleware-cachestalenessmiddlewareprocessresponsetest-php-into-smaller-files.md)

## Overview

Split the 556-line, 26-method `CacheStalenessMiddlewareProcessResponseTest.php` into four sibling test files in the same `CacheStalenessMiddleware/` folder, grouped by scenario (guards, refresh, eviction, skip-flag), with no change to test logic, assertions or data providers.

See [tent.md](tent.md) for the full plan.
