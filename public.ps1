param(
    [ValidateSet('status','preview','stop','named')]
    [string]$Action = 'status',
    [string]$Hostname,
    [ValidatePattern('^[0-9]{15,22}$')]
    [string]$DiscordId
)

$ErrorActionPreference = 'Stop'
$compose = @('compose','--project-name','arena-public','--env-file',"$PSScriptRoot/.env.public.example",'-f',"$PSScriptRoot/compose.public.yaml",'--profile','*')

function Invoke-ArenaCompose {
    & docker @compose @args
    if ($LASTEXITCODE) { throw 'Docker Compose failed.' }
}

function Get-ArenaPreview {
    $log = Invoke-ArenaCompose logs --no-color --tail 150 preview
    [regex]::Match(($log -join " "), 'https://[a-z0-9-]+\.trycloudflare\.com\b').Value
}

if ($Action -eq 'stop') {
    Invoke-ArenaCompose down --remove-orphans
    return
}

$running = @(Invoke-ArenaCompose ps --services --status running)
if ($Action -eq 'status') {
    Invoke-ArenaCompose ps
    if ($running -contains 'preview' -or $running -contains 'tunnel') {
        $address = Invoke-ArenaCompose exec -T web printenv PUBLIC_HOST
        Write-Output "https://$address"
    }
    return
}
if ($running -contains 'preview' -or $running -contains 'tunnel') {
    throw 'A tunnel is running. Use status or stop first.'
}

$previousHost = $env:PUBLIC_HOST
$previousSse = $env:ARENA_SSE
$previousId = $env:ARENA_DISCORD_ID
try {
    $env:ARENA_SSE = 'false'
    $env:PUBLIC_HOST = 'stage.arena.invalid'
    if ($Action -eq 'named') {
        if ($Hostname -notmatch '^(?:[a-z0-9][a-z0-9-]*\.)+[a-z]{2,}$' -or
            !(Test-Path -LiteralPath "$PSScriptRoot/.secrets/tunnel_token" -PathType Leaf)) {
            throw 'Set -Hostname and save the connector token in .secrets/tunnel_token.'
        }
        $env:ARENA_SSE = 'true'
        $env:PUBLIC_HOST = $Hostname.ToLowerInvariant()
    }
    if ($DiscordId) {
        $compose += @('-f', "$PSScriptRoot/compose.discord.yaml")
        $env:ARENA_DISCORD_ID = $DiscordId
        Invoke-ArenaCompose build discord-egress
    }
    Invoke-ArenaCompose build backend web
    if ($Action -eq 'preview') {
        Invoke-ArenaCompose up -d --force-recreate --no-deps preview
        for ($i = 0; $i -lt 30; $i++) {
            Start-Sleep 1
            $url = Get-ArenaPreview
            if ($url) { break }
        }
        if (!$url) { throw 'Cloudflare did not return a URL.' }
        $env:PUBLIC_HOST = ([uri]$url).Host
    }
    Invoke-ArenaCompose up -d --no-build --wait --wait-timeout 60 backend web
    if ($Action -eq 'named') { Invoke-ArenaCompose up -d --no-deps tunnel }
    Write-Output "https://$env:PUBLIC_HOST"
    if ($DiscordId) { Write-Output "Discord OAuth2 redirect: https://$env:PUBLIC_HOST/auth/discord/callback" }
} catch {
    Invoke-ArenaCompose down --remove-orphans
    throw
} finally {
    $env:PUBLIC_HOST = $previousHost
    $env:ARENA_SSE = $previousSse
    $env:ARENA_DISCORD_ID = $previousId
}
