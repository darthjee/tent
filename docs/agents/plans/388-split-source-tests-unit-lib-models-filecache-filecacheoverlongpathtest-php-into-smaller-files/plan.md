# Plan: Split source/tests/unit/lib/models/FileCache/FileCacheOverlongPathTest.php into smaller files

Issue: [388-split-source-tests-unit-lib-models-filecache-filecacheoverlongpathtest-php-into-smaller-files.md](../../issues/388-split-source-tests-unit-lib-models-filecache-filecacheoverlongpathtest-php-into-smaller-files.md)

## Overview

`FileCacheOverlongPathTest.php` (306 lines, 11 test methods) is split into three sibling files in the same `FileCache/` folder, namespace unchanged, grouped by miss-behavior, boundary-fit and logging scenarios. No test logic, assertion or data-provider changes.

See [tent.md](tent.md) for the full plan.
