# Wire index.php's bootstrap

Replace `index.php`'s current unconditional check (today: `if (file_exists($configFile)) { require_once $configFile; }`, with no other branch) with a three-way branch, in order:

1. `configure.php` exists → `require_once` it (legacy path, untouched).
2. Else `configuration.json` exists → load it via `ConfigurationLoader::loadFromFile()` (from Step 02).
3. Else unconfigured → register only the setup-only rules: the two API rules from Step 04, plus (added by the companion frontend implementation issue, #416) the rules serving the wizard's static assets.

Relies on: [backend-design.md § Path correctness](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#path-correctness) and [§ Configuration storage format and loader](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#configuration-storage-format-and-loader).

## Files to Change

- `source/source/index.php` — replace the current `$configFile` check with the three-way branch above.
