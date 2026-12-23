<?php
// Tout ce qu'affiche le launcher : joueur, accès au serveur, compte Minecraft, serveur.

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

allowMethods('GET');
$player = requireLauncherPlayer();
$launcher = config()['launcher'] ?? [];
$status = getSetting('server_status', 'open');

respond(200, [
    'player' => publicPlayer($player),
    'whitelisted' => (bool) $player['whitelisted'],
    'rank' => $player['whitelisted'] && $player['discord_id'] ? playerRank($player) : null,
    'server' => [
        'name' => 'TheLastWorld',
        'address' => config()['minecraft_address'] ?? '',
        'status' => $status,
        'label' => SERVER_STATUSES[$status] ?? $status,
    ],
    'game' => [
        'minecraft' => $launcher['minecraft_version'] ?? '1.12.2',
        'forge' => $launcher['forge_version'] ?? '14.23.5.2860',
        'ram' => (int) ($launcher['default_ram_gb'] ?? 4),
    ],
    'site' => siteUrl(),
]);
