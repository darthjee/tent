# Plan: Fix docker-compose.yml hardcoded container names colliding across parallel Tent checkouts

Issue: [402-fix-docker-compose-yml-hardcoded-container-names-colliding-across-parallel-tent-checkouts.md](../issues/402-fix-docker-compose-yml-hardcoded-container-names-colliding-across-parallel-tent-checkouts.md)

## Overview

Drop the hardcoded `container_name` entries from `docker-compose.yml` and make `COMPOSE_PROJECT_NAME` derive automatically from each checkout's absolute path (not its directory basename), so two checkouts/worktrees of Tent on the same host — including two that happen to share the same leaf directory name — never collide on container names again. Also parameterize `docker-compose.ports.yml`'s host ports as a companion fix, and update the developer docs.

See [infra.md](infra.md) for the full plan.
