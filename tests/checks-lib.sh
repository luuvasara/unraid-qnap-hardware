#!/bin/bash
# checks-lib.sh - the two checks of the test scripts that look at other files; sourced by render-test.sh and run-tests.sh and
# tried out by checks-test.sh (a check that cannot fail is no check).
# php_errors LOG: prints up to five PHP error lines of LOG; status 0 when there is one.
# (grep -m 5, not a pipe into head: with pipefail the SIGPIPE of grep would turn "found" into "not found".)
php_errors() { grep -m 5 -E "PHP (Warning|Fatal|Parse|Notice|Deprecated)" "$1"; }
# collector_forbidden FILE: prints the lines of the collector that could touch a device or write; status 0 when there is one.
# Only the redirects to /dev/null are taken out of a line before it is looked at, never the line itself.
collector_forbidden() { grep -v '^#' "$1" | sed -E 's#[0-9]*>>? *"?/dev/null"?##g' | grep -nE '\b(smartctl|hdparm|sg_[a-z]+|dd|setpci|tee|mknod)\b|>>? *"?[$/]'; }
