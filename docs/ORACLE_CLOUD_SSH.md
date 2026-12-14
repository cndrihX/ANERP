# Oracle Cloud SSH preflight

This repository includes a manual, read-only GitHub Actions workflow at `.github/workflows/oracle-ssh-preflight.yml`. It proves that GitHub Actions can authenticate to the Oracle Cloud Linux instance, verifies the pinned SSH host key, and reports non-sensitive OS, architecture, CPU, RAM, root-disk and Docker diagnostics.

It does **not** install packages, change firewall rules, upload a private key to the server, deploy containers, or import an OVA.

## Required GitHub Actions repository secrets

Open **cndrihX/ANERP → Settings → Secrets and variables → Actions → New repository secret** and add:

| Secret name | Value |
|---|---|
| `ORACLE_SSH_HOST` | Oracle instance public IPv4 address (the current instance page showed `137.23.26.15`; verify it has not changed) |
| `ORACLE_SSH_USER` | `rocky` |
| `ORACLE_SSH_PRIVATE_KEY` | Entire contents of the private SSH key downloaded when the instance was created |
| `ORACLE_SSH_KNOWN_HOSTS` | Verified SSH host-key line(s) for this IP, as described below |

Never commit the private key, paste it into chat, or store it in a normal repository variable. The workflow writes it to a temporary file on the GitHub-hosted runner with mode 0600 and deletes it after the SSH check.

## Pin the Oracle SSH host key

A `known_hosts` entry is required; the workflow deliberately uses `StrictHostKeyChecking=yes` and does not trust a key discovered during the workflow run.

From a trusted terminal, collect the Ed25519 host key:

```bash
ssh-keyscan -t ed25519 -H 137.23.26.15 > oracle_known_hosts
ssh-keygen -lf oracle_known_hosts -E sha256
```

Before saving the file contents as `ORACLE_SSH_KNOWN_HOSTS`, verify the displayed SHA256 fingerprint against the instance's actual `/etc/ssh/ssh_host_ed25519_key.pub` fingerprint using a trusted OCI console/serial-console session or another already-authenticated administration path. `ssh-keyscan` by itself is not an authenticated verification method. If the instance public IP changes, repeat the pinning and update the secret.

## Run the check

1. Add all four repository secrets.
2. Open **Actions → Oracle Cloud SSH preflight**.
3. Select **Run workflow → main → Run workflow**.
4. Review the job log. It should show `SSH_CONNECTION=OK`, Rocky Linux, architecture, CPU/RAM, root filesystem and Docker status. No secret values are printed.

The workflow is manual-only; normal pushes and pull requests do not connect to the Oracle instance.

## OVA versus this Oracle Linux instance

The canonical ANERP OVA procedure is documented in [ESXi deployment](ESXI_DEPLOYMENT.md). `deploy/export-esxi-ova.sh` exports an already-installed, powered-off and validated VM from ESXi/vCenter using `govc`. `deploy/import-esxi-test-ova.sh` imports a checksum-verified OVA into a dedicated non-production ESXi/vCenter inventory, datastore and resource pool, then powers on an isolated test VM after explicit confirmation.

A Rocky Linux cloud VM is not an ESXi hypervisor and cannot directly import or boot that VMware OVA. The current Oracle instance is an E2.1.Micro with 1 OCPU and 1 GB RAM; the documented ANERP ESXi guest starting allocation is 16 vCPU, 48 GB RAM and a 1 TB thin-provisioned disk. This Oracle instance is therefore suitable only for a small connectivity/automation helper or lightweight experiments, not the full OVA runtime.

Do not run `deploy/bootstrap.sh` on this 1 GB instance as an OVA substitute. The supported OVA first-run process activates a real ANERP licence, obtains acceptance of current legal documents, starts the application/database services, runs migrations and creates the initial licensed company/admin. It is not a generic smoke-test script.

For a real OVA import test, use a powered-off, validated ANERP VM and an authorized operator workstation or self-hosted runner with network reachability to a **separate test ESXi/vCenter**. Follow the isolated datastore/resource-pool/port-group mapping and exact `IMPORT AND POWER ON ANERP-TEST-...` confirmation in [ESXi deployment](ESXI_DEPLOYMENT.md). Do not put ESXi credentials or licence secrets in source files or workflow logs.
