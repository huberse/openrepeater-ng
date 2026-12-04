#!/bin/bash -e
# Run detached from stdin: pi-gen feeds this file through stdin, and apt/git/make must not consume it
bash -e /tmp/build-svxlink.sh </dev/null
rm -f /tmp/build-svxlink.sh
