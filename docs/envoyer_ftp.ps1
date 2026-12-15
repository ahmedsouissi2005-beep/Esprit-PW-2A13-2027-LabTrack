# docs/envoyer_ftp.ps1 - envoie le dossier deploy\htdocs sur l'hébergement InfinityFree par FTP,
# avec curl (déjà installé dans Windows 10 et 11) : aucun logiciel à télécharger.
#
# Utilisation (PowerShell, à la racine du projet) :
#   powershell -ExecutionPolicy Bypass -File docs\envoyer_ftp.ps1 -Utilisateur if0_12345678
# Le mot de passe FTP est demandé au clavier : il n'est ni affiché, ni écrit dans un fichier.
# Une seule connexion pour tous les fichiers ; un fichier déjà présent sur le serveur est remplacé.
# Envoyer seulement quelques fichiers (chemins relatifs à deploy\htdocs) :
#   ... -Fichiers config\ai.local.php,config\etsi.env
param(
    [Parameter(Mandatory = $true)][string]$Utilisateur,
    [string]$Dossier = '',   # par défaut : deploy\htdocs du projet
    [string]$Destination = 'ftp://ftpupload.net/htdocs',
    [string[]]$Fichiers = @(),   # vide : tout le dossier
    [switch]$Essai   # affiche ce qui serait envoyé, sans rien envoyer
)
$ErrorActionPreference = 'Stop'
if (-not $Dossier) { $Dossier = Join-Path (Split-Path -Parent $MyInvocation.MyCommand.Path) '..\deploy\htdocs' }

$Dossier = (Resolve-Path $Dossier).Path.TrimEnd('\')
$liste = Get-ChildItem -LiteralPath $Dossier -Recurse -File -Force   # -Force : aussi les fichiers .htaccess
# "-Fichiers a,b,c" arrive en une seule chaîne avec -File : on la découpe aux virgules
$Fichiers = @($Fichiers | ForEach-Object { $_ -split ',' } | ForEach-Object { $_.Trim() } | Where-Object { $_ })
if ($Fichiers.Count -gt 0) {
    $voulus = $Fichiers | ForEach-Object { (Join-Path $Dossier $_.Replace('/', '\')).ToLower() }
    $absents = $voulus | Where-Object { -not (Test-Path -LiteralPath $_) }
    if ($absents) { throw "Fichier introuvable : $($absents -join ', ')" }
    $liste = @($liste | Where-Object { $voulus -contains $_.FullName.ToLower() })
}
if (-not $liste) { throw "Aucun fichier dans $Dossier" }

$modele = Join-Path $Dossier 'config\database.local.php'
if ((Test-Path $modele) -and (Select-String -LiteralPath $modele -Pattern 'XXX' -Quiet)) {
    throw "Remplissez d'abord $modele avec les informations MySQL d'InfinityFree (il contient encore des XXX)."
}

# Dans le fichier de réglages de curl, \ et " s'écrivent \\ et \"
function Protect-Texte([string]$t) { $t.Replace('\', '\\').Replace('"', '\"') }

if ($Essai) {
    $motDePasse = '********'
} else {
    $secret = Read-Host -AsSecureString "Mot de passe FTP de $Utilisateur"
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret)
    try { $motDePasse = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}

$lignes = New-Object System.Collections.Generic.List[string]
$lignes.Add('user = "' + (Protect-Texte "${Utilisateur}:$motDePasse") + '"')
$lignes.Add('ftp-create-dirs')
$lignes.Add('silent')
$lignes.Add('show-error')
$lignes.Add('write-out = "%{response_code}  %{url}\n"')
foreach ($f in $liste) {
    $relatif = $f.FullName.Substring($Dossier.Length + 1).Replace('\', '/')
    $lignes.Add('upload-file = "' + (Protect-Texte ($f.FullName.Replace('\', '/'))) + '"')
    $lignes.Add('url = "' + (Protect-Texte "$Destination/$relatif") + '"')
}

if ($Essai) {
    $lignes | Select-Object -First 12
    Write-Host "... $($liste.Count) fichiers seraient envoyés vers $Destination"
    return
}

Write-Host "Envoi de $($liste.Count) fichiers vers $Destination ..."
# Réglages de curl dans un fichier temporaire du compte Windows (UTF-8 sans BOM), effacé juste après
$reglages = [IO.Path]::GetTempFileName()
try {
    [IO.File]::WriteAllText($reglages, ($lignes -join "`n"), (New-Object System.Text.UTF8Encoding $false))
    & "$env:SystemRoot\System32\curl.exe" --config $reglages
    $code = $LASTEXITCODE
} finally {
    Remove-Item -LiteralPath $reglages -Force -ErrorAction SilentlyContinue
    $motDePasse = $null; $lignes = $null
}

if ($code -eq 0) {
    Write-Host "Terminé : tous les fichiers sont en ligne." -ForegroundColor Green
} else {
    Write-Host "Échec (code curl $code). Vérifiez l'identifiant, le mot de passe et votre connexion, puis relancez." -ForegroundColor Red
    exit $code
}
