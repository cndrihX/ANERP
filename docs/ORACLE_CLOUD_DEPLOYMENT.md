# Oracle Cloud deployment-account preflight

This manual GitHub Actions workflow verifies the dedicated, non-sudo `anerp-deploy` SSH account and its ability to write to `/opt/anerp/releases`:

- Workflow: `.github/workflows/oracle-deploy-preflight.yml`
- Trigger: manual `workflow_dispatch` only.
- SSH: RSA deployment identity, pinned ECDSA host key, `BatchMode` and strict host-key checking.
- Remote checks: expected account name, release-directory existence and write access, temporary-file create/delete, and non-sensitive memory/disk diagnostics.
- It does not upload application source, change the active release, run Docker, install packages, invoke sudo, or alter application services.

## Required repository Actions secrets

Add these four repository secrets in **Settings → Secrets and variables → Actions**:

| Secret | Value |
|---|---|
| `ANERP_DEPLOY_HOST` | Current Oracle VM public IP or DNS name; verify it in OCI before use. |
| `ANERP_DEPLOY_USER` | `anerp-deploy` |
| `ANERP_DEPLOY_PRIVATE_KEY` | Entire contents of the dedicated RSA private key generated for GitHub Actions. Never commit it or paste it into chat. |
| `ANERP_DEPLOY_KNOWN_HOSTS` | The independently verified ECDSA host-key line for the deployment host. |

The deployment private key is distinct from the administrator key used by the read-only Oracle SSH preflight. Keep all existing `ORACLE_SSH_*` secrets unchanged.

A host-key line obtained only from `ssh-keyscan` is not independently authenticated. Verify its SHA256 fingerprint from the already-authenticated Rocky Linux administration session before saving it. If the public IP or host key changes, verify and update the pin rather than disabling strict checking.

## Run the preflight

1. Save all four `ANERP_DEPLOY_*` repository secrets.
2. Open **Actions → Oracle deployment account preflight**.
3. Select **Run workflow** on `main`.
4. A passing run must report `DEPLOY_USER=anerp-deploy` and `RELEASE_DIRECTORY_WRITABLE=YES`.

The workflow intentionally stops at connectivity and permissions verification. The Oracle VM has approximately 1 GiB RAM and is not sized to run the full ANERP application/database stack. Do not use it as an ESXi host or run the OVA bootstrap on it. A later artifact-delivery workflow must remain lightweight and must not activate application services until a separately reviewed deployment design and resource plan exist.

## Manual release delivery and pointer control

Workflow: `.github/workflows/oracle-release-delivery.yml`  
Trigger: **Actions → Oracle release delivery and control → Run workflow** on `main`.

Choose one operation:

| Operation | Required input | Effect |
|---|---|---|
| `deliver` | `ref`: branch, tag or commit (defaults to `main`) | Creates a source-only Git archive for the selected commit, adds `manifest.json`, transfers it over pinned SSH, verifies SHA-256 on the VM, and installs it as `/opt/anerp/releases/<12-character-commit>`. |
| `activate` | `release_id`: the 12-character commit ID printed by delivery | Atomically changes `/opt/anerp/current` to point to the already-installed release. The former current release is retained as `/opt/anerp/previous`. |
| `rollback` | none | Swaps the current and previous release pointers. A previous release must already exist. |

Delivery is immutable: an existing release directory is never overwritten. Re-delivering the same commit fails safely. The archive is created with `git archive`, so untracked runner files, Git credentials, `.git`, and ignored local `.env` files are not included. The workflow records the full commit SHA in the manifest and reports the archive checksum.

Activation and rollback change symlinks only. They do **not** run Docker Compose, install dependencies, execute migrations, alter `.env`, start or stop services, or expose the application. The Oracle VM is a constrained release-staging target, not an ANERP cloud runtime. In particular, do not run `deploy/bootstrap.sh` or `docker compose up` on this 764 MiB VM.

The first activation has no rollback target; rollback becomes available after a later activation has recorded a previous release. Keep application-service deployment and any production activation on the customer's supported ESXi OVA path, with separate acceptance and recovery evidence.
