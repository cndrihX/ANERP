<?php

namespace App\Http\Controllers;

use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CompanyHostConfigurationController extends Controller
{
    public function download(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'crud.company.system-settings.read');
        CompanyAuthorizer::requireCompanyWideAccess($request);
        CompanyAuthorizer::requirePermission($request, 'system.network.configure');
        $company = $request->attributes->get('activeCompany');

        $raw = DB::table('company_system_settings')->where('company_id', $company->id)->value('settings');
        $settings = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $network = $settings['network'] ?? [];
        $clock = $settings['clock'] ?? [];

        $interface = trim((string) ($network['interface'] ?? ''));
        $ip = trim((string) ($network['ip_address'] ?? ''));
        $cidr = (int) ($network['cidr'] ?? 0);
        $gateway = trim((string) ($network['gateway'] ?? ''));
        $dns = array_values(array_filter([
            trim((string) ($network['dns_primary'] ?? '')),
            trim((string) ($network['dns_secondary'] ?? '')),
        ], static fn (string $value): bool => $value !== ''));
        $hostname = trim((string) ($network['hostname'] ?? ''));
        $timezone = (string) ($clock['timezone'] ?? $company->timezone ?? 'Pacific/Port_Moresby');

        abort_unless(preg_match('/^[A-Za-z0-9_.:-]{1,15}$/', $interface) === 1, 422,
            'Save a valid Linux interface name (for example ens160) before downloading this script.');
        abort_unless(filter_var($ip, FILTER_VALIDATE_IP) !== false, 422, 'Save a valid static IP address first.');
        $maxPrefix = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 32 : 128;
        abort_unless($cidr >= 1 && $cidr <= $maxPrefix, 422, 'The CIDR prefix is invalid for this address.');
        abort_unless(filter_var($gateway, FILTER_VALIDATE_IP) !== false, 422, 'Save a valid default gateway first.');
        abort_unless($dns !== [], 422, 'Save at least one DNS server first.');
        foreach ($dns as $server) {
            abort_unless(filter_var($server, FILTER_VALIDATE_IP) !== false, 422, 'DNS entries must be valid IP addresses.');
        }
        abort_unless(in_array($timezone, timezone_identifiers_list(), true), 422, 'The saved timezone is invalid.');
        if ($hostname !== '') {
            abort_unless(preg_match('/^(?=.{1,253}$)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?))*$/', $hostname) === 1,
                422, 'The saved hostname is invalid.');
        }

        $address = json_encode($ip . '/' . $cidr, JSON_THROW_ON_ERROR);
        $gatewayYaml = json_encode($gateway, JSON_THROW_ON_ERROR);
        $dnsYaml = json_encode($dns, JSON_THROW_ON_ERROR);
        $interfaceYaml = json_encode($interface, JSON_THROW_ON_ERROR);
        $yaml = "network:\n"
            . "  version: 2\n"
            . "  renderer: networkd\n"
            . "  ethernets:\n"
            . "    {$interfaceYaml}:\n"
            . "      dhcp4: false\n"
            . "      dhcp6: false\n"
            . "      addresses: [{$address}]\n"
            . "      routes:\n"
            . "        - to: default\n"
            . "          via: {$gatewayYaml}\n"
            . "      nameservers:\n"
            . "        addresses: {$dnsYaml}\n";

        $ntpEnabled = (bool) ($clock['ntp_enabled'] ?? true);
        $ntpServers = $clock['ntp_servers'] ?? ['pool.ntp.org', 'time.cloudflare.com'];
        if (!is_array($ntpServers)) $ntpServers = [];
        $ntpLines = [];
        if ($ntpEnabled) {
            foreach ($ntpServers as $server) {
                $server = trim((string) $server);
                if ($server === '') continue;
                $isIp = filter_var($server, FILTER_VALIDATE_IP) !== false;
                $validHost = preg_match('/^(?=.{1,253}$)(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?))*$/', $server) === 1;
                abort_unless($isIp || $validHost, 422, 'The saved NTP server list contains an invalid host.');
                $ntpLines[] = ($isIp ? 'server ' : 'pool ') . $server . ' iburst';
            }
        }
        $chrony = implode("\n", $ntpLines);
        $hostnameCommand = $hostname === '' ? ':' : 'hostnamectl set-hostname ' . escapeshellarg($hostname);

        $template = <<<'BASH'
#!/usr/bin/env bash
set -Eeuo pipefail

# ANERP guest configuration only. This does not change ESXi/vCenter networking.
# Run from the VM console with sudo; keep the console open during netplan try.
if [[ "$(id -u)" -ne 0 ]]; then echo "Run this script with sudo." >&2; exit 1; fi
command -v netplan >/dev/null 2>&1 || { echo "Netplan is required on this Ubuntu guest." >&2; exit 1; }
ip link show dev __INTERFACE__ >/dev/null 2>&1 || { echo "The configured interface does not exist." >&2; exit 1; }

BACKUP_DIR="/root/anerp-netplan-backup-$(date +%Y%m%d-%H%M%S)"
CONFIG_FILE="/etc/netplan/99-anerp-managed.yaml"
mkdir -m 0700 -p "$BACKUP_DIR"
cp -a /etc/netplan "$BACKUP_DIR/netplan"
restore_network() {
  rm -f "$CONFIG_FILE"
  cp -a "$BACKUP_DIR/netplan/." /etc/netplan/
  netplan generate || true
  netplan apply || true
}

ORIGINAL_HOSTNAME="$(hostnamectl --static 2>/dev/null || hostname)"
ORIGINAL_TIMEZONE="$(timedatectl show -p Timezone --value 2>/dev/null || true)"
CHRONY_CONFIG_FILE="/etc/chrony/sources.d/anerp.sources"
CHRONY_CONFIG_WAS_PRESENT=0
CHRONY_SERVICE_WAS_ACTIVE=0
if [[ -f "$CHRONY_CONFIG_FILE" ]]; then
  cp -a "$CHRONY_CONFIG_FILE" "$BACKUP_DIR/anerp.sources"
  CHRONY_CONFIG_WAS_PRESENT=1
fi
if systemctl is-active --quiet chrony.service; then CHRONY_SERVICE_WAS_ACTIVE=1; fi

# Keep a full guest-configuration rollback armed until every setting is applied.
ROLLBACK_REQUIRED=1
rollback_all() {
  set +e
  restore_network
  if [[ -n "$ORIGINAL_HOSTNAME" ]]; then hostnamectl set-hostname "$ORIGINAL_HOSTNAME" >/dev/null 2>&1; fi
  if [[ -n "$ORIGINAL_TIMEZONE" ]]; then timedatectl set-timezone "$ORIGINAL_TIMEZONE" >/dev/null 2>&1; fi
  if [[ "$CHRONY_CONFIG_WAS_PRESENT" == "1" ]]; then
    install -D -m 0644 "$BACKUP_DIR/anerp.sources" "$CHRONY_CONFIG_FILE"
  else
    rm -f "$CHRONY_CONFIG_FILE"
  fi
  if [[ "$CHRONY_SERVICE_WAS_ACTIVE" == "1" ]]; then
    systemctl enable --now chrony.service >/dev/null 2>&1
  else
    systemctl disable --now chrony.service >/dev/null 2>&1
  fi
  set -e
}
on_error() {
  local status="$?"
  trap - ERR
  if [[ "$ROLLBACK_REQUIRED" == "1" ]]; then
    echo "A guest setting failed; restoring network, hostname, timezone and chrony configuration." >&2
    rollback_all
  fi
  exit "$status"
}
trap on_error ERR
trap 'if [[ "$ROLLBACK_REQUIRED" == "1" ]]; then rollback_all; fi; exit 130' INT TERM

cat > "$CONFIG_FILE" <<'ANERP_NETPLAN_EOF'
__NETPLAN_YAML__ANERP_NETPLAN_EOF
chmod 0600 "$CONFIG_FILE"

if ! netplan generate; then
  echo "Netplan validation failed; restoring the original guest configuration." >&2
  rollback_all
  exit 1
fi

echo "Applying the guest network with a 120-second confirmation window."
echo "Use the VM console to confirm the new IP, DNS and default route."
if ! netplan try --timeout 120; then
  echo "The change was not confirmed; restoring the original guest configuration." >&2
  rollback_all
  exit 1
fi

__HOSTNAME_COMMAND__
timedatectl set-timezone __TIMEZONE__

if [[ -n "__CHRONY_CONFIG__" ]]; then
  if ! command -v chronyc >/dev/null 2>&1; then
    apt-get update
    DEBIAN_FRONTEND=noninteractive apt-get install -y chrony
  fi
  install -d -m 0755 /etc/chrony/sources.d
  cat > /etc/chrony/sources.d/anerp.sources <<'ANERP_CHRONY_EOF'
__CHRONY_CONFIG__
ANERP_CHRONY_EOF
  systemctl enable --now chrony.service
  chronyc reload sources || true
fi

ROLLBACK_REQUIRED=0
trap - ERR INT TERM

echo "ANERP guest settings applied. Netplan and host-configuration backup: $BACKUP_DIR"
echo "Verify address, routes, DNS, hostname and chronyc tracking before closing the maintenance window."
BASH;

        $script = str_replace(
            ['__INTERFACE__', '__NETPLAN_YAML__', '__HOSTNAME_COMMAND__', '__TIMEZONE__', '__CHRONY_CONFIG__'],
            [$interface, $yaml, $hostnameCommand, escapeshellarg($timezone), $chrony],
            $template
        );

        DB::table('audit_events')->insert([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'event' => 'GUEST NETWORK CONFIGURATION SCRIPT DOWNLOADED',
            'auditable_type' => 'system_operations',
            'auditable_id' => null,
            'before_data' => null,
            'after_data' => json_encode([
                'interface' => $interface,
                'ip_address' => $ip . '/' . $cidr,
                'gateway' => $gateway,
                'dns_count' => count($dns),
                'timezone' => $timezone,
                'ntp_server_count' => count($ntpLines),
            ], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return response($script, 200, [
            'Content-Type' => 'application/x-sh',
            'Content-Disposition' => 'attachment; filename="anerp-guest-network-config.sh"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
