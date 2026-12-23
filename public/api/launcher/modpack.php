<?php
// Fichiers du modpack que le launcher installe et garde à jour (dossier modpack/ du site).

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

allowMethods('GET');
$player = requireLauncherPlayer();
if (!$player['whitelisted']) {
    fail(403, "Vous n'êtes pas whitelisté.");
}

respond(200, ['files' => modpackFiles(), 'managedDirs' => MODPACK_MANAGED_DIRS]);
