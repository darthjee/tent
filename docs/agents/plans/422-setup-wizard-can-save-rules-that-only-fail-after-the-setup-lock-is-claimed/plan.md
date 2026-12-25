# Plan: Setup wizard can save rules that only fail after the setup lock is claimed

Issue: [422-setup-wizard-can-save-rules-that-only-fail-after-the-setup-lock-is-claimed.md](../../issues/422-setup-wizard-can-save-rules-that-only-fail-after-the-setup-lock-is-claimed.md)

## Overview
The setup endpoint builds every submitted rule before claiming the lock and reports each failure.
The wizard blocks incomplete middleware input, renders select fields as real selects and shows the
server's per-rule errors.

## Agents involved

- [tent](tent.md)
- [frontend](frontend.md)

## Shared contracts

`POST /api/setup/configure` answers `400` in two shapes:

- Malformed body (the existing shape check), unchanged: `{"error": "invalid_configuration"}`
- One or more rules cannot be built:

```json
{
  "error": "invalid_configuration",
  "details": [{ "rule": 0, "message": "Invalid redirect pattern '/old'." }]
}
```

`details` has one entry per failing rule. `rule` is the zero-based integer index in `rules`, and
`message` is a non-empty string: the `InvalidArgumentException` message, or
`rule could not be built` for any other error. The frontend must handle `details` being absent.

`200`, `409` and `500` are unchanged.
