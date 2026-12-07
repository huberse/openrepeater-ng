# OpenRepeater NG

A refreshed build of [OpenRepeater](https://github.com/OpenRepeater/openrepeater) for the
**Raspberry Pi 4** on current software:

| | |
|---|---|
| OS | Raspberry Pi OS Lite 64-bit, Debian 13 "Trixie" |
| Repeater controller | [SVXLink](https://github.com/sm0svx/svxlink) 26.05.2, built from source |
| Web stack | nginx, PHP 8.4, SQLite |
| Radio interface | USB sound card (CM108 style, PTT/COS via HID), µSvxCard (WM8960 HAT) or GPIO via libgpiod |

The result is a ready-to-flash SD card image (`.img.xz`).

## What is new compared to OpenRepeater 3.0.x

- **Live dashboard**: squelch (RX) and PTT (TX) lamps with timers, active module, EchoLink
  connections, reflector talk group, last DTMF digit, *last heard* list, live SVXLink log,
  start/stop/restart of SVXLink, system status (temperature, load, memory, disk, WiFi signal)
  and a warning when the Pi reports under-voltage.
- **Audio Levels page**: ALSA mixer in the browser. Sliders for playback/capture with dB
  read-out, switches, enum controls, hints for typical USB sound card mistakes, and
  "Save as Boot Default".
- **µSvxCard support**: the F5SWB/F8ASB µSvxCard (WM8960 codec, same as the Seeed 2-mic
  voicecard) can be switched on under *Audio Levels → Audio Interface Board*. It uses the
  `wm8960-soundcard` overlay from the Raspberry Pi kernel, so no DKMS driver has to be built.
- **Custom Config**: an editor for `/etc/openrepeater/useroptions.conf`. Its SVXLink settings
  are merged into the generated configuration on every rebuild and win over the generated
  values, so changes elsewhere in the UI never remove them. It is part of backups.
- **Power / emergency operation**: watches the AC fail output of a power supply on a GPIO
  input and switches GPIO outputs (level or pulse) on battery and back on mains, e.g. to put
  the TX radio on a low power channel. State on the dashboard, webhook for Node-RED, hook
  scripts, test buttons.
- **Nextion display**: RX/TX lamps, status, last EchoLink/reflector connection, CPU load,
  IP, temperature, power state and time on a Nextion touch display (GPIO UART, e.g. the
  µSvxCard display connector, or USB serial). Touch buttons can refresh, shut down, reboot or
  start/stop SVXLink. Object names, page names and texts are set in the UI.
- **Signal report (RSSI)**: reads the RSSI output of the receiver (e.g. Motorola GM950)
  through an ADC (ADS1115/ADS1015 on I2C, or any IIO ADC). A DTMF command announces the
  signal strength in dBm and/or S units. The value is measured while the DTMF digits come in,
  not after the squelch has closed, and every report is stored. Raw values are converted with
  a calibration table that you fill with your own measurements.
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
4. Log in with **admin / openrepeater**. The first setup asks for the callsign, a new
   password and the audio board.

SSH (if not configured in Imager): user `orp`, password `openrepeater`. Every login shows
a warning until you change it with `passwd`.

### USB sound card defaults

The image is set up for one port:

- Audio: `plughw:1` (on-board audio is card 0, HDMI audio is disabled, USB cards are card 1 and 2)
- PTT: HID `GPIO3`, COS: HID `VOL_DN` on `/dev/hidraw0`. This is the usual CM108 wiring;
  change it under *Interface* if yours differs.

Set the levels under **Audio Levels**: "Mic" capture for RX audio, "Speaker" playback for TX
audio, "Mic" playback switch off, "Auto Gain Control" off.

### µSvxCard

1. *Audio Levels → Audio Interface Board*: choose **µSvxCard**, keep "Also set up Port 1"
   checked, choose the squelch polarity, *Apply*, then *Reboot now*.
2. After the reboot the board is ALSA card 0 (`seeed2micvoicec`, on-board audio is switched
   off). Mixer defaults for a radio interface are applied once on that boot: LINPUT1/RINPUT1
   to the ADC, DAC to headphone and speaker outputs, analog bypass off.
3. Port 1 uses `plughw:0`, PTT GPIO 17 and squelch GPIO 23. Click *Rebuild*, then fine-tune
   the levels on the same page.

The board settings live in a marked block at the end of `/boot/firmware/config.txt`
(`/usr/sbin/orp_hat` writes it, a backup is kept as `config.txt.orp-bak`).

### Custom SVXLink settings

*Custom Config* in the menu. Example:

```ini
[RX_Port1]
SQL_DELAY=50

[ORP_FullDuplexLogic_Port1]
MODULES+=ModuleMetarInfo
SHORT_IDENT_INTERVAL=

[ModuleMetarInfo]
NAME=MetarInfo
ID=5
AIRPORTS=LSZH,LSGG
```

`KEY=VALUE` sets a value, `KEY+=VALUE` appends to a list, `KEY=` removes a generated key.
Sections that the UI does not generate are added to `svxlink.conf`. The file is only
saved if every line is valid.

### Power / emergency operation

*Power / Emergency* in the menu (service `orp-powermon`):

- **AC fail input**: GPIO of the power supply alarm (through an optocoupler or relay
  contact), which level means "on battery", pull-up/down and a delay against short dips.
- **Outputs**: up to 6 GPIOs, each with an action on battery and on AC: high, low, pulse
  high, pulse low or unchanged. Example for a TX radio with a 5 W channel 2: channel select
  GPIO *high* on battery, *low* on AC. With momentary inputs use two GPIOs with *pulse*.
- **Notification**: every change is POSTed as JSON to the webhook URL
  (`{"event":"power","state":"battery"|"ac","since":…,"test":…,"host":…}`), e.g. to a
  Node-RED `http in` node for Telegram or a display. Also available: the file
  `/run/orp-powermon/state.json` and executable scripts in `/etc/openrepeater/power-hook.d/`
  (argument `battery` or `ac`, run as user `svxlink`).
- **Test**: "Simulate battery/AC" switches without pulling the plug.

### Nextion display

*Nextion Display* in the menu (service `orp-nextion`):

1. Choose the serial port (GPIO UART = `/dev/serial0` on GPIO 14/15, or a USB adapter) and
   the baud rate of the HMI (default 9600).
2. Enter the object of each value, e.g. `brx.val`, `tstatus.txt` (defaults match the HMI of
   HB9AC). Objects on another page than the current one must be *global* in the Nextion
   editor and written as `Page.object.txt`.
3. Touch buttons send a code with `prints <code>,2` (or `printh <hex>`), the code is mapped
   to an action. Defaults: 42 = refresh, 99 = shut down.
4. *Save & Apply*. For the GPIO UART, ORP switches Bluetooth and the serial console off
   (`enable_uart=1`, `dtoverlay=disable-bt`, `console=serial0` removed) and asks for one reboot.

"Page when ready" is sent as soon as SVXLink runs, "page at power off" at the end of a
shutdown. With these, the boot and shutdown timers in the HMI are no longer needed.

### Signal report (RSSI)

*Signal Report (RSSI)* in the menu (service `orp-rssi`):

1. **ADC**: ADS1115 or ADS1015 on I2C (bus 1, address 0x48-0x4B, input AIN0-AIN3, measuring
   range), or *File* for an ADC with a kernel driver, e.g. `dtoverlay=mcp3008` and
   `/sys/bus/iio/devices/iio:device0/in_voltage0_raw`. I2C is switched on in the image. The
   input voltage must stay between GND and the ADC supply (3.3 V): use a voltage divider if
   the RSSI output of the radio goes higher.
2. **Calibration**: feed a known level into the receiver (signal generator, attenuator), wait
   until the live value is stable, press *Add current value* and enter the level in dBm.
   Repeat for several levels. Between the points the value is interpolated linearly; outside
   of them the first or last point is used. Falling RSSI voltages work as well. The table is
   part of backups.
3. **DTMF signal report**: command (default `47`, i.e. `47#`; with a module active `*47#`)
   and the announcement: dBm ("minus 87 dBm"), S units ("S 7", "S 9 and 20 dB", reference
   S9 = -93 dBm above 30 MHz) or both. Without a calibration table the raw value is announced.

SVXLink executes a DTMF command only after the squelch has closed, when the RSSI no longer
shows the user's signal. So `events.d/local/Logic.tcl` reads the current value
(`/run/orp-rssi/current`, refreshed 10 times a second) for every DTMF digit and announces the
median of these samples. Each report goes to the SVXLink log and to
`/var/lib/orp-rssi/reports.log` (time, raw value, dBm, number of samples, command), which the
page shows. The live value is also on the dashboard.

## Building the image

On GitHub, run the **Build Raspberry Pi image** workflow (Actions tab), push a commit
to `main` or an `ng/…` branch with `[build image]` in the commit message (image as workflow
artifact). It runs on a native arm64 runner and takes about 30-60 minutes.

### Releases

Tag a commit on `main` and push the tag:

```bash
git tag -a v0.1.0 -m "OpenRepeater NG 0.1.0" && git push origin v0.1.0
```

The workflow builds the image and publishes a GitHub release with the image, `SHA256SUMS`
and notes made from [`.github/release-template.md`](.github/release-template.md) plus the
commits since the previous tag. A tag with a `-` (e.g. `v0.2.0-beta1`) becomes a
pre-release; a tag without one becomes the latest release.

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
| `04-system` | first-boot service (TLS certificate), audio board mixer init, power monitor, Nextion display, ALSA card order, log rotation, journal size, motd |

## Development

The web UI is plain PHP. Without a Pi you can run it with the PHP built-in server. It
needs the `sqlite3`, `mbstring`, `gettext` and `memcached` extensions, and the database at
`/var/lib/openrepeater/db/openrepeater.db` (copy `install/sql/openrepeater.db`).
`AlsaMixer` and the dashboard can read test data through the environment variables
`ORP_AMIXER`, `ORP_ASOUND_CARDS` and `ORP_SVXLINK_LOG`.

## Credits

OpenRepeater by Aaron Crawford (N3MBH), Richard Neese (KB3VGW) and contributors.
SVXLink by Tobias Blomberg (SM0SVX). Licensed under the GPL like the original project.
