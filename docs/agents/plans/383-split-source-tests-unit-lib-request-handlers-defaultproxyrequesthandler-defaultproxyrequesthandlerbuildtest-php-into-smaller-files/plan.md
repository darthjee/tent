# Plan: Split source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildTest.php into smaller files

Issue: [383_split-source-tests-unit-lib-request-handlers-defaultproxyrequesthandler-defaultproxyrequesthandlerbuildtest-php-into-smaller-files.md](../issues/383-split-source-tests-unit-lib-request-handlers-defaultproxyrequesthandler-defaultproxyrequesthandlerbuildtest-php-into-smaller-files.md)

## Overview

Split the 432-line `DefaultProxyRequestHandlerBuildTest.php` (18 test methods covering `DefaultProxyRequestHandler::build()`) into 4 focused sibling files inside the same `DefaultProxyRequestHandler/` folder, grouped by scenario, then remove the original file. No test logic, assertions, or data providers change.

See [tent.md](tent.md) for the full plan.
