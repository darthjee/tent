# Show server errors

Add a helper that returns the `details` of a failed submission as `Rule #<rule + 1>: <message>`
lines, empty when `details` is absent. The review screen lists them in the error alert; without
`details`, it shows the current error text.

## Files to Change
- `frontend/assets/js/lib/reviewScreenHelpers.js` — helper
- `frontend/assets/js/components/ReviewScreen.jsx` — render the list
- `frontend/spec/components/ReviewScreen_spec.js` — with and without `details`
