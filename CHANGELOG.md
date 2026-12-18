# Changelog

Copied by the build from the <CHANGES> block of qnap-hardware.plg; edit the .plg, not this file.

## 2026.12.18b
- Overview, Hardware tab and README: the drive lights are described as they look on the enclosure. A drive light is green with a drive in the bay, shows short dark flashes while the drive is read, and is off for an empty bay; standby and spin-up look the same as idle.
- Locate: the help says what to watch for, short dark flashes in one bay; for a drive in standby they start once it has spun up.
- After updating, reload the Overview page; nothing needs restarting.
## 2026.12.18a
- QNAP Expansion is now part of QNAP Hardware: one plugin shows everything the server can see of the enclosure.
- Overview: Locate in the bay map reads a drive for 20 seconds so its activity light flashes; it only reads, and asks first when the drive is in standby. Under the bay map, confirm the cabling (which controller of the card feeds which group of bays).
- Hardware: a Status section at the top checks the card (found, PCI ids and subsystem), its ahci driver, its PCIe links and error counters, the drives' SATA links and the cabling, with one verdict.
- Installing this version on a server with QNAP Expansion: the cabling confirmed there is copied into this plugin's settings once (a unit already set here keeps its setting), and QNAP Expansion is removed with Unraid's own plugin remove. Its settings folder stays on the flash.
- The plugin's author shows as luuvasara.
- After updating, reload the Overview page; nothing needs restarting.
## 2026.12.16b
- Main page: the bay label's tooltip shows at every pointer position in Firefox; before, moving the pointer inside the label hid it.
- After updating, reload the Main page; nothing needs restarting.
## 2026.12.16a
- Main page: the bay label after a drive's name reads "Q-HDD4" instead of "HDD4" (Q for QNAP), so it is not taken for a name Unraid gave the drive. A drive outside the enclosure, ex. on the server's own SATA ports, has no label.
- Main page: the label's tooltip says what it is and where it comes from: "Bay HDD4 of QNAP TL-D1600S 1" and "Shown by the QNAP Hardware plugin" (it was "QNAP TL-D1600S 1, HDD4"), plus a line when the cabling is not confirmed. A screen reader is given the same text in place of the label.
- Drive map (shared plugin kit): two drives that Unraid lists under one id, and an NVMe drive that reports its id twice, each keep an identity of their own; a SMART report without health data shows as unknown, not healthy.
- Bay map: with a controller of the enclosure's card off the bus, no bay is shown as confirmed and the label says why; a text with a byte that is not UTF-8 no longer empties a tray's label.
- After updating, reload the Main page; nothing needs restarting.
## 2026.12.13a
- The same plugin as 2026.12.11f. This version publishes 2026.12.11a to 2026.12.11f (below) in one update; they were not released on their own.
- After updating, nothing needs restarting.
## 2026.12.11f
- Overview, Apply: if the cron entry for the history cannot be written or removed, the progress window now says so (in 2026.12.11e the reason went only to the error output, which the progress window does not show).
- After updating, nothing needs restarting.
## 2026.12.11e
- History: after you pick another time range, a slower answer to the earlier choice can no longer replace the graph (it showed the old range under the new choice, or an old error over a good graph).
- History: when the sample file cannot be written (disk full), the samples already kept stay as they were; before, the file was replaced by a cut-off copy and the earlier samples were lost.
- Overview, Apply: if the cron entry for the history cannot be written or removed, the script behind Apply now ends with an error status (before, it reported success). The progress window shows the reason from 2026.12.11f on.
- Report: a report too long for a link now opens the issue form with a "Report file" field for the downloaded file (the report box of the form cannot take attachments).
- Report: a drive whose id ends in its WWN (model_serial_3...) now has its real serial hidden too, not only the WWN; a drive id the plugin cannot split is hidden whole.
- Report: a partition id printed as PARTUUID=... and the same id printed bare now get the same placeholder.
- After updating, nothing needs restarting.
## 2026.12.11d
- Hardware, Known issues: the row "Cabling not confirmed" said only "Not seen on this server" when the cabling was confirmed, which read as if the cabling were not confirmed. It now says so outright, by unit (ex. Not seen on this server: the cabling of QNAP TL-D1600S 1 is confirmed). A confirmation made in QNAP Expansion counts here too, as before.
- After updating, nothing needs restarting.
## 2026.12.11c
- A bay whose drive went away while the server ran (taken out, or it stopped answering) now shows as "drive gone" instead of empty, with the time the kernel let go of it. Overview counts it ("8 in 16 bays; 4 bays lost their drive since the server started") and Health says what to do if it was not on purpose. If you removed the drive, this clears at the next reboot.
- Hardware: a port that does not report its top speed (most do not) is no longer shown as "6.0 Gbps of unknown", and the known issue "A drive's SATA link runs below the port's speed" is no longer raised for it.
- Hardware: every port row shows its bay, also for empty bays and drives that went away (it showed "-").
- Shared plugin kit updated (7f5d8d3).

## 2026.12.11b
- Report: when the collector fails or hits its 90 s time limit, the report now says so ("### collector incomplete: ...") instead of looking complete; before, its exit status was never read.
- After updating, nothing needs restarting.

## 2026.12.11a
- The plugin file names its issue tracker (support=), so the Plugins page can link to it.
- The package carries its description: installing it now shows what the plugin is for under "PACKAGE DESCRIPTION:" instead of an empty heading.
- Shared plugin kit updated (139ebb6): the drive map behind the bay map and Main page labels finds each drive by an id that does not change (WWN, NVMe id, else model and serial) and knows more of its names. Nothing to set.

## 2026.12.05a
- Report: the anonymiser also takes SATA and SAS drive serials from the kernel (VPD page 0x80) and from udev, not only from Unraid's disk list and the NVMe serial attribute, so a drive serial is replaced also for a drive that Unraid does not list.
- After updating, nothing needs restarting.
## 2026.11.09a
- Overview: the enclosure is drawn as it looks. Front: the trays stand upright where they sit on the unit (HDD9-HDD12 top left, the four SSD trays under the LCD, HDD1-HDD8 along the bottom), with the LCD, its buttons, the status LEDs and the drive LED strip. Rear: the three fans, the switches and the four SFF-8088 ports, each with the bays it feeds and the drives the server sees through it. Each tray shows its bay, temperature, drive, Unraid slot and state; empty bays are dashed. LEDs, fans and switches are drawn but not read, and the page says so.
- Main page bay labels now also show for unassigned drives (Unassigned Devices puts a "Clear Disk" link after the drive name, which hid the label).
- History: with only one sample the time axis no longer spans years; it always shows the chosen 1, 6 or 24 hours ending now. The temperature labels of the axis are no longer cut off.

## 2026.11.08b
- Hardware tab: the page no longer stops before its known issues; the Overview and the other tabs were blank on a real server.

## 2026.11.08a
- First version. Utilities, QNAP Hardware, for a QNAP TL-D1600S on its QXP-1600eS-A1164 card.
- Overview: a live front view of the enclosure as its bays are labelled (HDD1-HDD12, SSD1-SSD4), each drive with its Unraid slot, temperature and state as Unraid last read them (no drive is woken), redrawn every 10 seconds; one card per unit (drives, hottest drive, health, card link, cabling); the bay map.
- Bay labels on the Main page: "HDD3" after each drive's name (setting on the Overview tab, on by default).
- History: drive temperatures per bay over 1, 6 or 24 hours, from one sample a minute kept in RAM (setting on the Overview tab; off = nothing runs in the background), with the same numbers as a table.
- Hardware: the card's PCIe links and error counters, the controllers' capabilities, each drive's SATA link, firmware and SMART counters; known issues checked against this server; what firmware can and cannot be read.
- Fans and LEDs: the enclosure runs them itself and the server has no way to reach them; the Hardware tab says so and why.
- Report: a read-only hardware report, anonymised on the server, to copy, download or open as an issue.
