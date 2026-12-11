#!/bin/bash
# The checks of checks-lib.sh against logs and collectors made for the purpose. render-test.sh runs with `set -uo pipefail`,
# so this does too: a match must be reported however many there are, and a command must not be excused by a /dev/null
# redirect on its line. Offline, a few seconds.
set -uo pipefail
HERE=$(cd "$(dirname "$0")/.." && pwd); T=$HERE/tests
# shellcheck disable=SC1091
. "$T/checks-lib.sh"
fail=0; ok() { echo "ok   $*"; }; bad() { echo "FAIL $*"; fail=1; }
W=$T/.work/checks; rm -rf "$W"; mkdir -p "$W"
# php_errors: the log of a page with 0, 3, 200 and 5000 PHP warnings (each in the form the PHP server logs)
for n in 0 3 200 5000; do
  yes '[Fri Dec 11 19:00:00.000000 2026] PHP Warning:  Undefined variable $x in /w/include/qnaphw.php on line 42' | head -n "$n" >"$W/web.$n.log"
  seen=0; for _ in $(seq 40); do php_errors "$W/web.$n.log" >/dev/null && seen=$((seen + 1)); done
  if [ "$n" = 0 ]; then [ "$seen" = 0 ] && ok "php_errors: a clean log is not reported" || bad "php_errors: a clean log was reported $seen times of 40"
  else [ "$seen" = 40 ] && ok "php_errors: $n warnings reported every time" || bad "php_errors: $n warnings reported only $seen times of 40"; fi
done
[ "$(php_errors "$W/web.5000.log" | wc -l)" -le 5 ] && ok "php_errors: prints at most five lines" || bad "php_errors: more than five lines printed"
# collector_forbidden: the real collector is clean; one injected line each is not
C=$HERE/src/usr/local/emhttp/plugins/qnap-hardware/scripts/qnaphw-report
collector_forbidden "$C" >"$W/real.out" && bad "collector_forbidden: the real collector was flagged: $(head -c 200 "$W/real.out")" || ok "collector_forbidden: the real collector is clean"
n=0
while IFS= read -r line; do
  n=$((n + 1)); cp "$C" "$W/c$n"; printf '%s\n' "$line" >>"$W/c$n"
  collector_forbidden "$W/c$n" >/dev/null && ok "collector_forbidden: flags: $line" || bad "collector_forbidden: missed: $line"
done <<'LINES'
smartctl -a /dev/sda
smartctl -a /dev/sda >/dev/null 2>&1 || :
hdparm -y /dev/sda 2>/dev/null
echo x >/dev/null; dd if=/dev/zero of=/dev/sda
echo x >/dev/null; echo y >"$SYS/leds/x"
LINES
cp "$C" "$W/ok1"; printf '%s\n' 'echo "no drive" >/dev/null 2>&1' 'x=$(cat /proc/cpuinfo 2>/dev/null | head -1)' >>"$W/ok1"
collector_forbidden "$W/ok1" >/dev/null && bad "collector_forbidden: harmless /dev/null redirects flagged" || ok "collector_forbidden: harmless /dev/null redirects are not flagged"
[ $fail = 0 ] && echo "checks: ALL PASSED" || echo "checks: FAILED"
exit $fail
