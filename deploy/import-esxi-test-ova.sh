#!/usr/bin/env bash
set -Eeuo pipefail

# Import an ANERP OVA into a dedicated non-production ESXi/vCenter inventory.
# No production name is accepted, and power-on requires an exact confirmation.
: "${GOVC_URL:?Set GOVC_URL to the ESXi/vCenter SDK endpoint}"
: "${GOVC_USERNAME:?Set GOVC_USERNAME to a least-privilege import account}"
: "${GOVC_PASSWORD:?Set GOVC_PASSWORD through a secure secret store}"
: "${ANERP_TEST_OVA:?Set ANERP_TEST_OVA to the exported .ova file}"
: "${ANERP_ESXI_VM_NAME:?Set ANERP_ESXI_VM_NAME to a unique ANERP-TEST-* VM name}"
: "${ANERP_ESXI_DATASTORE:?Set ANERP_ESXI_DATASTORE to the dedicated test datastore}"
: "${ANERP_ESXI_RESOURCE_POOL:?Set ANERP_ESXI_RESOURCE_POOL to the test resource pool}"
: "${ANERP_ESXI_IMPORT_OPTIONS:?Set ANERP_ESXI_IMPORT_OPTIONS to a reviewed govc import-spec JSON file}"
: "${ANERP_ESXI_IMPORT_CONFIRMATION:?Type the exact import confirmation}"

command -v govc >/dev/null 2>&1 || { echo "govc is required (https://github.com/vmware/govmomi)." >&2; exit 1; }
command -v sha256sum >/dev/null 2>&1 || { echo "sha256sum is required." >&2; exit 1; }
command -v python3 >/dev/null 2>&1 || { echo "python3 is required to validate the import options JSON." >&2; exit 1; }

OVA="$(realpath "$ANERP_TEST_OVA")"
OPTIONS="$(realpath "$ANERP_ESXI_IMPORT_OPTIONS")"
[[ -f "$OVA" && -s "$OVA" ]] || { echo "OVA file is missing or empty: $OVA" >&2; exit 1; }
[[ "$OVA" == *.ova ]] || { echo "ANERP_TEST_OVA must point to a .ova file." >&2; exit 1; }
[[ -f "$OPTIONS" && -s "$OPTIONS" ]] || { echo "The reviewed import options file is missing or empty." >&2; exit 1; }
python3 -m json.tool "$OPTIONS" >/dev/null

if [[ ! "$ANERP_ESXI_VM_NAME" =~ ^ANERP-TEST-[A-Za-z0-9._-]{1,48}$ ]]; then
  echo "Refusing VM name. It must start with ANERP-TEST- and contain only letters, numbers, dot, underscore or hyphen." >&2
  exit 2
fi
EXPECTED_CONFIRMATION="IMPORT AND POWER ON $ANERP_ESXI_VM_NAME"
if [[ "$ANERP_ESXI_IMPORT_CONFIRMATION" != "$EXPECTED_CONFIRMATION" ]]; then
  echo "Confirmation mismatch. Type exactly: $EXPECTED_CONFIRMATION" >&2
  exit 2
fi

if [[ -f "$OVA.sha256" ]]; then
  echo "Verifying OVA SHA-256 manifest..."
  (cd "$(dirname "$OVA")" && sha256sum --check "$(basename "$OVA").sha256")
else
  echo "No adjacent .sha256 manifest was found; refusing an unverified OVA." >&2
  exit 2
fi

# GOVC_INSECURE is intentionally not enabled. Configure GOVC_TLS_CA_CERTS
# or GOVC_TLS_KNOWN_HOSTS for private CA / self-signed test certificates.
govc about >/dev/null
govc datastore.info -ds "$ANERP_ESXI_DATASTORE" >/dev/null
govc pool.info "$ANERP_ESXI_RESOURCE_POOL" >/dev/null

if govc vm.info "$ANERP_ESXI_VM_NAME" >/dev/null 2>&1; then
  echo "A VM named '$ANERP_ESXI_VM_NAME' already exists. Refusing to overwrite or replace it." >&2
  exit 3
fi

IMPORT_ARGS=(
  "-name=$ANERP_ESXI_VM_NAME"
  "-ds=$ANERP_ESXI_DATASTORE"
  "-pool=$ANERP_ESXI_RESOURCE_POOL"
  "-options=$OPTIONS"
)
if [[ -n "${ANERP_ESXI_HOST:-}" ]]; then IMPORT_ARGS+=("-host=$ANERP_ESXI_HOST"); fi
if [[ -n "${ANERP_ESXI_VM_FOLDER:-}" ]]; then IMPORT_ARGS+=("-folder=$ANERP_ESXI_VM_FOLDER"); fi

echo "Importing verified OVA as '$ANERP_ESXI_VM_NAME' into datastore '$ANERP_ESXI_DATASTORE'."
echo "Network port-group mapping is taken from reviewed import spec: $OPTIONS"
govc import.ova "${IMPORT_ARGS[@]}" "$OVA"

govc vm.info "$ANERP_ESXI_VM_NAME" >/dev/null
echo "Import verified. Powering on the isolated test VM..."
govc vm.power -on "$ANERP_ESXI_VM_NAME"
govc vm.info "$ANERP_ESXI_VM_NAME"

if [[ -n "${ANERP_TEST_VM_URL:-}" ]]; then
  case "$ANERP_TEST_VM_URL" in http://*|https://*) ;; *) echo "ANERP_TEST_VM_URL must use http:// or https://." >&2; exit 2;; esac
  command -v curl >/dev/null 2>&1 || { echo "curl is required for optional guest health check." >&2; exit 1; }
  echo "Waiting for guest HTTP health: $ANERP_TEST_VM_URL/up"
  curl --fail --silent --show-error --retry 60 --retry-connrefused --retry-delay 5 --max-time 10 "$ANERP_TEST_VM_URL/up"
fi

echo "ANERP test VM imported and powered on: $ANERP_ESXI_VM_NAME"
echo "Complete the guest-level acceptance checklist in docs/ESXI_DEPLOYMENT.md."
