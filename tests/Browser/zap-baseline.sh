#!/bin/sh
# OWASP ZAP baseline (passive) scan of the bundle's website routes (FW-982, ADR 006). Fails on a medium or high alert.
# Usage: zap-baseline.sh <base-url> <form-id> <submission-uuid>; needs Docker and jq.
set -eu

base_url=$1
form_id=$2
submission=$3
reports=$(pwd)/zap-report

# The host sets the CSP and framing policy for its pages (ADR 020): Content Security Policy header not set,
# missing anti-clickjacking header.
host_owned='["10038","10020"]'

mkdir -p "$reports"
chmod 777 "$reports"

# Wizard page, Turbo frame, payment return page and receipt preview (POST only). The fresh install runs without
# Commerce, so the payment and invoice routes answer 404 here; their security headers are locked by
# tests/Unit/Commerce/UserInterface/Http/InvoiceResponseTest.php and the functional tests of those routes (FW-994c).
for path in "/fw-browser-smoke/$form_id" "/_wizard/$form_id" "/_wizard/pay/$submission" "/_wizard/preview/$form_id"; do
    report=$(printf '%s' "$path" | tr -c 'A-Za-z0-9' '-').json
    docker run --rm --network host -v "$reports:/zap/wrk:rw" ghcr.io/zaproxy/zaproxy:stable \
        zap-baseline.py -t "$base_url$path" -J "$report" -m 1 -I
done

findings=$(jq -r --argjson ignored "$host_owned" '
    .site[].alerts[]
    | select((.riskcode | tonumber) >= 2 and (.pluginid as $id | $ignored | index($id) | not))
    | "\(.riskdesc) · \(.name) (\(.pluginid)) at \(.instances[0].uri)"
' "$reports"/*.json | sort -u)

if [ -n "$findings" ]; then
    echo "$findings"
    exit 1
fi
