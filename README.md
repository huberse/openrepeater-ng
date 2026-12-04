# OpenRepeater NG

A refreshed build of [OpenRepeater](https://github.com/OpenRepeater/openrepeater) for the
**Raspberry Pi 4** on current software:

| | |
|---|---|
| OS | Raspberry Pi OS Lite 64-bit, Debian 13 "Trixie" |
| Repeater controller | [SVXLink](https://github.com/sm0svx/svxlink) 26.05.2, built from source |
| Web stack | nginx, PHP 8.4, SQLite |
| Radio interface | USB sound card (CM108 style, PTT/COS via HID) or GPIO via libgpiod |

The result is a ready-to-flash SD card image (`.img.xz`).

## What is new compared to OpenRepeater 3.0.x

- **Live dashboard**: squelch (RX) and PTT (TX) lamps with timers, active module, EchoLink
  connections, reflector talk group, last DTMF digit, *last heard* list, live SVXLink log,
  start/stop/restart of SVXLink, system status (temperature, load, memory, disk, WiFi signal)
  and a warning when the Pi reports under-voltage.
- **Audio Levels page**: ALSA mixer in the browser. Sliders for playback/capture with dB
  read-out, switches, enum controls, hints for typical USB sound card mistakes, and
  "Save as Boot Default".
- **GPIO through libgpiod**: header pins 0-53 are configured as `PTT_TYPE=GPIOD` /
  `SQL_DET=GPIOD`. The old sysfs interface does not work with current Pi kernels.
- **Security fixes**: shell arguments to the root helper are escaped and whitelisted, the
  helper only accepts paths in its own directories, it is installed root-owned (not a symlink
  into the web root), and each device gets its own TLS certificate on first boot.

## Using the image

1. Download `openrepeater-ng-…-rpi4-arm64.img.xz` from the
   [releases](../../releases) (or the *Build Raspberry Pi image* workflow artifacts).
2. Flash it with Raspberry Pi Imager ("Use custom"). The image has cloud-init enabled like
   Raspberry Pi OS, so Imager's OS customisation (user, password, WiFi network, SSH key,
   time zone) should apply. This is not yet tested on hardware.
3. Connect the USB sound card, boot, open `https://openrepeater.local/` (or the IP address).
   The browser warns about the self-signed certificate; accept it.
4. Log in with **admin / openrepeater**, run the setup wizard, then change the password.

SSH (if not configured in Imager): user `orp`, password `openrepeater`. You must change it
at the first login.

### USB sound card defaults

The image is set up for one port:

- Audio: `plughw:1` (on-board audio is card 0, HDMI audio is disabled, USB cards are card 1 and 2)
- PTT: HID `GPIO3`, COS: HID `VOL_DN` on `/dev/hidraw0`. This is the usual CM108 wiring;
  change it under *Interface* if yours differs.

Set the levels under **Audio Levels**: "Mic" capture for RX audio, "Speaker" playback for TX
audio, "Mic" playback switch off, "Auto Gain Control" off.

## Building the image

On GitHub, run the **Build Raspberry Pi image** workflow (Actions tab), or push a tag
`v*` to create a release with the image attached. It runs on a native arm64 runner and
takes about 30-60 minutes.

Locally (Linux with Docker, about 15 GB free disk space; arm64 hosts are much faster):

```bash
sudo ./image/build.sh
```

Options are environment variables, e.g. `sudo WPA_COUNTRY=CH TIMEZONE_DEFAULT=Europe/Zurich ./image/build.sh`.
See [`image/config`](image/config). The image ends up in `image/deploy/`.

### How the image is built

[`image/build.sh`](image/build.sh) clones [pi-gen](https://github.com/RPi-Distro/pi-gen)
(branch `arm64`, which builds Trixie) and adds the stage [`image/stage-orp`](image/stage-orp)
after the Lite stages:

| Step | What it does |
|---|---|
| `00-packages` | runtime packages (nginx, PHP 8.4, ALSA tools, sox, …) |
| `01-svxlink` | builds SVXLink from source, keeps only the runtime libraries |
| `02-sounds` | OpenRepeater voice prompts |
| `03-webui` | installs this web UI, database defaults (one USB sound card port), nginx (HTTPS), PHP, sudo rule for `orp_helper` |
| `04-system` | first-boot service (TLS certificate), ALSA card order, log rotation, journal size, motd |

## Development

The web UI is plain PHP. Without a Pi you can run it with the PHP built-in server. It
needs the `sqlite3`, `mbstring`, `gettext` and `memcached` extensions, and the database at
`/var/lib/openrepeater/db/openrepeater.db` (copy `install/sql/openrepeater.db`).
`AlsaMixer` and the dashboard can read test data through the environment variables
`ORP_AMIXER`, `ORP_ASOUND_CARDS` and `ORP_SVXLINK_LOG`.

## Credits

OpenRepeater by Aaron Crawford (N3MBH), Richard Neese (KB3VGW) and contributors.
SVXLink by Tobias Blomberg (SM0SVX). Licensed under the GPL like the original project.
