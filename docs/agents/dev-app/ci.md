# CI (CircleCI)

The dev application has four dedicated CI jobs, all running in parallel with the main Tent test jobs:

| Job | What it does |
|-----|-------------|
| `dev_api_test` | Runs PHPUnit against a real MySQL 8.0 container (no mocks). Waits for DB readiness, creates the database, runs migrations, then runs `composer tests`. |
| `dev_api_checks` | Runs `composer lint` (PSR-12 via PHP_CodeSniffer). |
| `dev_frontend_test` | Installs dependencies with Yarn, runs `npm test` (Jasmine). |
| `dev_frontend_checks` | Installs dependencies with Yarn, runs `npm run lint` (ESLint). |

The `build-and-release` job (Docker image push) only runs after **all** test and check jobs pass.

On branches, the `verify-tent-linux` job (amd64) has an extra "End-to-end harness" step, which runs the [end-to-end harness](end-to-end-harness.md) against the image the job has just built. It does not gate the tag release.
