.PHONY: build-base build dev tests \
        ci-push-digest-tent ci-check-digest-tent ci-merge-tent ci-verify-tent \
        ci-push-digest-tent-test ci-check-digest-tent-test ci-merge-tent-test \
        ci-verify-tent-test \
        ci-push-digest-base ci-check-digest-base ci-merge-base ci-verify-base \
        harness ci-harness

# Per-checkout isolation: Compose's default project name is derived from the
# directory basename, which two sibling checkouts/worktrees can share. Derive
# it from the absolute checkout path instead, so every target below that
# shells out to "docker compose" is automatically isolated from any other
# checkout on the same host.
export COMPOSE_PROJECT_NAME := $(shell ./scripts/compose_project_name.sh)

PROJECT?=tent
DOCKER_ID_USER?=darthjee
BASE_VERSION?=0.1.0
VERSION?=1.5.0
ARCH?=amd64
MOD?=dev_
BASE_IMAGE?=$(DOCKER_ID_USER)/$(MOD)$(PROJECT)-base
IMAGE?=$(DOCKER_ID_USER)/$(MOD)$(PROJECT)
DOCKER_FILE_BASE?=dockerfiles/$(MOD)$(PROJECT)-base/Dockerfile
DOCKER_FILE?=dockerfiles/$(MOD)$(PROJECT)/Dockerfile
# Extra named build context used by the tent image (Apache assets outside the
# "source" context). Ignored by the Dockerfiles that do not reference it.
BUILD_CONTEXTS?=--build-context tent-assets=dockerfiles/tent

all:
	@echo "Usage:"
	@echo "  make build\n    Build docker image for $(PROJECT)"
	@echo "  make build-base\n    Build base docker image for $(PROJECT) (local, native arch only)"
	@echo "  The base image is released as a multi-arch manifest by CI only."

# Local native single-arch build, for debugging and for building on a new
# BASE_VERSION before CI has published it. Never push this build: it would
# overwrite the multi-arch manifest released by CI.
build-base:
	make DOCKER_FILE=$(DOCKER_FILE_BASE) IMAGE=$(BASE_IMAGE) build

build:
	if (docker images | grep $(IMAGE):latest); then \
		docker tag $(IMAGE):latest $(IMAGE):cached; \
		docker rmi $(IMAGE):latest; \
	fi
	docker build -f $(DOCKER_FILE) $(BUILD_CONTEXTS) source -t $(IMAGE) -t $(IMAGE) -t $(IMAGE):$(BASE_VERSION)
	if (docker images | grep $(IMAGE) | grep cached); then \
	  docker rmi $(IMAGE):cached; \
	fi

tests:
	docker compose run $(PROJECT)_tests /bin/bash

dev:
	docker compose run $(PROJECT)_tests /bin/bash

dev-api:
	docker compose -f docker-compose.yml -f docker-compose.ports.yml run api_dev /bin/bash

dev-up:
	docker compose -f docker-compose.yml -f docker-compose.ports.yml up $(PROJECT)_app

ci-push-digest-tent:
	./scripts/build_docker_image.sh push-digest tent $(ARCH) $(VERSION)

ci-check-digest-tent:
	./scripts/build_docker_image.sh check-digest tent $(ARCH) $(VERSION)

ci-merge-tent:
	./scripts/build_docker_image.sh merge tent $(VERSION)

ci-verify-tent:
	./scripts/build_docker_image.sh verify tent $(ARCH) $(VERSION)

ci-push-digest-tent-test:
	./scripts/build_docker_image.sh push-digest tent-test $(ARCH) $(VERSION)

ci-check-digest-tent-test:
	./scripts/build_docker_image.sh check-digest tent-test $(ARCH) $(VERSION)

ci-merge-tent-test:
	./scripts/build_docker_image.sh merge tent-test $(VERSION)

ci-verify-tent-test:
	./scripts/build_docker_image.sh verify tent-test $(ARCH) $(VERSION)

ci-push-digest-base:
	./scripts/build_docker_image.sh push-digest dev_tent-base $(ARCH) $(BASE_VERSION)

ci-check-digest-base:
	./scripts/build_docker_image.sh check-digest dev_tent-base $(ARCH) $(BASE_VERSION)

ci-merge-base:
	./scripts/build_docker_image.sh merge dev_tent-base $(BASE_VERSION)

ci-verify-base:
	./scripts/build_docker_image.sh verify dev_tent-base $(ARCH) $(BASE_VERSION)

# End-to-end harness against the production image. "harness" builds the local
# verify tag first (Apple-silicon hosts pass ARCH=arm64); "ci-harness" expects
# darthjee/tent:$(VERSION)-verify-$(ARCH) to exist already.
harness:
	$(MAKE) ci-verify-tent VERSION=$(VERSION) ARCH=$(ARCH)
	$(MAKE) ci-harness VERSION=$(VERSION) ARCH=$(ARCH)

ci-harness:
	TENT_HARNESS_VERSION=$(VERSION) TENT_HARNESS_ARCH=$(ARCH) ./harness/run.sh
