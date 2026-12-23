# Plan: Split source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseTest.php into smaller files

Issue: [380-split-source-tests-unit-lib-middlewares-filecachemiddleware-filecachemiddlewareprocessresponsetest-php-into-smaller-files.md](../issues/380-split-source-tests-unit-lib-middlewares-filecachemiddleware-filecachemiddlewareprocessresponsetest-php-into-smaller-files.md)

## Overview

Split `FileCacheMiddlewareProcessResponseTest.php` (562 lines, 30 test methods) into 5 scenario-grouped sibling files in the same `source/tests/unit/lib/middlewares/FileCacheMiddleware/` folder, with no change to test logic, assertions or data providers, per the 300-line threshold set by Epic #377.

See [tent.md](tent.md) for the full plan.
