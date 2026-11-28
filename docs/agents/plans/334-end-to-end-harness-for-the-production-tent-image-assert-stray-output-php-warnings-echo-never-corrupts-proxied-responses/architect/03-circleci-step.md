# CircleCI step in `verify`

Add the harness as a conditional step of the existing `verify` job, so it runs only in `verify-tent-linux` and reuses the image that job just loaded.

In `.circleci/config.yml`, `jobs.verify.steps`, after the "Docker build (no push) and check" step:

```yaml
      - when:
          condition:
            and:
              - equal: [tent, << parameters.target >>]
              - equal: [amd64, << parameters.arch >>]
          steps:
            - run:
                name: End-to-end harness
                command: make ci-harness ARCH=<< parameters.arch >>
                no_output_timeout: 10m
```

- `VERSION` is not passed, as in the build step, so both use the Makefile default and the tag matches (`darthjee/tent:<VERSION>-verify-amd64`).
- No `docker_login`: branch builds, including forked PRs, must not need Hub secrets.
- First check that `docker compose version` reports v2 on `ubuntu-2204:current`. If it does not, add an install step inside the same `when` block, before the harness step.
- Workflows are unchanged: `verify-tent-linux` already requires `all_checks` and runs on branches only. The release jobs are untouched.

## Files to Change

- `.circleci/config.yml`: conditional "End-to-end harness" step in `jobs.verify`.
