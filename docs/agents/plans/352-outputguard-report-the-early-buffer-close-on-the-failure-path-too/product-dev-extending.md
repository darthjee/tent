# Product-dev-extending Plan: OutputGuard: report the early buffer close on the failure path too

Main plan: [plan.md](plan.md)

## Shared contracts

Describe the early-close behaviour of the table in [plan.md](plan.md#shared-contracts): the line is now also written when the request fails after user code closed the guard's buffer; a buffer wiped by PHP after memory exhaustion is not reported.

## Implementation Steps

### Step 1 — Update the reference guide

In `docs/guides/tent/reference.md`, stray output section (~line 229): "If your code closes the guard's buffer …, whatever is printed afterwards reaches the client. When the request then completes, `log` mode writes:" becomes "… When the request then completes, or fails, `log` mode writes:", followed by the same line. Add that on a failed request it comes before the [failure lines](#failure-log-lines), and that it is not written when PHP itself drops the buffers after memory exhaustion (the existing bullet above already mentions that case for the discard lines). If the fallback ships, add that after memory exhaustion it is never written, even when your code closed the buffer earlier.

## Files to Change

- `docs/guides/tent/reference.md` — the closed-buffer paragraph.

## Notes

- Separate documentation commit: `docs(product-dev-extending): … (issue #352)`.
