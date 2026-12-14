# Oracle post-hardening verification

Run `.github/workflows/oracle-post-hardening-verification.yml` manually from the `main` branch after the controlled hardening operation.

## Purpose

This is an independent, read-only acceptance check. It uses the existing `ORACLE_SSH_HOST`, `ORACLE_SSH_USER`, `ORACLE_SSH_PRIVATE_KEY` and `ORACLE_SSH_KNOWN_HOSTS` repository Actions secrets. The workflow requires the `rocky` administrator identity, verifies the pinned ECDSA host key, opens a fresh SSH session and uses the existing non-interactive administrator sudo permission only for inspection.

## Expected state

- firewalld is active and the public zone remains active;
- SSH remains allowed in both runtime and permanent firewall configuration;
- HTTP and HTTPS are absent from both runtime and permanent public-zone service lists;
- SSH public-key authentication remains enabled, password and keyboard-interactive authentication remain disabled, X11 forwarding is disabled, and TCP forwarding remains enabled;
- root SSH policy remains key-only (`without-password` or `prohibit-password`);
- rpcbind service and socket remain active and enabled;
- SELinux remains `Enforcing`;
- listening socket protocols and local endpoints are recorded without dumping process arguments.

A failed assertion fails the workflow. Listening sockets are reported for review rather than automatically classified as safe or unsafe. This inventory is not a substitute for reviewing OCI Security Lists and Network Security Groups.

## Safety boundary

The workflow does not install packages, edit files, change firewall rules, alter services, reboot the VM, change OCI networking, inspect secret values, or activate an ANERP release. It emits `HOST_MUTATIONS=NONE` on both success and assertion failure. It does not run migrations or start application/database services.

A successful result proves only the checks listed above at the time of the run; it does not prove ESXi OVA export/import/boot, production readiness, penetration-test completion or external statutory acceptance.
