
# ==========================================
# NEXORA - GITHUB RECONNECTION
# Windows PowerShell
# Repository: angelesge11/NEXORA-Community
# Branch: main
# ==========================================

$ErrorActionPreference = "Stop"

$RepoPath = "C:\Users\Johny\Downloads\nexora\NEXORA-Community"
$RemoteUrl = "https://github.com/angelesge11/NEXORA-Community.git"
$Branch = "main"

Write-Host "`n====================================" -ForegroundColor Cyan
Write-Host "   NEXORA GITHUB RECONNECTION" -ForegroundColor Cyan
Write-Host "====================================`n" -ForegroundColor Cyan

# 1. Navigate to repository
if (!(Test-Path $RepoPath)) {
    throw "Nexora repository folder not found: $RepoPath"
}

Set-Location $RepoPath

# 2. Verify Git repository
Write-Host "[1/9] Checking repository..." -ForegroundColor Yellow

if (!(Test-Path ".git")) {
    throw "No .git folder found. Check your repository directory."
}

$Root = (git rev-parse --show-toplevel).Trim()

if ($LASTEXITCODE -ne 0 -or $Root -ne (Get-Location).Path.Replace("\","/")) {
    throw "Incorrect Git repository root. Expected $RepoPath but found $Root"
}

Write-Host "[OK] Correct repository detected." -ForegroundColor Green

# 3. Configure Git identity if missing
Write-Host "`n[2/9] Checking Git identity..." -ForegroundColor Yellow

if (!(git config user.name)) {
    $GitName = Read-Host "Enter your Git name"
    git config user.name $GitName
}

if (!(git config user.email)) {
    $GitEmail = Read-Host "Enter your Git email"
    git config user.email $GitEmail
}

Write-Host "[OK] Git identity configured." -ForegroundColor Green

# 4. Check working tree
Write-Host "`n[3/9] Checking local changes..." -ForegroundColor Yellow

git status --short

if (git status --porcelain) {
    throw "Uncommitted changes detected. Back up or commit them before synchronization."
}

Write-Host "[OK] Working tree is clean." -ForegroundColor Green

# 5. Verify local history
Write-Host "`n[4/9] Checking local commits..." -ForegroundColor Yellow

git rev-parse --verify HEAD | Out-Null

if ($LASTEXITCODE -ne 0) {
    throw "No local commits found. Stop and inspect the repository."
}

# 6. Configure remote
Write-Host "`n[5/9] Configuring GitHub remote..." -ForegroundColor Yellow

$ExistingRemote = git remote

if ($ExistingRemote -contains "origin") {
    git remote set-url origin $RemoteUrl
}
else {
    git remote add origin $RemoteUrl
}

if ($LASTEXITCODE -ne 0) {
    throw "Could not configure origin."
}

git remote -v

# 7. Set main branch
Write-Host "`n[6/9] Setting main branch..." -ForegroundColor Yellow

git branch -M $Branch

if ($LASTEXITCODE -ne 0) {
    throw "Could not rename branch."
}

# 8. Fetch remote changes
Write-Host "`n[7/9] Fetching GitHub..." -ForegroundColor Yellow

git fetch origin

if ($LASTEXITCODE -ne 0) {
    throw "GitHub fetch failed. Check authentication and repository access."
}

git show-ref --verify --quiet "refs/remotes/origin/$Branch"

if ($LASTEXITCODE -ne 0) {
    throw "Remote main branch not found."
}

Write-Host "[OK] Remote branch found." -ForegroundColor Green

# 9. Synchronize histories
Write-Host "`n[8/9] Synchronizing branches..." -ForegroundColor Yellow

$MergeBase = git merge-base HEAD "origin/$Branch" 2>$null

if ($LASTEXITCODE -eq 0 -and $MergeBase) {
    git merge --no-edit "origin/$Branch"
}
else {
    Write-Host "[WARNING] No common history detected." -ForegroundColor Yellow
    git merge --no-edit --allow-unrelated-histories "origin/$Branch"
}

if ($LASTEXITCODE -ne 0) {
    Write-Host "`n[STOP] Merge requires attention." -ForegroundColor Red
    Write-Host "Resolve conflicts manually before continuing."
    throw "Synchronization stopped."
}

# 10. Push synchronized branch
Write-Host "`n[9/9] Pushing to GitHub..." -ForegroundColor Yellow

git push -u origin $Branch

if ($LASTEXITCODE -ne 0) {
    throw "Push failed. Check the GitHub error above."
}

Write-Host "`n====================================" -ForegroundColor Green
Write-Host "   GITHUB RECONNECTION COMPLETE" -ForegroundColor Green
Write-Host "====================================" -ForegroundColor Green

git remote -v
git branch -vv
git status
git log -1 --oneline