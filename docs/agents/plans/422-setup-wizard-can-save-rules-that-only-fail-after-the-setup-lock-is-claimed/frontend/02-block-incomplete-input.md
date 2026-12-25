# Block incomplete input

Add a pure function that takes a middleware type and its raw form values and returns the errors by
field name. Check the raw strings, because `Number('')` is `0`:

- a required field that is blank, or converts to an empty list or map, is an error;
- `number` fields must be a non-negative integer (`0` typed explicitly is accepted);
- `select` fields must be unset (the default applies) or one of the options.

`replacement` stays required. Optional fields may be blank. "Add rule" / "Save rule" is disabled
while any middleware has errors, and each faulty field shows its message (`is-invalid` with
`invalid-feedback`).

## Files to Change
- `frontend/assets/js/components/ruleBuilder.js` — validation function
- `frontend/assets/js/components/RuleForm.jsx` — `canSubmit` and field messages
- `frontend/spec/components/ruleBuilder_spec.js` — each required field and `maxAgeSeconds` cases
