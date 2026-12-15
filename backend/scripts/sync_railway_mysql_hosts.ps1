# Sync OS hosts so DB_HOST (MySQL auto-generated CN) resolves to the Railway TCP proxy IP.
# Requires elevation. Safe to re-run when the proxy IP changes.
param(
    [string]$ProxyHost = 'interchange.proxy.rlwy.net',
    [string]$CertCn = 'MySQL_Server_9.7.4_Auto_Generated_Server_Certificate'
)

$ip = [System.Net.Dns]::GetHostAddresses($ProxyHost) |
    Where-Object { $_.AddressFamily -eq 'InterNetwork' } |
    Select-Object -First 1 -ExpandProperty IPAddressToString

if (-not $ip) { throw "Unable to resolve $ProxyHost" }

$hostsPath = "$env:SystemRoot\System32\drivers\etc\hosts"
$lines = @(Get-Content -LiteralPath $hostsPath -ErrorAction SilentlyContinue)
$lines = $lines | Where-Object {
    $_ -notmatch 'campusconnect-railway-tls' -and
    $_ -notmatch [regex]::Escape($CertCn)
}
$lines += ''
$lines += "$ip $CertCn # campusconnect-railway-tls"
Set-Content -LiteralPath $hostsPath -Value ($lines -join "`r`n") -Encoding ascii
Write-Output "synced $CertCn -> $ip ($ProxyHost)"
