#!/bin/bash
# shellcheck disable=SC2015,SC2016  # "check && ok || bad" is the test idiom; php -r code is single-quoted on purpose
# The pages of the built package with Unraid's real stylesheets in headless Chrome, on the made-up server of mkserver.sh, in
# all four themes; the history and report endpoints; the Main page labels' endpoint. OUT=<dir> keeps the screenshots.
set -uo pipefail
HERE=$(cd "$(dirname "$0")/.." && pwd); NAME=qnap-hardware
OUT=${OUT:-$HERE/tests/.work/shots}; mkdir -p "$OUT"
# shellcheck disable=SC1091
. "$HERE/kit/render/render-lib.sh"
# shellcheck disable=SC1091
. "$HERE/tests/checks-lib.sh"
PLUGIN_ROOT=$HERE "$HERE/kit/render/fetch-webgui.sh" >/dev/null
W=$HERE/tests/.work/render; rm -rf "$W"; mkdir -p "$W"
fail=0; ok() { echo "ok   $*"; }; bad() { echo "FAIL $*"; fail=1; }
VER=$(sed -n 's/^ *<!ENTITY version *"\([^"]*\)">.*/\1/p' "$HERE/$NAME.plg")
K=$HERE/tests/.work/server-r; bash "$HERE/tests/mkserver.sh" "$K" || { bad fixture; exit 1; }
export DRIVEMAP_ROOT=$K QNAPHW_SYS=$K/sys QNAPHW_PROC=$K/proc QNAPHW_ETC=$K/etc QNAPHW_KERNEL=6.18.58-Unraid QNAPHW_BIN_LSPCI=$K/bin/lspci QNAPHW_BIN_LSUSB=$K/bin/lsusb QNAPHW_BIN_DMESG=$K/bin/dmesg
TABS="Overview=QnapHWOverview,History=QnapHWHistory,Hardware=QnapHWHardware,Report=QnapHWReport,About=QnapHWAbout"
for theme in black white gray azure; do
  web=$W/web-$theme; stage_web "$web" || exit 1
  port=$(free_port); start_harness "$web" "$port" "$theme" "$TABS"; echo "$port" >"$W/port-$theme"
  for t in 1:overview 2:history 3:hardware 4:report 5:about; do
    shot "http://127.0.0.1:$port/?tab=${t%%:*}" "$OUT/$NAME-${t#*:}-$theme.png"
  done
  dom "http://127.0.0.1:$port/?tab=1" "$W/dom-$theme.html"; D=$W/dom-$theme.html
  [ "$(grep -o 'class="enc-bay ' "$D" | wc -l)" = 16 ] && grep -q 'data-enc-unit="0000:01:00.0"' "$D" && ok "$theme: Overview: live front view, 16 bays" || bad "$theme: front view"
  grep -q '42 °C in HDD9' "$D" && grep -q '12 in 16 bays, 1 in standby' "$D" && grep -q 'HDD6: SMART error' "$D" && ok "$theme: Overview: unit card (drives, hottest, health)" || bad "$theme: unit card"
  grep -q 'Bay map of QNAP TL-D1600S 1' "$D" && grep -q 'name="MAIN_BADGES"' "$D" && grep -q 'name="HISTORY"' "$D" && ok "$theme: Overview: bay map and settings" || bad "$theme: bay map/settings"
  grep -q 'samples kept' "$D" && ok "$theme: Overview: plugin health" || bad "$theme: health"
  grep -q 'QNAP TL-D1600S 1: drives' "$D" && grep -q 'controller 1 port 1 (ata21)' "$D" && grep -q 'ee349f37' "$D" && ok "$theme: Hardware: inventory" || bad "$theme: inventory"
  grep -q 'Cabling not confirmed' "$D" && grep -q 'Drives missing after a cold start' "$D" && grep -q 'Enclosure firmware' "$D" && ok "$theme: Hardware: known issues and firmware" || bad "$theme: issues"
  grep -q 'no way to reach them' "$D" && ok "$theme: Hardware: fans and LEDs said plainly" || bad "$theme: fans text"
  grep -q 'Report unsupported hardware' "$D" && grep -q "$VER" "$D" && grep -q 'QNAP Hardware is by luuvasara\.' "$D" && ! grep -q 'is by the luuvasara' "$D" && ok "$theme: Report and About (QNAP Hardware is by luuvasara.)" || bad "$theme: report/about"
  # moved from QNAP Expansion (2026-12-18): Locate and the cabling on the Overview tab, the Status checks on the Hardware tab
  [ "$(grep -o 'class="enc-loc"' "$D" | wc -l)" = 12 ] && grep -q 'data-enc="locout"' "$D" && grep -q 'data-seconds="20"' "$D" && ok "$theme: Overview: a Locate button per drive, its message line, 20 s" || bad "$theme: locate: $(grep -o 'class="enc-loc"' "$D" | wc -l) buttons"
  grep -q 'data-enc-dev="sdj" data-enc-standby="1"' "$D" && ok "$theme: Overview: a drive in standby is marked for Locate's question" || bad "$theme: standby row"
  grep -q 'not confirmed: Locate a drive below' "$D" && grep -q 'data-enc="cabling" data-switch="0000:01:00.0"' "$D" && grep -q 'value="Confirm cabling"' "$D" && [ "$(grep -o 'name="order\[\]"' "$D" | wc -l)" = 4 ] && ok "$theme: Overview: cabling not confirmed, the form offers it for the 4 controllers" || bad "$theme: cabling form"
  grep -q 'The enclosure works; some checks need a look.' "$D" && grep -q 'QXP-1600eS-A1164 at 0000:01:00.0: PCIe switch with 4 SATA controllers' "$D" && grep -q 'standard ahci driver' "$D" && grep -q 'All 5 links run at the speed' "$D" && grep -q 'No PCIe errors counted' "$D" && ok "$theme: Hardware: Status verdict and checks (card, driver, links, errors)" || bad "$theme: status checks"
  grep -q '12 drives in 16 bays' "$D" && grep -q 'no AHCI enclosure management' "$D" && grep -q 'Confirm it on the Overview tab' "$D" && ok "$theme: Hardware: Status drives, cabling, what cannot be reached" || bad "$theme: status drives/notes"
  grep -q 'What the server can see of QNAP TL-D1600S 1' "$D" && ok "$theme: Hardware: what the server can see of the enclosure" || bad "$theme: host notes"
  ! grep -q -E 'companion plugin|install QNAP Expansion|in QNAP Expansion, Enclosures|Locate in QNAP Expansion|Status tab of QNAP Expansion|QNAP Expansion.s (Status|Enclosures) tab' "$D" && ok "$theme: no page sends the user to QNAP Expansion" || bad "$theme: a page still sends the user to QNAP Expansion"
  # the whole Overview (bay map with Locate, the cabling form): a page as tall as the content
  [ "$theme" = white ] && "$CHROME" --headless=new --no-sandbox --disable-gpu --hide-scrollbars --window-size=1300,2300 --virtual-time-budget=3000 --screenshot="$OUT/$NAME-cabling-$theme.png" "http://127.0.0.1:$port/?tab=1" >/dev/null 2>&1
  [ "$theme" = black ] && shot "http://127.0.0.1:$port/?tab=3" "$OUT/$NAME-status-$theme.png"
  if php_errors "$web.log"; then bad "$theme: PHP errors"; fi
done
port=$(cat "$W/port-black"); E=http://127.0.0.1:$port/plugins/$NAME
[ "$(curl -s -o /dev/null -w '%{http_code}' "$E/include/history.php")" = 405 ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$E/include/report.php")" = 405 ] && ok "endpoints: GET refused" || bad "GET"
H=$(curl -s -d action=history -d range=3600 "$E/include/history.php")
php -r '$j = json_decode($argv[1], true); exit($j["ok"] && count($j["units"]) === 1 && count($j["units"][0]["series"]) === 12 && count($j["units"][0]["t"]) >= 59 && $j["units"][0]["series"][1]["label"] === "HDD2 (sdj)" ? 0 : 1);' "$H" && ok "history endpoint: 1 h, 12 bays" || bad "history: $(head -c 300 <<<"$H")"
Rj=$(curl -s -d action=collect "$E/include/report.php")
php -r '$j = json_decode($argv[1], true); $t = $j["text"] ?? ""; exit($j["ok"] && strpos($t, "### plugin view (qnap-hardware)") !== false && strpos($t, "bay HDD11: sdl") !== false && strpos($t, "nas-example") === false && !preg_match("/ENC\\d\\d[0-9a-f]{5}/", $t) ? 0 : 1);' "$Rj" && ok "report endpoint: collected, plugin view, no hostname or serial" || bad "report: $(head -c 400 <<<"$Rj")"
curl -s -d action=bays "$E/kit/enclosures.php" | grep -q '"sdl":{"bay":"HDD11"' && ok "Main page labels endpoint" || bad "bays endpoint"
curl -s -d action=view "$E/kit/enclosures.php" | grep -q '"HDD2":{"device":"sdj","slot":"Dev 2","temp":"standby"' && ok "live view endpoint" || bad "view endpoint"
[ -f "$W/web-black/plugins/$NAME/QnapHWBadges.page" ] && ok "Main page labels page in the package" || bad "badges page"
[ ! -e "$W/web-black/plugins/$NAME/QnapHWEnclosures.page" ] && ok "no second drawing: the kit's Enclosures tab is not built (the Overview draws the unit)" || bad "an Enclosures tab is in the package"
# Locate and the cabling through the endpoint, as the Overview's buttons send them
curl -s -d action=locate -d dev=sdj "$E/kit/enclosures.php" | grep -q '"confirm":true' && ok "endpoint: Locate asks before spinning up a drive in standby" || bad "endpoint locate standby"
curl -s -d action=cabling -d switch=0000:01:00.0 -d 'order[]=3' -d 'order[]=3' -d 'order[]=1' -d 'order[]=2' "$E/kit/enclosures.php" | grep -q 'different group' && ok "endpoint: a bad cabling is refused" || bad "endpoint cabling refuse"
curl -s -d action=cabling -d switch=0000:01:00.0 -d 'order[]=3' -d 'order[]=4' -d 'order[]=1' -d 'order[]=2' "$E/kit/enclosures.php" | grep -q '"ok":true' && [ -f "$K/boot/config/plugins/$NAME/enclosures.json" ] && ok "endpoint: cabling saved in this plugin's folder" || bad "endpoint cabling save"
dom "http://127.0.0.1:$port/?tab=1" "$W/dom-confirmed.html"
grep -q 'confirmed: every drive is shown in its bay' "$W/dom-confirmed.html" && grep -q 'value="Save cabling"' "$W/dom-confirmed.html" && grep -q 'The enclosure works: card, driver, links and drives are fine.' "$W/dom-confirmed.html" && ok "after saving: cabling confirmed on the Overview, Status all fine" || bad "confirmed view"
rm -f "$K/boot/config/plugins/$NAME/enclosures.json"

# four drives taken out while the server ran: their ports keep a link (as the empty ones do), the kernel's error record shows
# the drop; no port reports its top speed (example data, 2026-12-11)
G=$HERE/tests/.work/server-gone; bash "$HERE/tests/mkserver.sh" "$G" && php "$HERE/kit/render/enclosure-gone-fixture.php" "$G" || bad "gone fixture"
for theme in black white; do
  web=$W/web-gone-$theme; stage_web "$web" || exit 1; port=$(free_port)
  DRIVEMAP_ROOT=$G QNAPHW_SYS=$G/sys QNAPHW_PROC=$G/proc QNAPHW_ETC=$G/etc start_harness "$web" "$port" "$theme" "$TABS"
  shot "http://127.0.0.1:$port/?tab=1" "$OUT/$NAME-overview-gone-$theme.png"; shot "http://127.0.0.1:$port/?tab=3" "$OUT/$NAME-hardware-gone-$theme.png"
  dom "http://127.0.0.1:$port/?tab=1" "$W/gone-$theme.html"; D=$W/gone-$theme.html
  grep -q '8 in 16 bays, 1 in standby; 4 bays lost their drive since the server started' "$D" && ok "$theme gone: Overview counts" || bad "$theme gone: Overview counts"
  grep -q 'HDD1, HDD6, HDD9, HDD10: no drive answers any more.' "$D" && grep -q 'If you removed them, nothing is wrong' "$D" && ok "$theme gone: Health says what happened and what to do" || bad "$theme gone: Health"
  grep -q '<td colspan="7"><i class="fa fa-warning orange-text" aria-hidden="true"></i> No drive answers. A drive was on this port (ata32)' "$D" && ok "$theme gone: bay map row" || bad "$theme gone: bay map row"
  tr -d '\n' <"$D" >"$D.flat"
  grep -q '<th scope="row">HDD3</th><td>controller 3 port 2 (ata30)</td><td>6.0 Gbps</td><td>-</td>' "$D.flat" && grep -q '<th scope="row">HDD1</th><td>controller 3 port 4 (ata32)</td><td>6.0 Gbps</td><td>drive gone</td>' "$D.flat" && ! grep -q '<td>6.0 Gbps of ' "$D.flat" && ok "$theme gone: Hardware ports: bays from the cabling, no 'of <unknown>'" || bad "$theme gone: Hardware ports"
  grep -q 'A drive.s SATA link runs below the port.s speed</th><td><i class="fa fa-check' "$D" && ok "$theme gone: slow-link issue not raised" || bad "$theme gone: slow-link issue"
  if php_errors "$web.log"; then bad "$theme gone: PHP errors"; fi
done
Rg=$(curl -s -d action=collect "http://127.0.0.1:$port/plugins/$NAME/include/report.php")
php -r '$t = json_decode($argv[1], true)["text"] ?? ""; exit(preg_match("/bay HDD1: gone since 2026-11-23 \\d\\d:\\d\\d \\(ata32\\)/", $t) && strpos($t, "bay HDD3: empty") !== false ? 0 : 1);' "$Rg" && ok "report: gone and empty bays" || bad "report gone: $(head -c 300 <<<"$Rg")"
render_cleanup
[ $fail = 0 ] && echo "ALL PASSED" || echo FAILED
exit $fail
