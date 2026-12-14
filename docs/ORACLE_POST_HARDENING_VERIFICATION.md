# Oracle post-hardening and network verification

Run `.github/workflows/oracle-post-hardening-verification.yml` manually from the `main` branch after the controlled hardening operation.

## Purpose

This is an independent, read-only acceptance check. It uses the existing `ORACLE_SSH_HOST`, `ORACLE_SSH_USER`, `ORACLE_SSH_PRIVATE_KEY` and `ORACLE_SSH_KNOWN_HOSTS` repository Actions secrets. The workflow requires the `rocky` administrator identity, verifies the pinned ECDSA host key, opens a fresh SSH session and uses the existing non-interactive administrator sudo permission only for inspection.

## Guest operating-system checks

Expected state:

- firewalld is active and the public zone remains active;
- SSH remains allowed in both runtime and permanent firewall configuration;
- HTTP and HTTPS services and explicit TCP ports 80/443 are absent from both runtime and permanent public-zone configuration;
- SSH public-key authentication remains enabled, password and keyboard-interactive authentication remain disabled, X11 forwarding is disabled, and TCP forwarding remains enabled;
- root SSH policy remains key-only (`without-password` or `prohibit-password`);
- rpcbind service and socket remain active and enabled;
- SELinux remains `Enforcing`;
- a fresh `rocky` SSH login and administrator sudo identity succeed.

## Listening socket inventory

The workflow first attempts `ss -H -lntu`, then independently reads `/proc/net/tcp`, `tcp6`, `udp` and `udp6`. This ensures the inventory still produces evidence when the `ss` utility is missing or returns no output. TCP entries are filtered to the LISTEN state; UDP rows represent locally bound endpoints. IPv4 and IPv6 entries are reported as protocol family, local port and kernel state. The workflow requires a TCP listener on port 22, consistent with the verified SSH access path.

A socket listing is evidence for review, not an automatic declaration that every listener is safe. Compare unexpected listeners with the approved service inventory and OCI ingress controls.

## OCI cloud ingress review — manual console evidence required

Guest firewalld rules do not show the OCI VCN security controls. The GitHub workflow intentionally does not claim to inspect OCI Security Lists or Network Security Groups because it has no OCI API credentials or OCI console session.

In the Oracle Cloud Console, inspect the VM's VNIC and record all attached Network Security Groups, the subnet, and every Security List associated with that subnet. Review ingress rules across **all** applicable NSGs and Security Lists, not just one list.

Expected staging ingress baseline:

| Protocol / port | Expected OCI ingress |
|---|---|
| TCP 22 | Allowed from `0.0.0.0/0`, preserving the explicitly requested worldwide SSH reachability |
| TCP 80 | No broad public ingress while no web service is hosted |
| TCP 443 | No broad public ingress while no web service is hosted |
| TCP 5432 (PostgreSQL) | No public ingress |
| TCP 6379 (Redis) | No public ingress |
| Other ports | Only documented, business-required source ranges and destinations |

Also inspect IPv6 ingress (`::/0`) and remove unintended public rules. Check whether duplicate or broader rules in another attached NSG or subnet Security List override the intended restriction. Do not change any OCI rule as part of this review; export or capture the rule details first and record the reviewer/date.

The SSH rule deliberately remains worldwide-accessible to match the requested access pattern. This is a larger attack surface than a source-IP allowlist; use key-only authentication and consider narrowing the source range when stable administrator egress addresses are available.

Record this manual evidence in the change log:

- VCN and subnet names/IDs;
- VM VNIC and attached NSG names/IDs;
- all subnet Security Lists;
- each ingress rule's protocol, port range, source CIDR and description;
- confirmation that no public PostgreSQL/Redis ports are allowed;
- reviewer and review timestamp.

Until this manual console review is completed, report `OCI_NETWORK_REVIEW=OPEN`.

## Safety boundary

The workflow does not install packages, edit files, change firewall rules, alter services, reboot the VM, change OCI networking, inspect secret values, or activate an ANERP release. It emits `HOST_MUTATIONS=NONE` on both success and assertion failure. It does not run migrations or start application/database services.

A successful guest verification proves only the checks listed above at the time of the run. It does not close the OCI console review, prove ESXi OVA export/import/boot, establish production readiness, or replace penetration-test and external statutory acceptance.
