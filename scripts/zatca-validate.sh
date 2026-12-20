#!/bin/bash
# Signs each given invoice XML with the SDK's sample key and validates it with ZATCA's own validator (offline).
# Needs Java and the SDK unzipped in docs/zatca/sdk/ (git-ignored), with its install.sh run once.  Usage: scripts/zatca-validate.sh file.xml [file2.xml ...]
set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SDK="$(ls -d "$ROOT"/docs/zatca/sdk/zatca-envoice-sdk-*/ | head -1)"
# Java 17 is the safe choice for the SDK; use it when installed.
J17="$(/usr/libexec/java_home -v 17 2>/dev/null || true)"; [ -n "$J17" ] && export JAVA_HOME="$J17" PATH="$J17/bin:$PATH"
export FATOORA_HOME="$SDK/Apps" SDK_CONFIG="$SDK/Configuration/config.json"
for f in "$@"; do
  signed="${f%.xml}-signed.xml"
  "$SDK/Apps/fatoora" -sign -qr -invoice "$f" -signedInvoice "$signed" >/dev/null 2>&1
  echo "=== $f"
  "$SDK/Apps/fatoora" -validate -invoice "$signed" 2>&1 | grep "validation result\|CODE :\|GLOBAL" | sed 's/.*Impl - //; s/.*Service - //' | cut -c1-300
done
