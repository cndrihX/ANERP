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


## Listener bind-address audit

Run `.github/workflows/oracle-listener-exposure-audit.yml` manually to inspect actual local bind addresses and interface assignments without changing the host. It records:

- interface IPv4/IPv6 addresses and default routes;
- the `ss` listener view when the utility is installed;
- independently decoded IPv4 and IPv6 TCP LISTEN endpoints from `/proc/net/tcp` and `tcp6`;
- locally bound UDP endpoints from `/proc/net/udp` and `udp6`;
- a scope label distinguishing wildcard, loopback, link-local and private/internal addresses;
- explicit service labels for SSH (22), rpcbind (111), DHCP client (68), chronyd (323), HTTP (80), HTTPS (443), PostgreSQL (5432) and Redis (6379).

A wildcard IPv4 bind (`0.0.0.0`) or IPv6 bind (`::`) means the process listens on all addresses for that IP family; it does not by itself prove Internet reachability. A loopback bind is local to the host. Private/internal and link-local binds must be compared with interface assignment, routing and OCI ingress rules. IPv4/IPv6 listener evidence is not a substitute for OCI VCN security controls.

## OCI cloud ingress comparison

No OCI API credential or console session is connected to this repository workflow. Therefore OCI VNIC, NSG and Security List contents remain manual evidence; do not mark them reviewed based on the guest-OS results.

In Oracle Cloud Console, inspect the instance VNIC and record:
1. Every attached Network Security Group (NSG).
2. The VNIC subnet and every Security List associated with that subnet.
3. Ingress rules from every attached NSG and every subnet Security List, including both IPv4 and IPv6.
4. Source CIDR, protocol, destination port range, and whether a rule is stateful or stateless.

Compare with the current listener inventory. Preserve TCP/22 from `0.0.0.0/0` because worldwide SSH access was explicitly requested. Do not permit public ingress to TCP/111 or UDP/111; if rpcbind is bound to wildcard addresses, confirm the cloud rules do not expose it and investigate whether the NFS/RPC dependency can safely be removed later. Do not add public UDP/68 or UDP/323 rules merely because those sockets exist. Keep TCP/5432 and TCP/6379 private. Remove unintended `::/0` rules as well as broad IPv4 rules.

The expected public ingress baseline for this staging VM is:

| Protocol / port | OCI ingress expectation |
|---|---|
| TCP 22 | Allow from `0.0.0.0/0` as explicitly requested; consider a narrower source range when administrator egress IPs are stable |
| TCP/UDP 111 | No broad public ingress |
| UDP 68 and UDP 323 | No broad public ingress |
| TCP 80 and TCP 443 | No broad public ingress while no web service is hosted |
| TCP 5432 and TCP 6379 | No public ingress |
| IPv6 `::/0` | No unintended exposure; allow only explicitly approved services |

Capture VCN/subnet/VNIC names or IDs, all NSG and Security List names/IDs, the reviewed ingress rules, reviewer and timestamp. Do not change OCI rules during this evidence-gathering step. Until this console inspection is recorded, the overall cloud-network acceptance gate remains `OPEN`.
