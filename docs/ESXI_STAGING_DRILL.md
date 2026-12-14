# Real ESXi staging drill

**Purpose:** perform the first real VMware ESXi/vCenter export, OVA import, guest boot and HTTP health check. This is separate from the mocked ESXi fixture in `.github/workflows/phase-1-foundation.yml`.

**Workflow:** `.github/workflows/esxi-staging-drill.yml`  
**Dispatch branch:** `feat/staging-license-key-separation` (after the workflow has been merged to `main`)  
**GitHub Environment:** `esxi-staging`  
**Runner label:** `self-hosted, linux, esxi-staging`

## Important boundary

The connected Railway Ubuntu services are cloud services and are not evidence of a route into a private ESXi management network. The real drill therefore requires a dedicated Linux self-hosted GitHub Actions runner installed on a controlled machine with private LAN or VPN reachability to both the ESXi/vCenter SDK endpoint and the isolated guest network. Do not expose the ESXi management interface directly to the public internet for this workflow.

Do not use a customer production OVA as the source VM. The source must be a powered-off synthetic staging/test VM. The workflow refuses other source-name patterns, verifies that the source is already powered off, and does not power it off itself.

## 1. Prepare GitHub Environment protection

Create the GitHub repository Environment named `esxi-staging` and configure it before dispatch:

- Require approval from an infrastructure owner/reviewer.
- Restrict deployment branches to `feat/staging-license-key-separation`.
- Do not allow untrusted pull-request workflows to use the runner or Environment secrets.
- Keep this environment separate from Production and all customer deployments.

The workflow requires manual dispatch and the protected Environment. It is not part of push or pull-request CI.

## 2. Prepare a dedicated Linux runner

Register a dedicated Linux self-hosted runner for this repository, then add the custom label `esxi-staging` in addition to the default `self-hosted` and `linux` labels. The runner must be able to:

- Reach the ESXi/vCenter SDK endpoint over HTTPS.
- Reach the isolated staging guest network and the guest's `/up` health endpoint.
- Write to a separately mounted, access-controlled evidence volume.
- Run Bash, `govc`, `jq`, `findmnt`, `sha256sum`, `curl`, `tar` and Python 3.

Install a current approved `govc` release from the VMware govmomi project. Configure the ESXi/vCenter certificate chain through the runner's OS trust store or a trusted CA/known-hosts file. The workflow refuses `GOVC_INSECURE=1`; do not work around certificate validation.

Keep the runner single-purpose. Do not put customer or production credentials on it. Restrict access to its host and remove/disable the runner when the staging activity is complete.

## 3. Configure the protected Environment secrets and variables

Create these **Environment secrets** in `esxi-staging`:

| Secret | Purpose |
|---|---|
| `GOVC_URL` | HTTPS ESXi/vCenter SDK URL, e.g. `https://host.example.local/sdk` |
| `GOVC_USERNAME` | Least-privilege staging export/import account |
| `GOVC_PASSWORD` | Password for that account |
| `ANERP_ESXI_IMPORT_OPTIONS_JSON` | Reviewed govc import spec JSON with at least one explicit `NetworkMapping` entry pointing to the isolated staging port group |

Create these **Environment variables**:

| Variable | Purpose |
|---|---|
| `ANERP_ESXI_EVIDENCE_ROOT` | Absolute path on the runner to a dedicated mounted evidence volume |
| `GOVC_TLS_CA_CERTS` | Optional runner-local path to trusted CA certificate file |
| `GOVC_TLS_KNOWN_HOSTS` | Optional runner-local path to govc known-hosts file |
| `ANERP_ESXI_HOST` | Optional target ESXi host name when importing through vCenter |

The CA and known-hosts variables are filesystem paths on the runner, not PEM material. The evidence root must be outside the Git checkout and on a mount other than `/`. Keep the OVA and evidence directory access-controlled; the workflow intentionally does not upload the appliance image to GitHub artifacts.

Use an ESXi/vCenter account limited to the dedicated staging inventory, test datastore, test resource pool, and staging network. Avoid broad administrator rights where the vCenter permissions model permits a narrower role. The account must be able to read/export the source VM, inspect the selected datastore/resource pool, import a new VM and power on the new test VM. Do not grant it rights to modify or delete production VMs.

## 4. Dispatch the workflow

From GitHub Actions, select **ANERP Real ESXi Staging Drill**, choose branch `feat/staging-license-key-separation`, and enter:

- `source_vm_name`: a powered-off synthetic VM beginning `ANERP-STAGING-` or `ANERP-TEST-`.
- `target_vm_name`: a new, unique name beginning `ANERP-TEST-`.
- `target_datastore`: the dedicated test datastore.
- `target_resource_pool`: the dedicated test resource pool.
- `target_vm_folder`: the dedicated inventory folder containing `ANERP-Staging` or `ANERP-Test`.
- `guest_health_url`: the isolated guest base URL (the workflow checks `/up`).
- `import_confirmation`: exactly `IMPORT AND POWER ON <target_vm_name>`.

The workflow then confirms live ESXi connectivity and TLS trust, checks the source VM power state, exports the source VM, creates and verifies an OVA SHA-256 manifest, imports the OVA under the new test name, powers on that test VM, and checks the guest's `/up` endpoint.

The workflow does not stop, power off, overwrite or delete the source VM. It does not overwrite an existing target VM. It deliberately leaves the imported test VM running and retains the OVA, checksum and a sanitised acceptance summary on the runner's evidence volume.

## 4A. Workflow dispatch after merge

Once this reviewed workflow is merged to `main`, it will appear in the GitHub Actions sidebar. Dispatch it using branch `feat/staging-license-key-separation` while that branch remains available and the protected `esxi-staging` environment is restricted to that ref. The manual workflow_dispatch event is required; a push or pull-request event cannot execute the real ESXi job.

If the feature branch is later deleted, update the Environment branch restriction and the workflow's checkout policy through a reviewed change before selecting another dispatch ref. Do not weaken the self-hosted runner, environment approval, source VM name, isolated network, TLS trust or target import-confirmation controls.

Before a protected runner exists, an infrastructure operator can use the existing export/import scripts from this branch directly on a prepared Linux runner. Set the same secret values locally in a protected shell or secure secret manager; do not commit them, print them, or paste them into chat:

```bash
set -Eeuo pipefail
umask 077
unset GOVC_INSECURE

# Set these securely in the operator's shell/secret manager:
# GOVC_URL, GOVC_USERNAME, GOVC_PASSWORD
# ANERP_ESXI_VM, ANERP_TEST_OVA, ANERP_ESXI_VM_NAME
# ANERP_ESXI_DATASTORE, ANERP_ESXI_RESOURCE_POOL, ANERP_ESXI_VM_FOLDER
# ANERP_ESXI_IMPORT_OPTIONS, ANERP_ESXI_IMPORT_CONFIRMATION
# ANERP_TEST_VM_URL, ANERP_ESXI_EVIDENCE_ROOT

govc about >/dev/null
SOURCE_INFO="$(mktemp)"
trap 'rm -f "$SOURCE_INFO"' EXIT
govc vm.info -json "$ANERP_ESXI_VM" > "$SOURCE_INFO"
test "$(jq -r '.VirtualMachines[0].Runtime.PowerState // empty' "$SOURCE_INFO")" = "poweredOff"

RUN_DIR="$ANERP_ESXI_EVIDENCE_ROOT/manual-$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -m 0700 -p "$RUN_DIR"
bash deploy/export-esxi-ova.sh "$RUN_DIR/export"

# Set ANERP_TEST_OVA to the one .ova produced in "$RUN_DIR/export".
# Set ANERP_ESXI_IMPORT_CONFIRMATION exactly to:
#   IMPORT AND POWER ON $ANERP_ESXI_VM_NAME
bash deploy/import-esxi-test-ova.sh
```

The import-spec JSON must map every required source network to the dedicated test port group. Use a unique target VM name beginning `ANERP-TEST-`, plus explicitly named test/staging datastore, resource pool and inventory folder. The import script verifies the adjacent SHA-256 file, refuses an existing target VM, and requires the exact confirmation before power-on.

## 5. Post-boot checks required for the full ESXi gate

A successful workflow is only the export/import/boot/HTTP-health portion. The infrastructure and application operators must still capture and sign:

1. ESXi/vCenter version/build, host hardware, datastore, resource pool, target VM inventory, CPU/RAM/disk allocation, firmware/boot mode, disk controllers and NIC mapping.
2. Guest console boot, Docker/Compose service health, PostgreSQL readiness, Redis, application and scheduler health, migration status, logs and network isolation.
3. A synthetic company/branch login and access-isolation test.
4. A harmless test business setting/record, followed by a guest reboot and Docker restart; verify that setting/record and attachments persist.
5. An off-host encrypted whole-appliance backup and checksum, with the backup encryption identity held separately.
6. A restore into a second isolated disposable target, with migration state, attachment access and agreed sample ledger/stock balances verified.
7. Measured export/import/boot/backup/restore durations, actual recovery point/RPO, actual recovery time/RTO, defects, cleanup/rollback and operator/witness signatures.

Only after these checks and the signed evidence are retained may the real ESXi export/import/boot/recovery gate be marked PASS. A successful GitHub Actions run alone is not the full ESXi gate.

## Current status

**BLOCKED pending environment preparation and a real test window.** The workflow is committed as a guarded execution path, but no self-hosted runner, ESXi credentials, network-mapping secret, source VM, staging datastore, isolated network, or real hypervisor test was available to this run. No real ESXi operation has been claimed or performed.

The workflow and this document do not modify the existing mock CI job, the OVA/WEB `main` branches, Production or any customer VM.
