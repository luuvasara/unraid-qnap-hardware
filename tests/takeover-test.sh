#!/bin/bash
# shellcheck disable=SC2015  # "check && ok || bad" is the test idiom
# The take-over of QNAP Expansion at install (scripts/qnaphw-migrate, scripts/qnaphw-takeover) on captured trees, with a stub
# "plugin" command. Run by run-tests.sh after it staged the kit next to the plugin's files. Workstation only.
set -u
HERE=$(cd "$(dirname "$0")/.." && pwd) || exit 2; T=${HERE:?}/tests
P=$HERE/src/usr/local/emhttp/plugins/qnap-hardware
[ -d "$P/kit" ] || { echo "FAIL stage the kit first (run-tests.sh does)"; exit 2; }
W=$T/.work/takeover; rm -rf "${W:?}"; mkdir -p "$W"
fail=0; ok() { echo "ok   $*"; }; bad() { echo "FAIL $*"; fail=1; }
mk() {   # mk <dir>: a flash with both plugins' folders
  rm -rf "$1"; mkdir -p "$1/boot/config/plugins/qnap-expansion" "$1/boot/config/plugins/qnap-hardware" "$1/var/log/plugins"
}
migrate() { DRIVEMAP_ROOT=$1 php "$P/scripts/qnaphw-migrate"; }
X=boot/config/plugins/qnap-expansion/enclosures.json; H=boot/config/plugins/qnap-hardware/enclosures.json; M=boot/config/plugins/qnap-hardware/migrated-from-qnap-expansion
json() { php -r '$j = json_decode(file_get_contents($argv[1]), true); echo json_encode($j);' "$1"; }

# 1. fresh: the confirmation is copied, the source stays as it was, the marker is written
D=$W/fresh; mk "$D"; echo '{"0000:01:00.0":[3,4,1,2]}' >"$D/$X"; s1=$(md5sum <"$D/$X")
out=$(migrate "$D"); rc=$?
[ $rc = 0 ] && [ "$(json "$D/$H")" = '{"0000:01:00.0":[3,4,1,2]}' ] && [ "$(md5sum <"$D/$X")" = "$s1" ] && [ -s "$D/$M" ] && grep -q '1 unit(s) added' <<<"$out" \
  && ok "fresh: copied, QNAP Expansion's file unchanged, marker written: $out" || bad "fresh: rc $rc, out $out, hw $(cat "$D/$H" 2>&1)"
left=$(find "$D/boot/config/plugins/qnap-hardware" -name '*.new' | wc -l); [ "$left" = 0 ] && ok "fresh: no temporary file left" || bad "fresh: $left temporary file(s) left"

# 2. a unit already set here keeps its setting; another unit is added; the object form is kept as it is
D=$W/merge; mk "$D"
echo '{"0000:01:00.0":[1,2,3,4]}' >"$D/$H"
echo '{"0000:01:00.0":[3,4,1,2],"0000:81:00.0":{"groups":[2,1,4,3],"confirmed":true},"junk":[1],"0000:82:00.0":"x"}' >"$D/$X"
out=$(migrate "$D"); rc=$?
[ $rc = 0 ] && [ "$(json "$D/$H")" = '{"0000:01:00.0":[1,2,3,4],"0000:81:00.0":{"groups":[2,1,4,3],"confirmed":true}}' ] && grep -q '1 unit(s) added, 1 already set here (kept)' <<<"$out" && grep -q '2 entry(ies) not a unit and skipped' "$D/$M" \
  && ok "merge: own setting wins, the other unit added, entries that are not a unit skipped" || bad "merge: rc $rc, out $out, hw $(cat "$D/$H"), marker $(cat "$D/$M" 2>&1)"

# 3. once: with the marker, a later change in QNAP Expansion's file is not copied
echo '{"0000:01:00.0":[4,3,2,1],"0000:83:00.0":[1,2,3,4]}' >"$D/$X"; s2=$(md5sum <"$D/$H")
out=$(migrate "$D"); rc=$?
[ $rc = 0 ] && [ -z "$out" ] && [ "$(md5sum <"$D/$H")" = "$s2" ] && ok "once: the marker stops a second copy" || bad "once: rc $rc, out $out"

# 4. nothing confirmed in QNAP Expansion: nothing written, no marker (it is looked at again next time)
D=$W/none; mk "$D"
out=$(migrate "$D"); rc=$?
[ $rc = 0 ] && [ -z "$out" ] && [ ! -e "$D/$H" ] && [ ! -e "$D/$M" ] && ok "no source: nothing written" || bad "no source: rc $rc, out $out"

# 5. a source that cannot be read: exit 1, says so, nothing changed, no marker
D=$W/badsrc; mk "$D"; echo '{"0000:01:00.0":[3,4,' >"$D/$X"; echo '{"0000:01:00.0":[1,2,3,4]}' >"$D/$H"; s3=$(md5sum <"$D/$H")
out=$(migrate "$D"); rc=$?
[ $rc = 1 ] && grep -q 'cannot be read' <<<"$out" && [ "$(md5sum <"$D/$H")" = "$s3" ] && [ ! -e "$D/$M" ] && ok "unreadable source: exit 1, said, nothing changed" || bad "unreadable source: rc $rc, out $out"

# 6. our own file cannot be read: it is not overwritten
D=$W/badown; mk "$D"; echo '{"0000:01:00.0":[3,4,1,2]}' >"$D/$X"; echo 'not json' >"$D/$H"
out=$(migrate "$D"); rc=$?
[ $rc = 1 ] && [ "$(cat "$D/$H")" = 'not json' ] && [ ! -e "$D/$M" ] && grep -q 'Neither file was changed' <<<"$out" && ok "unreadable own file: left as it is, exit 1" || bad "unreadable own file: rc $rc, out $out"

# 7. another writer holds the kit's lock of the file: no write, exit 1 after the kit's wait, said
D=$W/locked; mk "$D"; echo '{"0000:01:00.0":[3,4,1,2]}' >"$D/$X"
( flock -x 9; sleep 8 ) 9>"$D/$H.lock" & lp=$!
sleep 0.5
out=$(migrate "$D"); rc=$?
wait "$lp"
[ $rc = 1 ] && grep -q 'being saved by something else' <<<"$out" && [ ! -e "$D/$H" ] && [ ! -e "$D/$M" ] && ok "lock held by another writer: not written, exit 1, said" || bad "locked: rc $rc, out $out"

# 8. takeover with QNAP Expansion installed: copies, then "plugin remove qnap-expansion.plg"
stub() {   # stub <dir> <exit>: a plugin command that logs its arguments and, on success, does what "plugin remove" does with the files
  cat >"$1/plugin" <<EOF
#!/bin/bash
echo "\$*" >>"$1/plugin.log"
[ "$2" = 0 ] || { echo "plugin: run failed"; exit $2; }
rm -f "$1/var/log/plugins/\$2"; mkdir -p "$1/boot/config/plugins-removed"; mv "$1/boot/config/plugins/\$2" "$1/boot/config/plugins-removed/"
echo "plugin: \$2 removed"
EOF
  chmod 755 "$1/plugin"
}
D=$W/inst; mk "$D"; echo '{"0000:01:00.0":[3,4,1,2]}' >"$D/$X"; echo '<PLUGIN/>' >"$D/boot/config/plugins/qnap-expansion.plg"; ln -s "$D/boot/config/plugins/qnap-expansion.plg" "$D/var/log/plugins/qnap-expansion.plg"; stub "$D" 0
out=$(DRIVEMAP_ROOT=$D QNAPHW_BIN_PLUGIN=$D/plugin bash "$P/scripts/qnaphw-takeover"); rc=$?
[ $rc = 0 ] && [ "$(cat "$D/plugin.log")" = 'remove qnap-expansion.plg' ] && [ -e "$D/$H" ] && [ -f "$D/boot/config/plugins-removed/qnap-expansion.plg" ] && grep -q 'QNAP Expansion removed' <<<"$out" && [ -s "$D/$X" ] \
  && ok "installed: cabling copied, then plugin remove qnap-expansion.plg; its settings stay" || bad "installed: rc $rc, out $out, log $(cat "$D/plugin.log" 2>&1)"

# 9. the remove fails: said, exit 1 (the install goes on: the .plg ignores it), the copy is still done
D=$W/fails; mk "$D"; echo '{"0000:01:00.0":[3,4,1,2]}' >"$D/$X"; echo '<PLUGIN/>' >"$D/boot/config/plugins/qnap-expansion.plg"; ln -s "$D/boot/config/plugins/qnap-expansion.plg" "$D/var/log/plugins/qnap-expansion.plg"; stub "$D" 1
out=$(DRIVEMAP_ROOT=$D QNAPHW_BIN_PLUGIN=$D/plugin bash "$P/scripts/qnaphw-takeover"); rc=$?
[ $rc = 1 ] && grep -q 'could not be removed (exit status 1). Remove it on the Plugins page' <<<"$out" && [ -e "$D/$H" ] && ok "remove fails: said with its exit status, exit 1, cabling copied anyway" || bad "remove fails: rc $rc, out $out"

# 10. a .plg on the flash that is not installed: moved to plugins-removed as "plugin remove" would, no plugin command run
D=$W/notinst; mk "$D"; echo '<PLUGIN/>' >"$D/boot/config/plugins/qnap-expansion.plg"; stub "$D" 0
out=$(DRIVEMAP_ROOT=$D QNAPHW_BIN_PLUGIN=$D/plugin bash "$P/scripts/qnaphw-takeover"); rc=$?
[ $rc = 0 ] && [ ! -e "$D/plugin.log" ] && [ ! -e "$D/boot/config/plugins/qnap-expansion.plg" ] && [ -f "$D/boot/config/plugins-removed/qnap-expansion.plg" ] && ok "not installed: its .plg moved to plugins-removed" || bad "not installed: rc $rc, out $out"

# 11. no QNAP Expansion at all: nothing run, nothing said
D=$W/clean; mk "$D"; stub "$D" 0
out=$(DRIVEMAP_ROOT=$D QNAPHW_BIN_PLUGIN=$D/plugin bash "$P/scripts/qnaphw-takeover"); rc=$?
[ $rc = 0 ] && [ -z "$out" ] && [ ! -e "$D/plugin.log" ] && [ ! -e "$D/boot/config/plugins-removed" ] && ok "no QNAP Expansion: nothing run, nothing said" || bad "clean: rc $rc, out $out"
exit $fail
