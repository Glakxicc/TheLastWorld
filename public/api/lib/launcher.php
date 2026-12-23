<?php
// Launcher TheLastWorld : connexion Discord depuis le launcher et liste des fichiers du modpack.
//
// Connexion : le launcher ouvre le navigateur sur launcher/login.php avec le port d'un petit serveur
// local (127.0.0.1) et un « challenge » (empreinte d'un secret qu'il garde). Après la connexion Discord,
// le site renvoie le navigateur vers ce serveur local avec un code à usage unique ; le launcher échange
// ce code + son secret contre une clé (launcher/token.php), envoyée ensuite à chaque appel.

declare(strict_types=1);

const LAUNCHER_CODE_LIFETIME = 120;
// Clé du launcher inutilisée depuis ce délai : expirée et supprimée (le joueur se reconnecte avec Discord)
const LAUNCHER_TOKEN_IDLE_DAYS = 180;
const MODPACK_DIR = __DIR__ . '/../../modpack';
// Dossiers du modpack dont le launcher supprime les fichiers en trop (anciens mods)
const MODPACK_MANAGED_DIRS = ['mods'];

/** Demande de connexion venant du launcher, gardée en session pendant le passage par Discord. */
function startLauncherLogin(int $port, string $state, string $challenge): void
{
    if ($port < 1024 || $port > 65535 || !preg_match('/^[A-Za-z0-9_-]{16,128}$/', $state)
        || !preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge)) {
        fail(400, 'Demande de connexion du launcher invalide.');
    }
    startSession();
    $_SESSION['launcher_login'] = ['port' => $port, 'state' => $state, 'challenge' => $challenge];
}

/** Demande en cours (retirée de la session), ou null pour une connexion normale au site. */
function takeLauncherLogin(): ?array
{
    startSession();
    $request = $_SESSION['launcher_login'] ?? null;
    unset($_SESSION['launcher_login']);
    return is_array($request) ? $request : null;
}

/** Renvoie le navigateur vers le launcher (serveur local), avec un code ou une erreur. */
function returnToLauncher(array $request, array $params): void
{
    redirect("http://127.0.0.1:{$request['port']}/callback?" . http_build_query($params + ['state' => $request['state']]));
}

function createLauncherCode(array $request, int $playerId): string
{
    db()->prepare('DELETE FROM launcher_codes WHERE expires_at < ?')->execute([now()]);
    $code = bin2hex(random_bytes(24));
    db()->prepare('INSERT INTO launcher_codes (code_hash, player_id, challenge, expires_at) VALUES (?, ?, ?, ?)')
        ->execute([hash('sha256', $code), $playerId, $request['challenge'], gmdate('c', time() + LAUNCHER_CODE_LIFETIME)]);
    return $code;
}

/** Échange un code contre une clé du launcher (le secret doit correspondre au challenge, comme PKCE). */
function exchangeLauncherCode(string $code, string $verifier): ?string
{
    $statement = db()->prepare('SELECT * FROM launcher_codes WHERE code_hash = ? AND expires_at >= ?');
    $statement->execute([hash('sha256', $code), now()]);
    $row = $statement->fetch();
    db()->prepare('DELETE FROM launcher_codes WHERE code_hash = ?')->execute([hash('sha256', $code)]);

    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    if (!$row || !hash_equals($row['challenge'], $challenge)) {
        return null;
    }

    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO launcher_tokens (token_hash, player_id, created_at, last_used_at) VALUES (?, ?, ?, ?)')
        ->execute([hash('sha256', $token), $row['player_id'], now(), now()]);
    return $token;
}

/** Joueur du launcher (en-tête « X-TLW-Launcher » ou « Authorization: Bearer … »), ou erreur 401. */
function requireLauncherPlayer(): array
{
    $token = $_SERVER['HTTP_X_TLW_LAUNCHER']
        ?? preg_replace('/^Bearer\s+/i', '', $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $idleLimit = gmdate('c', time() - LAUNCHER_TOKEN_IDLE_DAYS * 86400);
    db()->prepare('DELETE FROM launcher_tokens WHERE last_used_at < ?')->execute([$idleLimit]);
    $statement = db()->prepare('SELECT player_id FROM launcher_tokens WHERE token_hash = ?');
    $statement->execute([hash('sha256', (string) $token)]);
    $playerId = $statement->fetchColumn();
    $player = $playerId === false ? null : findPlayerById((int) $playerId);
    if ($player === null) {
        fail(401, 'Session du launcher expirée : reconnectez-vous avec Discord.');
    }

    db()->prepare('UPDATE launcher_tokens SET last_used_at = ? WHERE token_hash = ?')
        ->execute([now(), hash('sha256', (string) $token)]);
    return $player;
}

function revokeLauncherToken(): void
{
    $token = $_SERVER['HTTP_X_TLW_LAUNCHER'] ?? '';
    db()->prepare('DELETE FROM launcher_tokens WHERE token_hash = ?')->execute([hash('sha256', (string) $token)]);
}

/**
 * Fichiers du modpack (dossier modpack/ du site, même organisation que le dossier du jeu).
 * Les empreintes SHA-1 sont gardées en cache tant que le fichier ne change pas.
 */
function modpackFiles(): array
{
    if (!is_dir(MODPACK_DIR)) {
        return [];
    }

    $cacheFile = DATA_DIR . '/modpack-cache.json';
    $cache = is_file($cacheFile) ? (json_decode((string) file_get_contents($cacheFile), true) ?: []) : [];
    $fresh = [];
    $files = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(MODPACK_DIR, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen(MODPACK_DIR) + 1));
        // Fichiers du site (.htaccess, LISEZMOI…) : seulement ceux rangés dans un dossier
        if (!$file->isFile() || !str_contains($path, '/') || str_starts_with(basename($path), '.')) {
            continue;
        }

        $key = $path . '|' . $file->getSize() . '|' . $file->getMTime();
        $sha1 = $cache[$key] ?? sha1_file($file->getPathname());
        $fresh[$key] = $sha1;
        $files[] = [
            'path' => $path,
            'size' => $file->getSize(),
            'sha1' => $sha1,
            'url' => siteUrl() . '/modpack/' . implode('/', array_map('rawurlencode', explode('/', $path))),
        ];
    }

    if ($fresh != $cache) {
        file_put_contents($cacheFile, json_encode($fresh), LOCK_EX);
    }
    usort($files, fn ($a, $b) => strcmp($a['path'], $b['path']));
    return $files;
}
