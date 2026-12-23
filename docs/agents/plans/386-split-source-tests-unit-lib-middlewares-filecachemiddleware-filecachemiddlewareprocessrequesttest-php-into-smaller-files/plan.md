# Plan: Split source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestTest.php into smaller files

Issue: [386-split-source-tests-unit-lib-middlewares-filecachemiddleware-filecachemiddlewareprocessrequesttest-php-into-smaller-files.md](../../issues/386-split-source-tests-unit-lib-middlewares-filecachemiddleware-filecachemiddlewareprocessrequesttest-php-into-smaller-files.md)

## Overview

Split `FileCacheMiddlewareProcessRequestTest.php` (342 lines, 17 test methods) into 4 sibling files in the same `FileCacheMiddleware/` folder, grouped by scenario, with no change to test logic, assertions, or data providers. Verify test-count parity before and after.

See [tent.md](tent.md) for the full plan.
