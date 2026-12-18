# Gera token de deploy Fly e mostra como colar no GitHub (secret FLY_API_TOKEN).
$ErrorActionPreference = "Stop"
$app = "webmail-segurojs"

fly auth whoami | Out-Null
$lines = fly tokens create deploy -a $app 2>&1
$token = ($lines | Where-Object { $_ -match "^FlyV1\s" }) | Select-Object -Last 1

if (-not $token) {
    Write-Host $lines
    Write-Host "Falha ao gerar token. Rode: fly tokens create deploy -a $app"
    exit 1
}

$token | Set-Clipboard
Write-Host "Token Fly (deploy) copiado para a area de transferencia."
Write-Host ""
Write-Host "No GitHub: https://github.com/ninafp2001/$app/settings/secrets/actions"
Write-Host "  New repository secret -> Name: FLY_API_TOKEN -> cole o token -> Add secret"
Write-Host ""
Write-Host "Com isso, cada push na branch main dispara .github/workflows/fly-deploy.yml"