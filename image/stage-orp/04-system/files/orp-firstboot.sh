#!/bin/bash
# OpenRepeater first boot: per-device secrets and housekeeping.
set -e

# Unique self-signed TLS certificate for the web UI (the image ships none).
# This service runs before nginx (Before=nginx.service), so nginx starts with it.
# Do not call "systemctl restart nginx" here: that job would wait for this
# service to finish and both would hang forever.
make-ssl-cert generate-default-snakeoil --force-overwrite

# Fresh session secret store for PHP
rm -f /var/lib/php/sessions/sess_* 2>/dev/null || true

systemctl disable orp-firstboot.service
