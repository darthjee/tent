# Configuration storage format and loader

Add the safe declarative storage format the setup endpoint writes, and the loader that turns it into live rules. No new schema language: each entry in `rules` is exactly the params array `Tent\Configuration::buildRule()` already accepts (verified against `source/source/lib/Configuration.php`, including its `'class'` escape hatch for custom handler/middleware implementations).

New file shape, `source/configuration/configuration.json`:

```json
{"rules": [ /* one entry per rule, Configuration::buildRule() params */ ]}
```

Add `Tent\Service\ConfigurationLoader::loadFromFile(string $path): void` — a thin `json_decode` followed by a loop calling `Configuration::buildRule()` once per entry. Malformed JSON (fails to decode, or decodes to something other than `{"rules": [...]}`) throws a new `Tent\Exceptions\InvalidConfigurationException`, alongside the existing `InvalidFilePathException`/`FileNotFoundException` in `source/source/lib/exceptions/`.

Relies on: [backend-design.md § Configuration storage format and loader](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#configuration-storage-format-and-loader).

## Files to Change

- `source/source/lib/service/ConfigurationLoader.php` — new class with `loadFromFile()`.
- `source/source/lib/exceptions/InvalidConfigurationException.php` — new exception, same shape as the existing two in that folder.
