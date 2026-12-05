#!/bin/bash -e
systemctl enable orp-firstboot.service orp-hat-init.service orp-powermon.service orp-nextion.service orp-pwcheck.service

# The default password is not expired on purpose: PuTTY/WinSCP cannot handle the forced
# change. orp-pwcheck warns at every login until it is changed.

# Remove the build-time certificate; orp-firstboot creates a unique one
rm -f /etc/ssl/certs/ssl-cert-snakeoil.pem /etc/ssl/private/ssl-cert-snakeoil.key
