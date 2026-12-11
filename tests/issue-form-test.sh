#!/bin/bash
# The GitHub issue form and the note the Report tab puts in it must agree on where a downloaded report is attached.
# GitHub: a textarea with `render` takes no attachments; attaching is done in an `upload` element (label, description,
# validations.required, validations.accept; docs.github.com ... syntax-for-githubs-form-schema). Offline.
set -uo pipefail
HERE=$(cd "$(dirname "$0")/.." && pwd)
Y=$HERE/.github/ISSUE_TEMPLATE/hardware-report.yml; J=$HERE/src/usr/local/emhttp/plugins/qnap-hardware/js/qnaphw-report.js
fail=0; ok() { echo "ok   $*"; }; bad() { echo "FAIL $*"; fail=1; }
# split the body into elements: one "type:" line each
W=$HERE/tests/.work/form; rm -rf "$W"; mkdir -p "$W"
awk -v d="$W" '/^  - type:/ {n++} n {print > (d "/el" n)}' "$Y"
bad_el=$(grep -l '^ *render:' "$W"/el* | xargs -r grep -li 'attach' || true)
[ -z "$bad_el" ] && ok "form: no field with render: asks for an attachment" || bad "form: a field with render: tells users to attach a file (GitHub gives such a field no attachments): $bad_el"
up=$(grep -l '^  - type: upload' "$W"/el* || true)
[ -n "$up" ] && ok "form: there is an upload element" || bad "form: no upload element for the downloaded report"
label=$([ -n "$up" ] && sed -n 's/^ *label: *//p' "$up" | head -1 | tr -d '"')
[ -n "$label" ] && grep -qF "\"$label\"" "$J" && ok "note: the JS note names the upload field \"$label\"" || bad "note: the JS note does not name the upload field (label: ${label:-none})"
[ -n "$up" ] && grep -q 'required: false' "$up" && ok "form: the upload is optional (a report that fits a link needs none)" || bad "form: upload missing or required"
[ -n "$up" ] && grep -q 'accept:.*\.txt' "$up" && ok "form: the upload accepts .txt (the download is qnap-hardware-report-*.txt)" || bad "form: upload does not accept .txt"
grep -q 'drag it into this box' "$J" && bad "note: still says to drag the file into the form's report box" || ok "note: no instruction to drop the file into the report box"
[ $fail = 0 ] && echo "issue-form: ALL PASSED" || echo "issue-form: FAILED"
exit $fail
