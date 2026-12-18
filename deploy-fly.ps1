# Deploy local -> Fly.io (app webmail-segurojs)
$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

fly auth whoami | Out-Null
fly deploy --remote-only -a webmail-segurojs

Write-Host ""
Write-Host "App: https://webmail-segurojs.fly.dev/painel/"