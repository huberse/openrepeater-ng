#!/bin/bash
# OpenRepeater first boot: per-device secrets and housekeeping.
set -e

# Unique self-signed TLS certificate for the web UI (the image ships none)
make-ssl-cert generate-default-snakeoil --force-overwrite
systemctl restart nginx || true

# Fresh session secret store for PHP
rm -f /var/lib/php/sessions/sess_* 2>/dev/null || true

systemctl disable orp-firstboot.service
