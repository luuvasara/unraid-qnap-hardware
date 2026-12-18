<img src="icon.png" width="96" alt="QNAP Hardware">

# QNAP Hardware: an Unraid plugin for the QNAP TL-D1600S JBOD enclosure

Everything the server can see of the enclosure: a live front view and bay map, Locate to find a drive, the cabling confirmation, bay labels on the Main page, drive temperature history, checks of the QXP card, a hardware inventory with known issues and firmware, and an anonymised hardware report.

QNAP Expansion is part of this plugin since version 2026.12.18a. Installing QNAP Hardware on a server that has QNAP Expansion copies the cabling confirmed there into this plugin's settings and removes QNAP Expansion.

## What it does

| | |
|---|---|
| Overview | a live drawing of the enclosure as it looks, front and rear, with its bays as labelled (HDD1-HDD12, SSD1-SSD4), each drive with its Unraid slot, temperature and state as Unraid last read them, redrawn every 10 seconds; one card per unit; the bay map. No drive is woken |
| Locate | in the bay map: reads one drive for 20 seconds, so its green drive light shows short dark flashes in that one bay; it only reads, and asks first when the drive is in standby |
| Cabling | which controller of the card feeds which group of bays depends on how the four cables are plugged; confirm yours once under the bay map, and every drive is shown in its bay |
| Main page | the bay ("Q-HDD3", Q for QNAP) after each drive's name in the enclosure; its tooltip names the bay, the enclosure and this plugin (setting on the Overview tab) |
| History | drive temperatures per bay over 1, 6 or 24 hours, one sample a minute kept in RAM, with the same numbers as a table (on by default; set it to No on the Overview tab and nothing runs in the background) |
| Status | at the top of the Hardware tab: whether the card is found (PCI ids and QNAP subsystem), runs on the standard ahci driver, its PCIe links run at the speed and width both ends can do, its PCIe error counters, each drive's SATA link, and whether the cabling is confirmed, with one verdict |
| Hardware | the card's PCIe links and error counters, the controllers' capabilities, each drive's SATA link, firmware and SMART counters; known issues checked against your server; what firmware can and cannot be read |
| Report | a read-only hardware report, anonymised on the server (serials, MACs, WWNs, UUIDs, labels, hostname, IPs, user names become placeholders), to copy, download or open as an issue here |

No driver of its own and no daemon: the pages read the card and Unraid's own state when they are opened. The only background job is the history sample, while the history is on.

### Fans and LEDs

The enclosure runs its fans itself, from the fan switch at the back (Auto follows its own temperature), and drives its status and drive lights itself. The server has no way to reach them: the card shows no SES device and no USB link, and its controllers offer no enclosure management. So this plugin does not control them, and the Hardware tab says so.

What a drive light shows, as seen on a TL-D1600S:

| Bay | Drive light |
|---|---|
| a drive in the bay | green |
| the drive is being read | green with short dark flashes |
| the drive is in standby or spinning up | green, the same as idle |
| Locate | the same short dark flashes, in that one bay, for 20 seconds |
| empty | off |

QNAP's user guide describes the light flashing green and red while data is accessed, and red for a drive error; in our tests it never turned red. To find a drive, use Locate on the Overview tab and watch for the dark flashes.

## Supported hardware

| Enclosure | Card | State |
|---|---|---|
| TL-D1600S | QXP-1600eS-A1164 (ASMedia switch, four ASM1164) | supported |
| TL-D1600S | QXP-1600eS (Marvell 88SE1475, before February 2022) | not supported: it needs QNAP's own driver |
| TL-D800S, TL-D400S | QXP-800eS-A1164, QXP-400eS-A1164 | not mapped yet: the Status checks list their QNAP controllers; please send a report from the Report tab |
| TL-R1200S-RP, or two enclosures on one card | QXP-1600eS-A1164 | the card is found, but the bays carry TL-D1600S names: the server cannot tell which enclosure is cabled to the card |

## Screenshots

Taken in the offline test harness with example data.

Overview: the unit drawn as it looks, front and rear.

![Front view](docs/screenshots/qnap-hardware-overview-black.png)

Overview: the unit at a glance.

![Unit](docs/screenshots/qnap-hardware-unit-black.png)

History: drive temperatures per bay.

![History](docs/screenshots/qnap-hardware-history-white.png)

Overview: Locate in the bay map, and the cabling confirmation.

![Locate and cabling](docs/screenshots/qnap-hardware-cabling-white.png)

Hardware: the Status checks of the card.

![Status](docs/screenshots/qnap-hardware-status-black.png)

Hardware: known issues checked against the server.

![Known issues](docs/screenshots/qnap-hardware-issues-black.png)

## Install

Unraid webGui: **Plugins, Install Plugin**, paste

    https://raw.githubusercontent.com/luuvasara/unraid-qnap-hardware/main/qnap-hardware.plg

The package is downloaded from `packages/` in this repository and checked against the MD5 in the `.plg`. Settings (the history and Main page settings, the confirmed cabling) are kept on the flash drive in `/boot/config/plugins/qnap-hardware/`.

## Repository layout

| path | what |
|---|---|
| `qnap-hardware.plg` | the plugin manifest (version, package URL and MD5, install and remove, changes) |
| `src/` | the package tree: the pages, the Status checks, the history sampler, the report collector and anonymiser, the take-over of QNAP Expansion, the known-issues data, uPlot 1.6.32 (MIT) for the graphs |
| `kit/` | the shared plugin kit: About tab, install notes, build, and the enclosure layer (the TL-D1600S profile, the front view, Locate, the cabling, the Main page labels) |
| `tests/` | `run-tests.sh`: logic, the Status checks, the take-over of QNAP Expansion, the report collector and anonymiser, the cron setting, and the render test in headless Chrome; `serve.sh` serves the pages locally |
| `packages/` | the built package of the version in the `.plg` |

Build on a workstation: `./build.sh` (bump the version in the `.plg` first), then `tests/run-tests.sh`.

## Licence

GPL-2.0, see [LICENSE](LICENSE). uPlot is MIT, see `src/usr/local/emhttp/plugins/qnap-hardware/vendor/uplot-1.6.32/LICENSE`.
