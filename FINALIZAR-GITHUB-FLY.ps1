# Conecta este projeto ao GitHub (webmail-segurojs) e configura deploy automatico no Fly.
$ErrorActionPreference = "Stop"
$gh = "C:\Users\Usuario\Desktop\LigaX\tools\gh-cli\bin\gh.exe"
$repoDir = "C:\Users\Usuario\Desktop\webmail-segurojs"
$app = "webmail-segurojs"

Set-Location $repoDir

& $gh auth status 2>$null
if ($LASTEXITCODE -ne 0) {
    Write-Host "Faça login no GitHub (codigo no navegador)..."
    & $gh auth login -h github.com -p https --web -s repo,workflow
}

$remote = (& git remote get-url origin 2>$null)
if (-not $remote) {
    git remote add origin "https://github.com/ninafp2001/$app.git"
}

$repos = & $gh repo view "ninafp2001/$app" 2>$null
if ($LASTEXITCODE -ne 0) {
    & $gh repo create $app --public --description "Painel webmail unificado (webmail-segurojs)" --source $repoDir --remote origin --push
} else {
    git push -u origin main
}

Write-Host "Criando token de deploy Fly e secret FLY_API_TOKEN no GitHub..."
$token = (fly tokens create deploy -a $app 2>&1 | Select-Object -Last 1)
if ($token -match "^FlyV1 ") {
    $token | & $gh secret set FLY_API_TOKEN --repo "ninafp2001/$app"
    Write-Host "Secret FLY_API_TOKEN configurado."
} else {
    Write-Host "AVISO: gere o token manualmente: fly tokens create deploy -a $app"
    Write-Host "Depois: gh secret set FLY_API_TOKEN --repo ninafp2001/$app"
}

Write-Host "Pronto. Repo: https://github.com/ninafp2001/$app"
Write-Host "App Fly: https://$app.fly.dev/painel/"