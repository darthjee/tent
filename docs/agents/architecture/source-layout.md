# Source Layout

```
source/
  source/
    index.php               ← Entry point (after Apache rewrite)
    loader.php              ← Manual class loader (require_once per file)
    lib/
      Configuration.php     ← Static rule registry
      service/
        OutputGuard.php     ← Drops stray output and handles request failures
        ServerErrorResponder.php ← Emits the synthetic 500 of a failed request
        RequestProcessor.php
        ResponseSender.php  ← Emits status, headers and body of a Response
        ConfigurationLock.php   ← Decides whether Tent is configured
        ConfigurationLoader.php ← Loads configuration.json
        RuleBuildValidator.php  ← Checks that submitted rules can be built
      models/
        Rule.php
        ProcessingRequest.php
        Response.php
      common/               ← Base model (SimpleModel)
      content/              ← Cache and file abstractions (Cache, File, FileCache, ResponseContent)
      exceptions/           ← Custom exceptions (FileNotFoundException, InvalidFilePathException, InvalidConfigurationException)
      http/                 ← HTTP client abstraction (CurlHttpClient, HttpClientInterface)
      utils/                ← Utility helpers (CacheFilePath, ContentType, CurlUtils, FileUtils, SafeRemover, StringUtils, HttpCodeMatcher)
      validators/           ← Input validation (RequestPathValidator)
      request_handlers/     ← DefaultProxyRequestHandler, ProxyRequestHandler, StaticFileHandler, MissingRequestHandler,
                              SetupStatusRequestHandler, SetupConfigureRequestHandler
      middlewares/          ← FileCacheMiddleware, CacheStalenessMiddleware, SetHeadersMiddleware, SetPathMiddleware, RenameHeaderMiddleware, RedirectMiddleware
      matchers/             ← ExactRequestMatcher, BeginsWithRequestMatcher, EndsWithRequestMatcher, RegexRequestMatcher,
                              StatusCodeMatcher, ResponseHeaderMatcher, RequestMethodMatcher, NegativeMatcher
      log/                  ← Logger (static facade), LoggerInstance (default, reads LOG_LEVEL), NullLoggerInstance (test double)
    static/
      setup/                ← Built setup wizard (frontend/dist/), copied by the image or mounted in dev
  tests/
    unit/
    integration/

dev/
  api/                      ← Mock PHP backend for testing
    source/
      index.php
      loader.php
    lib/api_dev/endpoints/
    migrations/             ← Numbered .sql files (idempotent, re-run each time)
  frontend/                 ← React 19 + Vite dev frontend
    assets/js/
      components/
      clients/
    spec/                   ← Jasmine tests

frontend/                   ← React 19 + Vite first-run setup wizard
  assets/js/
    components/
    clients/
    lib/                    ← Pure helpers
  spec/                     ← Jasmine tests

docker_volumes/
  configuration/            ← User-defined rules (NOT version-controlled)
    configure.php           ← Or rules/ subdirectory
  cache/                    ← Cached responses (mounted into container)
```

[← Back to Architecture](../architecture.md)
