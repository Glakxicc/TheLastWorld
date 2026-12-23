<?php
// Déconnexion du launcher : sa clé n'est plus valable.

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

allowMethods('POST');
revokeLauncherToken();
respond(200, ['success' => true]);
