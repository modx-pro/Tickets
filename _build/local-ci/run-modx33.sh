#!/usr/bin/env bash
# Local stand against the MODX 3.x git branch (3.3.0-dev) instead
# of the 3.2.4 release zip: same steps, MODX built from source.
set -euo pipefail
MODX_GIT_REF="${MODX_GIT_REF:-3.x}" exec "$(dirname "$0")/run.sh"
