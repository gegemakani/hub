# ══════════════════════════════════════════════════════════════════════════════
# DGTT Hub — Installation de l'autorité de certification interne sur Windows
# (postes d'agents, borne d'accueil)
# ══════════════════════════════════════════════════════════════════════════════
#
# Usage, dans PowerShell lancé « en tant qu'administrateur » :
#   powershell -ExecutionPolicy Bypass -File installer-autorite-windows.ps1 -Fichier .\ca.crt
#
# Effet : ajoute ca.crt au magasin « Autorités de certification racines de
# confiance » de l'ordinateur → Edge, Chrome, et Firefox (qui lit ce magasin
# via la stratégie ImportEnterpriseRoots, activée ici).
#
# Retrait : ... -File installer-autorite-windows.ps1 -Retirer
# ══════════════════════════════════════════════════════════════════════════════
param(
    [string]$Fichier,
    [switch]$Retirer
)
$ErrorActionPreference = 'Stop'
$Sujet = 'DGTT Hub - Autorite de certification interne'

$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $admin) { Write-Host 'X  Relancez PowerShell « en tant qu''administrateur ».' -ForegroundColor Red; exit 1 }

if ($Retirer) {
    Get-ChildItem Cert:\LocalMachine\Root | Where-Object { $_.Subject -like "*$Sujet*" } | Remove-Item
    Write-Host 'OK Autorité DGTT Hub retirée.' -ForegroundColor Green
    exit 0
}

if (-not $Fichier -or -not (Test-Path $Fichier)) { Write-Host 'X  Fichier introuvable. Exemple : -Fichier .\ca.crt' -ForegroundColor Red; exit 1 }
if ((Get-Content $Fichier -Raw) -match 'PRIVATE KEY') { Write-Host 'X  Ce fichier contient une CLÉ PRIVÉE. N''installez que ca.crt.' -ForegroundColor Red; exit 1 }

$cert = New-Object System.Security.Cryptography.X509Certificates.X509Certificate2((Resolve-Path $Fichier).Path)
$estAutorite = $cert.Extensions | Where-Object { $_ -is [System.Security.Cryptography.X509Certificates.X509BasicConstraintsExtension] -and $_.CertificateAuthority }
if (-not $estAutorite) { Write-Host 'X  Ce n''est pas un certificat d''autorité.' -ForegroundColor Red; exit 1 }

$sha256 = [BitConverter]::ToString([Security.Cryptography.SHA256]::Create().ComputeHash($cert.RawData)) -replace '-', ':'
Write-Host "==> Autorité : $($cert.Subject)"
Write-Host "    Empreinte SHA-256 : $sha256"
Write-Host '    (comparez-la à celle communiquée par l''administrateur)'

Import-Certificate -FilePath $Fichier -CertStoreLocation Cert:\LocalMachine\Root | Out-Null
Write-Host 'OK Magasin « Autorités de certification racines de confiance » mis à jour (Edge, Chrome).' -ForegroundColor Green

# Firefox : lecture du magasin Windows
$cle = 'HKLM:\SOFTWARE\Policies\Mozilla\Firefox\Certificates'
New-Item -Path $cle -Force | Out-Null
New-ItemProperty -Path $cle -Name 'ImportEnterpriseRoots' -Value 1 -PropertyType DWord -Force | Out-Null
Write-Host 'OK Firefox : stratégie ImportEnterpriseRoots activée.' -ForegroundColor Green

Write-Host ''
Write-Host 'Terminé. Fermez puis rouvrez complètement le navigateur, puis ouvrez https://<serveur>/ : aucune alerte ne doit apparaître.'
