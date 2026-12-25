# Issue: Setup wizard can save rules that only fail after the setup lock is claimed

## Description

Found while enhancing #421. The setup wizard claims the setup lock as soon as the configuration is saved, so a broken rule cannot be redone from the wizard.

Handlers, middlewares and matchers are built lazily: `ConfigurationLoader` only registers each rule, and the objects are built when a request reaches the rule. A rule that cannot be built is therefore only noticed after the lock is claimed, while serving traffic.

## Problem

Two different kinds of broken rule can be saved.

**Rules that fail when built:**

- `mode` of `FilterQueryParamsMiddleware` is declared as a `select` but rendered as a free text input. Any value other than `allow` or `deny` (including a blank one) throws.
- A `RedirectMiddleware` pattern that is blank or not a valid PCRE throws.
- A hand-crafted request can submit an unknown handler or matcher type, an unknown class, or omit a required attribute. The server only checks that each rule's handler has a `type` or `class`.

**Rules that build but do not work:**

- The add-rule form accepts a middleware with required fields left blank, and the review screen only warns. A blank `location`, `host`, `from`, `to`, `path` or `headers` builds without any error, so building the rules on the server cannot catch these.
- A blank `maxAgeSeconds` is converted to `0`, so not even the review screen warns about it.

## Solution

Do both: the form prevents incomplete input, and the server builds every rule before claiming the lock.

### Form validation (wizard)

- "Add rule" / "Save rule" is blocked while any required middleware field is blank or malformed, and the form shows which fields are at fault.
- `maxAgeSeconds` must be a non-negative integer. A blank value is rejected, and `0` typed explicitly is accepted.
- `replacement` of `RedirectMiddleware` stays required, as the wizard already declares it, although the backend accepts a blank one.
- Fields of kind `select` are rendered as a real `<select>`, pre-selected with the first option (`allow` for `mode`), and the built middleware always carries the selected value.
- The PCRE pattern is not validated in the browser, since JavaScript cannot validate PCRE syntax. The server rejects it.
- The warnings on the review screen are kept.

### Server validation (`SetupConfigureRequestHandler`)

- After the shape check and before claiming the lock, build every submitted rule: its handler (which also builds its middlewares) and its matchers. The built objects are discarded and not registered in `Configuration`.
- Any `\Throwable` marks the rule as invalid. All rules are checked, so every failure is reported at once.
- On failure, respond `400`, leaving the lock unclaimed and `configuration.json` unwritten:

  ```json
  {
    "error": "invalid_configuration",
    "details": [{ "rule": 0, "message": "Invalid redirect pattern '/old'." }]
  }
  ```

  `rule` is the zero-based index in `rules`.
- The endpoint is unauthenticated, so only the message of an `InvalidArgumentException` is returned. Any other error (for example a `TypeError`, whose message carries server paths) is logged and returned as a generic "rule could not be built".

### Review screen

- Show each entry of `details` as `Rule #<rule + 1>: <message>`, so the operator can go back, edit the rule and submit again.

### Scope

Out of scope:

- Adding new required-attribute checks to the middleware or handler `build` methods. Existing `configure.php` installs that rely on blank values must keep working.
- Validating rules in `ConfigurationLoader` when the configuration is loaded.
- Repairing installs already locked with a broken rule, or reopening setup from the wizard.
- Checking that hosts are reachable or that locations exist.

### Backward compatibility

- Configurations produced by the wizard that already work are still accepted.
- A `400` keeps the same `error` code; `details` is an added key.
- Requests that used to be saved with an unbuildable rule are now rejected, which is the intent.

### Testing

- PHPUnit: each build failure returns `400` with the matching `details`, creates no lock marker and writes no `configuration.json`; a non-`InvalidArgumentException` error does not leak its message; the existing `wizard_rules.json` fixtures are still accepted.
- Jasmine: blocking of each required field, the `maxAgeSeconds` cases, the `mode` default and the rendering of `details`. Logic that needs specs lives in plain (non-JSX) modules.
