# Server identity

The `darthjee/tent` image does not advertise the versions of the software it runs on. These settings configure the image, so they are not `configuration/` rules. The development and test images (`darthjee/dev_tent` and `darthjee/tent-test`) do not have them.

| What the client receives | `darthjee/tent` image | Setting |
|--------------------------|-----------------------|---------|
| `X-Powered-By` header | Not added by Tent, on static files too | `expose_php = Off` in `/usr/local/etc/php/conf.d/tent.ini` |
| `Server` header | `Server: Apache` | `ServerTokens Prod` in `/etc/apache2/conf-enabled/zz-tent-0-server-identity.conf` |
| Footer of the error pages Apache generates | None | `ServerSignature Off` in the same file |

`Server: Apache` still names the software: `ServerTokens` cannot remove the header.

## Restoring the version details

Mount your own files to get the versions back. The Apache and PHP settings are independent, so use only the file you need.

**`Server` header and error page footer.** Mount a `*.conf` file in [`/etc/apache2/tent.d/`](./access-log.md#drop-in-overrides). For example, this `server-identity.conf`:

```apache
ServerTokens OS
ServerSignature On
```

With it, Tent sends `Server: Apache/2.4.x (Debian)`, and the error pages Apache generates end with a footer naming that version.

**`X-Powered-By` header.** Mount a file named `/usr/local/etc/php/conf.d/zz-<name>.ini`, as for any other [PHP setting](./php-error-output.md#overriding-the-defaults). For example, this `zz-expose-php.ini`:

```ini
expose_php = On
```

With it, Tent adds `X-Powered-By: PHP/8.4.x` to its responses, static files included, and the Apache startup line in the error log lists the PHP version.

With Docker Compose, to restore both:

```yaml
services:
  proxy:
    image: darthjee/tent:latest
    volumes:
      - ./proxy/apache/server-identity.conf:/etc/apache2/tent.d/server-identity.conf:ro
      - ./proxy/php/zz-expose-php.ini:/usr/local/etc/php/conf.d/zz-expose-php.ini:ro
```

With `docker run`, pass each entry with `-v`.

## Upstream headers

These settings cover only what the Tent container adds itself. They do not filter what your upstream backends send:

- An upstream `X-Powered-By` header is forwarded to the client unchanged. With `expose_php = On`, the response carries both Tent's line and the upstream one.
- An upstream `Server` header does not reach the client: Apache replaces it with its own value.

[← Back to Reference](../reference.md)
