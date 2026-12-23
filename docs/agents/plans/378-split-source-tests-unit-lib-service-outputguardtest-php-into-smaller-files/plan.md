# Plan: Split source/tests/unit/lib/service/OutputGuardTest.php into smaller files

Issue: [378-split-source-tests-unit-lib-service-outputguardtest-php-into-smaller-files.md](../../issues/378-split-source-tests-unit-lib-service-outputguardtest-php-into-smaller-files.md)

## Overview

Replace the flat 1267-line `source/tests/unit/lib/service/OutputGuardTest.php` with a new `source/tests/unit/lib/service/OutputGuard/` folder of 9 scenario-grouped test files, each 65-150 lines, following the per-class-folder splitting convention Epic #377 already applies elsewhere in the repo (e.g. `CacheStalenessMiddleware/`). Pure test reorganization: no test logic, assertions, or behavior changes.

See [tent.md](tent.md) for the full plan.
