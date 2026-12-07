#!/bin/bash -e
# Set up the OpenRepeater web UI, database and permissions (runs inside the image)

WWW=/var/www/openrepeater
DB=/var/lib/openrepeater/db/openrepeater.db
PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"

# --- directories and data ---
mkdir -p /var/lib/openrepeater/db /etc/svxlink/local-events.d /usr/share/svxlink/events.d/local "$WWW/backup"
ln -sfn /etc/svxlink /etc/openrepeater/svxlink 2>/dev/null || { mkdir -p /etc/openrepeater; ln -sfn /etc/svxlink /etc/openrepeater/svxlink; }

install -m 664 "$WWW/install/sql/openrepeater.db" "$DB"
rm -rf /var/lib/openrepeater/sounds
mv "$WWW/install/sounds" /var/lib/openrepeater/sounds
ln -sfn /var/lib/openrepeater/sounds "$WWW/sounds"
ln -sfn /var/log/svxlink "$WWW/log"

# Root-owned helper scripts (www-data may only execute them through sudo)
install -m 755 -o root -g root "$WWW/install/scripts/orp_helper" /usr/sbin/orp_helper
install -m 755 -o root -g root "$WWW/install/scripts/board_drivers_loader" /usr/sbin/board_drivers_loader
install -m 755 -o root -g root "$WWW/install/scripts/orp_hat" /usr/sbin/orp_hat
install -m 755 -o root -g root "$WWW/install/scripts/orp_powermon" /usr/sbin/orp_powermon
install -m 755 -o root -g root "$WWW/install/scripts/orp_nextion" /usr/sbin/orp_nextion
install -m 755 -o root -g root "$WWW/install/scripts/orp_rssi" /usr/sbin/orp_rssi
install -d -m 755 /etc/openrepeater/power-hook.d
rm -rf "$WWW/install" "$WWW/README.md"

# --- database defaults for a fresh image ---
VERSION="$(cat /etc/openrepeater-version)"
sqlite3 "$DB" <<SQL
UPDATE settings SET value='' WHERE keyID='callSign';
UPDATE modules SET moduleEnabled='0', moduleOptions='' WHERE svxlinkName='EchoLink';
-- modules that are not shipped (unfinished, in modules/_WIP) must not be enabled
UPDATE modules SET moduleEnabled='0' WHERE svxlinkName NOT IN ('Help', 'Parrot', 'EchoLink');
UPDATE version_info SET version_num='NG ${VERSION}', svxlink_release='$(cat /etc/svxlink-release)';
-- one port for a USB sound card (CM108 style): audio on card 1, PTT/COS via hidraw
DELETE FROM ports;
INSERT INTO ports (portNum, portLabel, rxAudioDev, txAudioDev, portType, portEnabled, portOptions)
VALUES (1, 'USB Sound Card', 'alsa:plughw:1|0', 'alsa:plughw:1|0', 'HiDraw', 1,
 '{"portDuplex":"full","hidrawDev":"/dev/hidraw0","hidrawRX_cos":"VOL_DN","hidrawTX_ptt":"GPIO3","linkGroup":[]}');
DELETE FROM gpio_pins;
DELETE FROM devices;
INSERT INTO devices (device_path, description, type) VALUES ('/dev/hidraw0', 'Hidraw Device', 'Port 1');
SQL

# --- ownership ---
chown -R www-data:www-data "$WWW" /var/lib/openrepeater /etc/svxlink \
	/usr/share/svxlink/events.d /usr/share/svxlink/modules.d /usr/share/svxlink/sounds
chmod 775 /var/lib/openrepeater/db
chown root:root /usr/sbin/orp_helper /usr/sbin/board_drivers_loader /usr/sbin/orp_hat /usr/sbin/orp_powermon /usr/sbin/orp_nextion /usr/sbin/orp_rssi
# power monitor config: written in place by the web UI, read by the svxlink user
echo '{"enabled": false}' > /etc/openrepeater/powermon.json
chown www-data:www-data /etc/openrepeater/powermon.json
chmod 644 /etc/openrepeater/powermon.json
echo '{"enabled": false}' > /etc/openrepeater/nextion.json
chown www-data:www-data /etc/openrepeater/nextion.json
chmod 644 /etc/openrepeater/nextion.json
echo '{"enabled": false}' > /etc/openrepeater/rssi.json
chown www-data:www-data /etc/openrepeater/rssi.json
chmod 644 /etc/openrepeater/rssi.json
chown www-data:www-data /etc/openrepeater/useroptions.conf

# Web server user: audio (mixer), video (vcgencmd), adm (read logs), svxlink group
for g in audio video adm svxlink; do
	getent group "$g" >/dev/null && usermod -a -G "$g" www-data
done

# --- nginx / php-fpm ---
sed -i "s#unix:/run/php/php-fpm.sock#unix:/run/php/php${PHP_VER}-fpm.sock#" /etc/nginx/sites-available/openrepeater
rm -f /etc/nginx/sites-enabled/default
ln -sfn /etc/nginx/sites-available/openrepeater /etc/nginx/sites-enabled/openrepeater
systemctl enable nginx "php${PHP_VER}-fpm" memcached

visudo -cf /etc/sudoers.d/openrepeater
