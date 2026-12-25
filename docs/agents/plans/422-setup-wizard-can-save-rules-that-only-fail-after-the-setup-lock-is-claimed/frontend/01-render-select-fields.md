# Render select fields

Render fields of kind `select` as a `<select>` over `field.options`, pre-selected with the first
option (`allow` for `mode`). `buildMiddleware` must use that first option when the form value is
unset, so the built middleware always carries what is shown. An existing value is kept on edit.

## Files to Change
- `frontend/assets/js/components/RuleForm.jsx` — `<select>` in `MiddlewareFields`
- `frontend/assets/js/components/ruleBuilder.js` — select default
- `frontend/spec/components/ruleBuilder_spec.js` — default and kept value
