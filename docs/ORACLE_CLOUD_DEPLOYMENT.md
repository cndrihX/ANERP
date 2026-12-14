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


## Read-only staged-release verification

Workflow: `.github/workflows/oracle-release-verification.yml`  
Trigger: manual **workflow_dispatch** only. The default release ID is `a710548c7f63`; supply another installed 12-character release ID to inspect a different staged release.

The workflow connects using the existing `ANERP_DEPLOY_*` secrets and pinned SSH host key. It validates the selected release's manifest repository and full 40-character commit SHA, confirms the release directory name matches the commit, checks release-directory ownership, and inspects the `current` and `previous` pointers. Before the first activation, absent pointers are reported as `NOT_CONFIGURED`, not treated as errors. Existing pointers must resolve to complete directories inside `/opt/anerp/releases`.

It also prints a read-only memory/disk snapshot and inspects matching systemd service entries and Docker containers where the deployment account has permission. An inspection marked unavailable is not evidence that no service/container exists; it means that portion of the audit could not be confirmed.

This workflow does not activate a release, create or change symlinks, start/stop/restart services, invoke sudo, run migrations, alter files, or change firewall/network settings. A successful run verifies the staged release and the portions of host state it could read; it does not constitute application runtime, OVA boot, or production acceptance testing.


## Administrator-only read-only Docker audit

Workflow: `.github/workflows/oracle-admin-docker-audit.yml`  
Trigger: manual **workflow_dispatch** only.

This audit uses the existing administrator SSH identity configured in the four `ORACLE_SSH_*` Actions secrets. It requires the SSH account name to be `rocky`, verifies the pinned host key, and runs only a non-interactive `sudo -n docker ps -a` metadata query. It reports total/running/stopped container counts and prints metadata only for container names or image references matching ANERP and common database/cache services.

The workflow does **not** grant `anerp-deploy` sudo access, change sudoers or group membership, or alter SSH configuration. It does not inspect container environments, logs, mounts or filesystem contents, and it does not start, stop, create, remove or restart containers. A blocked sudo command fails the audit safely; it does not try to repair permissions or fall back to the deployment account. A successful audit is evidence of Docker metadata visibility at the time of the run, not a complete host security audit.


## Final read-only Oracle staging inventory and hardening review

Workflow: `.github/workflows/oracle-final-staging-review.yml`  
Trigger: manual **workflow_dispatch** only. Uses the existing administrator SSH secrets and requires the SSH account name `rocky`.

The workflow inventories container IDs, names, images, state, network mode, attached network names, restart policy and configured host-port bindings. It does not read container environment variables, labels, logs, mounts, writable layers or application data. It lists Docker network names/drivers/scopes, active firewalld zones and rules, listening sockets, SELinux mode, selected global `sshd -T` settings, and host resource snapshots.

The workflow uses non-interactive administrator sudo only for read-only inspection commands. It does not start, stop, restart, create or delete containers; install packages; modify users, groups, sudoers or SSH settings; change firewall rules; or start application/database services. Container port bindings indicate configured host publishing, not proof that a stopped container is currently reachable.

**Scope limitation:** this workflow reports the VM's local firewalld state and listeners. OCI security lists and network security groups are configured outside the guest and must be reviewed separately in the OCI Console. Global `sshd -T` output does not evaluate every possible user/host-specific `Match` block. This review is a staging inventory, not a penetration test, OVA boot/recovery drill, or production acceptance test.


## Controlled Oracle host hardening

Workflow: `.github/workflows/oracle-controlled-hardening.yml`  
Trigger: manual **workflow_dispatch** only. The default operation is `audit`, which is read-only and checks RPC/NFS dependencies, firewalld runtime/permanent rules, effective SSH settings and the `rocky` administrator's authorized-key access. The RPC/NFS section reports unit states and systemd properties, forward/reverse dependency graphs, unit definitions, active NFS mounts, NFS entries in `/etc/fstab`, exports, relevant configuration references and the current-boot `rpc-statd-notify` journal. An active `nfs-client.target` alone is not proof of a mounted NFS filesystem or a live rpcbind consumer; review the complete evidence before changing the guard or applying the already-approved rpcbind-only operation.

The `apply` operation requires the exact confirmation string `APPLY_ORACLE_HARDENING` and at least one explicit change selection. Every setting defaults to `keep`:

- `rpcbind=disable`: refuses when NFS mounts are active or configured in `/etc/fstab`, exports are configured in `/etc/exports`, `nfs-server.service` or `rpc-statd.service` is active, or `rpc-statd-notify.service` is not a successfully completed one-shot. The generic `nfs-client.target` and a completed `sm-notify` one-shot are not treated as active rpcbind consumers by themselves; actual mounts, server exports and the NFS locking daemon remain blockers.
- `web_services=remove`: removes HTTP and HTTPS from the public firewalld zone at runtime and permanently, only after verifying that SSH remains allowed.
- `x11_forwarding=disable`, `tcp_forwarding=disable`, and `root_login=disable`: write a managed SSH drop-in only after confirming that the `rocky` key-based administrator access and password-authentication-off baseline are intact. TCP forwarding can affect SSH tunnels; root-login disabling affects direct root SSH access.

Before applying changes, the workflow saves the SSH configuration, rpcbind service/socket enablement and activity state, and HTTP/HTTPS runtime/permanent firewall-rule state under `/var/backups/anerp-hardening/<backup-id>`. It arms a systemd rollback timer for three minutes. After applying, a separate fresh SSH connection verifies `rocky` access and the requested effective SSH settings. Only after that check succeeds does the workflow cancel the timer; the backup remains available.

If the fresh SSH check fails or the workflow is interrupted before timer cancellation, the timer runs the saved rollback script. A manual `restore` operation is also available and requires `confirm_restore=RESTORE_ORACLE_BACKUP` plus the exact backup ID. All operations use the existing administrator SSH secrets; `anerp-deploy` receives no new privileges.

**Important:** this workflow does not change OCI Security Lists or Network Security Groups. It does not install packages, start application/database services, activate a release, or run migrations. Use `audit` first, review the actual dependency and access output, and select only changes known to be safe for the workload.
