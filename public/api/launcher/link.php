<?php
// Liaison du compte Minecraft depuis le launcher, avec le code affiché par le serveur.

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

allowMethods('POST');
$player = requireLauncherPlayer();
$playerId = (int) $player['id'];
if (!$player['whitelisted']) {
    fail(403, "Vous n'êtes pas whitelisté.");
}

// Même limite d'essais que sur le site (compteur commun)
requireLinkAttemptsLeft($playerId);

$body = readJsonBody();
try {
    linkMinecraftAccount($player, (string) ($body['code'] ?? ''));
} catch (InvalidArgumentException $err) {
    recordLinkFailure($playerId);
    fail(400, $err->getMessage());
}

clearLinkAttempts($playerId);
respond(200, ['success' => true, 'player' => publicPlayer(findPlayerById($playerId))]);
