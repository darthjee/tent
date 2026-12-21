# Creating Middlewares

Middlewares are components in Tent that can process requests before they reach handlers and/or process responses before they are sent to clients. They allow you to intercept, modify, or enrich the request/response lifecycle in a flexible and composable way.

- [Overview](creating-middlewares/overview.md) — what middlewares are, where they sit in the chain and the `processRequest` / `processResponse` interface.
- [How to Create a Custom Middleware](creating-middlewares/custom-middleware.md) — extending the base class, the `build()` factory, short-circuiting the chain and a complete example.
- [Middleware Configuration](creating-middlewares/configuration.md) — declaring middlewares on a rule with the `class` key and their options.
- [Built-in Middlewares](creating-middlewares/built-in-middlewares.md) — `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `FileCacheMiddleware`, `CacheCleanupMiddleware` and `CacheStalenessMiddleware`.
- [Best Practices](creating-middlewares/best-practices.md) — choosing a method, middleware order, output and failure rules, and performance considerations.
