#!/bin/bash -e
systemctl enable orp-firstboot.service orp-hat-init.service orp-powermon.service orp-nextion.service

# The image ships with a known default password: force a change at first login
if id "${FIRST_USER_NAME:-orp}" >/dev/null 2>&1; then
	chage -d 0 "${FIRST_USER_NAME:-orp}"
fi

# Remove the build-time certificate; orp-firstboot creates a unique one
rm -f /etc/ssl/certs/ssl-cert-snakeoil.pem /etc/ssl/private/ssl-cert-snakeoil.key
