# Error log

Apache writes its error log, which also carries Tent's own messages and the [PHP diagnostics](./php-error-output.md#php-error-output), to the container's stderr (`docker logs`). The settings below are available in the `darthjee/tent` image from **1.5.0**. They configure the image, so they are not `configuration/` rules, and they have no effect on `dev_tent` or `tent-test`.

Apache's stock format appends `, referer: <value>`, query string included, to every line written while serving a request that sent that header: Tent's messages at any `LOG_LEVEL`, PHP notices and warnings, and Apache's own request-level messages. OAuth `code`/`state` or password-reset tokens in a callback URL would reach the logs that way. The default format leaves it out.

## `TENT_ERROR_LOG_FORMAT`

This environment variable selects a named preset, independently of `TENT_ACCESS_LOG_FORMAT`. It does not accept a format string; use a [drop-in file](#error-log-overrides) for a custom format.

| Value | Error-log line |
|-------|----------------|
| `safe` (default, also used when unset or empty) | Apache's stock fields without the `Referer` |
| `stock` | Apache's compiled-in format, with the `, referer: <value>` suffix |

`stock` reintroduces the `Referer` leak, query string included.

Any other value (values are case-sensitive) stops the container at startup, with exit code `1` and this message on stderr:

```text
TENT_ERROR_LOG_FORMAT: invalid preset '<value>' (accepted: safe, stock)
```

## Safe error format

```apache
ErrorLogFormat "[%{u}t] [%-m:%l] [pid %P:tid %{g}T] %7F: %E: [client\ %a] %M"
```

Apart from the removed suffix, each line is the one stock Apache prints: the time, module and level, process and thread id, source file (at `LogLevel debug` only), error status (when there is one), client address (on lines written for a request) and the message. Lines without a request, such as startup messages, have no `[client ...]` field, as with the stock format.

Each preset logs Tent's message for the same request, `GET /probe?token=SMOKE` with `Referer: http://x/?ref=LEAK`, as follows:

```text
# safe
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [DEBUG] [404] - no rules matched \xe2\x80\x94 method: GET, uri: /probe

# stock
[<time>] [php:notice] [pid <pid>:tid <tid>] [client <address>:<port>] [DEBUG] [404] - no rules matched \xe2\x80\x94 method: GET, uri: /probe, referer: http://x/?ref=LEAK
```

## Error-log overrides

- An `ErrorLogFormat` in a [`/etc/apache2/tent.d/`](./access-log.md#drop-in-overrides) drop-in wins over both presets. A drop-in can only approximate Apache's compiled-in format, which has no `ErrorLogFormat` equivalent; use `TENT_ERROR_LOG_FORMAT=stock` for the real one. A drop-in format with `%{Referer}i` reintroduces the leak.
- An `ErrorLogFormat` inside a `VirtualHost` also wins, for that virtual host.
- A file of your own in `/etc/apache2/conf-enabled/` which sorts before `00-tent-error-log.conf` is overridden by it, since the last server-level `ErrorLogFormat` wins. Use `tent.d/` instead.
- An invalid `TENT_ERROR_LOG_FORMAT` value stops the container even when a drop-in is mounted.

The format does not reach lines Apache writes before it has read its configuration (they have no request, so no `Referer`), nor a PHP `error_log=/path` setting, with which PHP writes the file itself.

[← Back to Reference](../reference.md)
