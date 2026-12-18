# Abre o GitHub Desktop e tenta registrar esta pasta (nao clone de novo).
$repo = "C:\Users\Usuario\Desktop\webmail-segurojs"
$gd = @(
    "$env:LOCALAPPDATA\GitHubDesktop\GitHubDesktop.exe"
    (Get-ChildItem "$env:LOCALAPPDATA\GitHubDesktop\app-*\GitHubDesktop.exe" -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending | Select-Object -First 1 -ExpandProperty FullName)
) | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1

if (-not $gd) {
    Write-Host "GitHub Desktop nao encontrado."
    exit 1
}

# Algumas versoes aceitam --add-repository
Start-Process -FilePath $gd -ArgumentList @("--add-repository=$repo")

Write-Host @"

Se nao abrir sozinho no Desktop:
  1. GitHub Desktop -> File -> Add local repository
  2. Pasta: $repo
  3. (Nao use Clone — o codigo ja esta nesta pasta.)

Depois: Publish branch / Push origin para subir no GitHub.

"@