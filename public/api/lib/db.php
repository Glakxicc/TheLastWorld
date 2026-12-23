<?php
// Base de données : MySQL en production (IONOS), SQLite en local par défaut.

declare(strict_types=1);

const SCHEMA_VERSION = 7;

const SERVER_STATUSES = [
    'open' => '🟢 Ouvert',
    'closed' => '🔴 Fermé',
];

// Statuts d'une candidature
const APPLICATION_STATUSES = [
    'pending' => 'En attente',
    'accepted' => 'Acceptée',
    'refused' => 'Refusée',
];

// Une candidature traitée (acceptée ou refusée) est supprimée de la base après ce délai (RGPD,
// voir la page mentions légales). expires_at est fixé au moment de la décision.
const APPLICATION_RETENTION = '+6 months';

// Fréquence maximale de la purge (elle tourne pendant une requête, pas de tâche planifiée sur IONOS)
const PURGE_INTERVAL = 3600; // secondes
const PURGE_BATCH = 10; // candidatures supprimées par passage (limite de débit de Discord)

// Compte joueur sans aucune activité (site, launcher, serveur Minecraft) depuis ce délai : supprimé
// avec ses données (RGPD, voir la page mentions légales). Le joueur doit alors recandidater.
const PLAYER_INACTIVITY = '-1 year';
const PLAYER_PURGE_BATCH = 50;

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $config = config()['db'] ?? [];
    // IONOS affiche « MariaDB » : son pilote PHP s'appelle pourtant « mysql »
    $dsn = preg_replace('/^mariadb:/i', 'mysql:', trim($config['dsn'] ?? ''));
    if ($dsn === '') {
        if (!is_dir(DATA_DIR)) {
            mkdir(DATA_DIR, 0755, true);
        }
        $dsn = 'sqlite:' . DATA_DIR . '/site.sqlite';
    }

    $pdo = new PDO($dsn, $config['user'] ?? null, $config['password'] ?? null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    if (isSqlite($pdo)) {
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }

    migrate($pdo);
    purgeExpiredApplications($pdo);
    purgeInactivePlayers($pdo);
    return $pdo;
}

function isSqlite(PDO $pdo): bool
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

/** Crée les tables au premier appel (aucune commande à lancer sur IONOS). */
function migrate(PDO $pdo): void
{
    try {
        $version = (int) $pdo
            ->query("SELECT value FROM settings WHERE name = 'schema_version'")
            ->fetchColumn();
    } catch (PDOException) {
        $version = 0;
    }
    if ($version >= SCHEMA_VERSION) {
        return;
    }

    $sqlite = isSqlite($pdo);
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $engine = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        name VARCHAR(64) PRIMARY KEY,
        value TEXT
    )$engine");

    // Joueurs ayant accès au site. discord_id est rempli à la première connexion
    // quand le joueur a été accepté via le formulaire (on ne connaît que son pseudo).
    $pdo->exec("CREATE TABLE IF NOT EXISTS players (
        id $id,
        discord_id VARCHAR(32) NULL UNIQUE,
        discord_username VARCHAR(64) NOT NULL UNIQUE,
        display_name VARCHAR(64) NULL,
        avatar VARCHAR(128) NULL,
        first_name VARCHAR(64) NULL,
        last_name VARCHAR(64) NULL,
        character_age VARCHAR(8) NULL,
        born VARCHAR(128) NULL,
        experience TEXT NULL,
        story TEXT NULL,
        whitelisted SMALLINT NOT NULL DEFAULT 1,
        whitelisted_at VARCHAR(32) NULL,
        whitelisted_by VARCHAR(64) NULL,
        last_login_at VARCHAR(32) NULL,
        created_at VARCHAR(32) NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS applications (
        id $id,
        discord_username VARCHAR(64) NOT NULL,
        data TEXT NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        reviewed_by VARCHAR(64) NULL,
        reviewed_at VARCHAR(32) NULL,
        created_at VARCHAR(32) NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS posts (
        id $id,
        category VARCHAR(16) NOT NULL,
        title VARCHAR(256) NOT NULL,
        content TEXT NOT NULL,
        author VARCHAR(64) NOT NULL,
        created_at VARCHAR(32) NOT NULL
    )$engine");

    // v2 : annonces destinées à un seul joueur, message Discord des candidatures
    if ($version < 2) {
        addColumn($pdo, 'posts', 'target_player_id INTEGER NULL');
        addColumn($pdo, 'applications', 'discord_message_id VARCHAR(32) NULL');
    }

    // v3 : compte Minecraft du joueur, skin du personnage, statistiques envoyées par le serveur
    if ($version < 3) {
        addColumn($pdo, 'players', 'mc_username VARCHAR(16) NULL');
        addColumn($pdo, 'players', 'mc_uuid VARCHAR(36) NULL');
        addColumn($pdo, 'players', 'skin_url VARCHAR(256) NULL');
        $pdo->exec("CREATE TABLE IF NOT EXISTS player_stats (
            mc_uuid VARCHAR(36) PRIMARY KEY,
            mc_username VARCHAR(16) NOT NULL,
            playtime_seconds INTEGER NOT NULL DEFAULT 0,
            deaths INTEGER NOT NULL DEFAULT 0,
            mob_kills INTEGER NOT NULL DEFAULT 0,
            player_kills INTEGER NOT NULL DEFAULT 0,
            last_seen VARCHAR(32) NULL,
            online SMALLINT NOT NULL DEFAULT 0,
            updated_at VARCHAR(32) NOT NULL
        )$engine");
    }

    // v4 : compte Minecraft lié avec un code donné par le serveur (preuve que le joueur en est le propriétaire)
    if ($version < 4) {
        addColumn($pdo, 'players', 'mc_linked_at VARCHAR(32) NULL');
        $pdo->exec("CREATE TABLE IF NOT EXISTS mc_link_codes (
            code VARCHAR(8) PRIMARY KEY,
            mc_uuid VARCHAR(36) NOT NULL,
            mc_username VARCHAR(16) NOT NULL,
            expires_at VARCHAR(32) NOT NULL,
            created_at VARCHAR(32) NOT NULL
        )$engine");
        // Les pseudos saisis à la main n'ont jamais été vérifiés : chacun doit lier son compte
        $pdo->exec('UPDATE players SET mc_username = NULL, mc_uuid = NULL WHERE mc_linked_at IS NULL');
    }

    // v5 : connexion du launcher (codes à usage unique, puis clé gardée par le launcher)
    if ($version < 5) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS launcher_codes (
            code_hash VARCHAR(64) PRIMARY KEY,
            player_id INTEGER NOT NULL,
            challenge VARCHAR(64) NOT NULL,
            expires_at VARCHAR(32) NOT NULL
        )$engine");
        $pdo->exec("CREATE TABLE IF NOT EXISTS launcher_tokens (
            token_hash VARCHAR(64) PRIMARY KEY,
            player_id INTEGER NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            last_used_at VARCHAR(32) NOT NULL
        )$engine");
    }

    // v6 : dernier inventaire connu des joueurs, envoyé par le plugin (consultable par le staff)
    if ($version < 6) {
        $data = $sqlite ? 'TEXT' : 'MEDIUMTEXT';
        $pdo->exec("CREATE TABLE IF NOT EXISTS player_inventories (
            mc_uuid VARCHAR(36) PRIMARY KEY,
            data $data NOT NULL,
            updated_at VARCHAR(32) NOT NULL
        )$engine");
    }

    // v7 : date de suppression des candidatures traitées (conservation limitée à 6 mois)
    if ($version < 7) {
        addColumn($pdo, 'applications', 'expires_at VARCHAR(32) NULL');
        // Candidatures déjà traitées : 6 mois à partir de la décision (ou de l'envoi si la date manque)
        $reviewed = $pdo->query(
            "SELECT id, reviewed_at, created_at FROM applications WHERE status <> 'pending' AND expires_at IS NULL",
        )->fetchAll();
        $update = $pdo->prepare('UPDATE applications SET expires_at = ? WHERE id = ?');
        foreach ($reviewed as $row) {
            $update->execute([applicationExpiry($row['reviewed_at'] ?: $row['created_at']), $row['id']]);
        }
    }

    setSetting('schema_version', (string) SCHEMA_VERSION, $pdo);
    if (getSetting('server_status', null, $pdo) === null) {
        setSetting('server_status', 'open', $pdo);
    }
}

/** Date de suppression d'une candidature traitée à la date $reviewedAt (format de now()). */
function applicationExpiry(string $reviewedAt): string
{
    return (new DateTimeImmutable($reviewedAt))
        ->setTimezone(new DateTimeZone('UTC'))
        ->modify(APPLICATION_RETENTION)
        ->format('c');
}

/**
 * Supprime les candidatures acceptées ou refusées dont la durée de conservation est dépassée :
 * la ligne dans la base et l'embed posté par le bot dans le salon du staff.
 * Lancée au plus une fois par heure, PURGE_BATCH candidatures à la fois ; une erreur ne bloque
 * jamais la requête en cours. Les candidatures en attente ne sont pas concernées.
 * Ignorée quand SKIP_PURGE est défini (interactions Discord, qui doivent répondre en moins de 3 s).
 */
function purgeExpiredApplications(PDO $pdo): void
{
    if (defined('SKIP_PURGE')) {
        return;
    }
    try {
        $last = (int) getSetting('applications_purged_at', '0', $pdo);
        if (time() - $last < PURGE_INTERVAL) {
            return;
        }
        setSetting('applications_purged_at', (string) time(), $pdo);

        $statement = $pdo->prepare(
            "SELECT id, discord_message_id FROM applications
             WHERE status IN ('accepted', 'refused') AND expires_at IS NOT NULL AND expires_at < ?
             ORDER BY expires_at LIMIT " . PURGE_BATCH,
        );
        $statement->execute([now()]);
        $delete = $pdo->prepare('DELETE FROM applications WHERE id = ?');

        foreach ($statement->fetchAll() as $application) {
            // Si Discord ne répond pas, la candidature est gardée et retentée à la purge suivante
            if (!deleteApplicationMessage($application['discord_message_id'] ?? null)) {
                continue;
            }
            $delete->execute([$application['id']]);
        }
    } catch (Throwable $err) {
        error_log('db.php : purge des candidatures impossible : ' . $err->getMessage());
    }
}

/**
 * Supprime les comptes joueurs inactifs depuis PLAYER_INACTIVITY, et les statistiques des comptes
 * Minecraft jamais liés qui ne sont plus venus sur le serveur depuis ce délai.
 * Activité = la plus récente de : connexion au site, utilisation du launcher, dernière connexion au
 * serveur Minecraft, ajout à la whitelist, création du compte.
 * Comme la purge des candidatures : au plus une fois par heure, jamais bloquante, ignorée avec SKIP_PURGE.
 */
function purgeInactivePlayers(PDO $pdo): void
{
    if (defined('SKIP_PURGE')) {
        return;
    }
    try {
        $last = (int) getSetting('players_purged_at', '0', $pdo);
        if (time() - $last < PURGE_INTERVAL) {
            return;
        }
        setSetting('players_purged_at', (string) time(), $pdo);
        $limit = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify(PLAYER_INACTIVITY)->format('c');

        $players = $pdo->query(
            'SELECT players.id, players.mc_uuid, players.last_login_at, players.whitelisted_at, players.created_at,
                    stats.last_seen, (SELECT MAX(last_used_at) FROM launcher_tokens WHERE player_id = players.id) AS launcher_used_at
             FROM players LEFT JOIN player_stats stats ON stats.mc_uuid = players.mc_uuid',
        )->fetchAll();

        $deleted = 0;
        foreach ($players as $player) {
            // Dates au format ISO 8601 UTC : la comparaison de chaînes suit l'ordre chronologique
            $lastActivity = max(array_map('strval', array_filter([
                $player['last_login_at'], $player['whitelisted_at'], $player['created_at'],
                $player['last_seen'], $player['launcher_used_at'],
            ])) ?: ['']);
            if ($lastActivity === '' || $lastActivity >= $limit) {
                continue;
            }
            deletePlayerData($pdo, (int) $player['id'], $player['mc_uuid']);
            if (++$deleted >= PLAYER_PURGE_BATCH) {
                break;
            }
        }

        // Comptes Minecraft vus sur le serveur mais jamais liés à un joueur du site
        $orphans = $pdo->prepare(
            'SELECT mc_uuid FROM player_stats
             WHERE mc_uuid NOT IN (SELECT mc_uuid FROM players WHERE mc_uuid IS NOT NULL)
               AND COALESCE(last_seen, updated_at) < ?',
        );
        $orphans->execute([$limit]);
        foreach ($orphans->fetchAll(PDO::FETCH_COLUMN) as $uuid) {
            $pdo->prepare('DELETE FROM player_inventories WHERE mc_uuid = ?')->execute([$uuid]);
            $pdo->prepare('DELETE FROM player_stats WHERE mc_uuid = ?')->execute([$uuid]);
        }
    } catch (Throwable $err) {
        error_log('db.php : purge des comptes inactifs impossible : ' . $err->getMessage());
    }
}

/** Supprime un joueur et tout ce qui lui est rattaché. */
function deletePlayerData(PDO $pdo, int $playerId, ?string $mcUuid): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM launcher_tokens WHERE player_id = ?')->execute([$playerId]);
        $pdo->prepare('DELETE FROM launcher_codes WHERE player_id = ?')->execute([$playerId]);
        // Annonces personnelles adressées à ce joueur
        $pdo->prepare('DELETE FROM posts WHERE target_player_id = ?')->execute([$playerId]);
        $pdo->prepare('DELETE FROM settings WHERE name = ?')->execute(["link_attempts_$playerId"]);
        if ($mcUuid !== null && $mcUuid !== '') {
            $pdo->prepare('DELETE FROM player_inventories WHERE mc_uuid = ?')->execute([$mcUuid]);
            $pdo->prepare('DELETE FROM player_stats WHERE mc_uuid = ?')->execute([$mcUuid]);
            $pdo->prepare('DELETE FROM mc_link_codes WHERE mc_uuid = ?')->execute([$mcUuid]);
        }
        $pdo->prepare('DELETE FROM players WHERE id = ?')->execute([$playerId]);
        $pdo->commit();
    } catch (Throwable $err) {
        $pdo->rollBack();
        throw $err;
    }
}

/**
 * Supprime l'embed d'une candidature dans le salon du staff.
 * Retourne true quand il n'y a plus rien à supprimer (supprimé, déjà absent, ou envoyé sans
 * le bot : les messages du webhook n'ont pas d'identifiant connu).
 */
function deleteApplicationMessage(?string $messageId): bool
{
    $discord = config()['discord'] ?? [];
    if (empty($messageId) || empty($discord['bot_token']) || empty($discord['forms_channel_id'])) {
        return true;
    }

    [$status] = discordBot('DELETE', "/channels/{$discord['forms_channel_id']}/messages/$messageId");
    // 204 : supprimé ; 404 : déjà supprimé à la main
    if (($status >= 200 && $status < 300) || $status === 404) {
        return true;
    }
    error_log("db.php : embed de candidature $messageId non supprimé (Discord a répondu $status)");
    return false;
}

/** Ignore l'erreur si la colonne existe déjà (deux visiteurs en même temps). */
function addColumn(PDO $pdo, string $table, string $definition): void
{
    try {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $definition");
    } catch (PDOException $err) {
        if (!preg_match('/duplicate column/i', $err->getMessage())) {
            throw $err;
        }
    }
}

function getSetting(string $name, ?string $default = null, ?PDO $pdo = null): ?string
{
    $statement = ($pdo ?? db())->prepare('SELECT value FROM settings WHERE name = ?');
    $statement->execute([$name]);
    $value = $statement->fetchColumn();
    return $value === false ? $default : (string) $value;
}

function setSetting(string $name, string $value, ?PDO $pdo = null): void
{
    $pdo ??= db();
    $exists = $pdo->prepare('SELECT 1 FROM settings WHERE name = ?');
    $exists->execute([$name]);
    $sql = $exists->fetchColumn()
        ? 'UPDATE settings SET value = ? WHERE name = ?'
        : 'INSERT INTO settings (value, name) VALUES (?, ?)';
    $pdo->prepare($sql)->execute([$value, $name]);
}

// --- Joueurs ---

function findPlayerById(int $id): ?array
{
    $statement = db()->prepare('SELECT * FROM players WHERE id = ?');
    $statement->execute([$id]);
    return $statement->fetch() ?: null;
}

/** Retrouve un joueur par ID Discord, sinon par pseudo (joueur pas encore connecté). */
function findPlayerByDiscord(?string $discordId, string $username): ?array
{
    if ($discordId !== null) {
        $statement = db()->prepare('SELECT * FROM players WHERE discord_id = ?');
        $statement->execute([$discordId]);
        if ($player = $statement->fetch()) {
            return $player;
        }
    }

    // Avec un ID connu, on ne rattache qu'une fiche encore jamais connectée
    $statement = db()->prepare(
        $discordId === null
            ? 'SELECT * FROM players WHERE discord_username = ?'
            : 'SELECT * FROM players WHERE discord_username = ? AND discord_id IS NULL',
    );
    $statement->execute([normalizeUsername($username)]);
    return $statement->fetch() ?: null;
}

/** Ajoute (ou réactive) un joueur dans la whitelist. Retourne son id. */
function whitelistPlayer(?string $discordId, string $username, string $staff, array $character = []): int
{
    $username = normalizeUsername($username);
    $player = findPlayerByDiscord($discordId, $username);

    if ($player === null) {
        db()->prepare(
            'INSERT INTO players (discord_id, discord_username, whitelisted, whitelisted_at, whitelisted_by, created_at)
             VALUES (?, ?, 1, ?, ?, ?)',
        )->execute([$discordId, $username, now(), $staff, now()]);
        $playerId = (int) db()->lastInsertId();
    } else {
        $playerId = (int) $player['id'];
        db()->prepare(
            'UPDATE players SET discord_id = COALESCE(discord_id, ?), whitelisted = 1, whitelisted_at = ?, whitelisted_by = ?
             WHERE id = ?',
        )->execute([$discordId, now(), $staff, $playerId]);
    }

    if ($character) {
        updateCharacter($playerId, $character, onlyIfEmpty: true);
    }
    return $playerId;
}

function unwhitelistPlayer(?string $discordId, string $username): bool
{
    $player = findPlayerByDiscord($discordId, $username);
    if ($player === null || !$player['whitelisted']) {
        return false;
    }
    db()->prepare('UPDATE players SET whitelisted = 0 WHERE id = ?')->execute([$player['id']]);
    return true;
}

function updateCharacter(int $playerId, array $character, bool $onlyIfEmpty = false): void
{
    if ($onlyIfEmpty) {
        $player = findPlayerById($playerId);
        if ($player && ($player['first_name'] ?? '') !== '') {
            return;
        }
    }
    db()->prepare(
        'UPDATE players SET first_name = ?, last_name = ?, character_age = ?, born = ?, experience = ?, story = ?
         WHERE id = ?',
    )->execute([
        $character['first_name'] ?? null,
        $character['last_name'] ?? null,
        $character['age_character'] ?? null,
        $character['rp_born'] ?? null,
        $character['rp_experience'] ?? null,
        $character['rp_story'] ?? null,
        $playerId,
    ]);
}

/** Joueurs whitelistés, avec leurs statistiques Minecraft quand le plugin en a envoyé. */
function whitelistedPlayers(): array
{
    return db()->query(
        'SELECT players.*, stats.playtime_seconds, stats.deaths, stats.mob_kills, stats.player_kills,
                stats.last_seen AS mc_last_seen, stats.online AS mc_online, stats.updated_at AS stats_updated_at,
                inventory.updated_at AS inventory_updated_at
         FROM players LEFT JOIN player_stats stats ON stats.mc_uuid = players.mc_uuid
         LEFT JOIN player_inventories inventory ON inventory.mc_uuid = players.mc_uuid
         WHERE players.whitelisted = 1 ORDER BY players.discord_username',
    )->fetchAll();
}

/** Statistiques de tous les joueurs vus sur le serveur, avec le compte du site lié s'il existe. */
function serverStats(): array
{
    return db()->query(
        'SELECT stats.*, players.id AS player_id, players.discord_username, players.display_name,
                players.first_name, players.last_name, players.whitelisted
         FROM player_stats stats LEFT JOIN players ON players.mc_uuid = stats.mc_uuid
         ORDER BY stats.online DESC, stats.playtime_seconds DESC',
    )->fetchAll();
}

/** Fiche personnage, avec les mêmes clés que le formulaire. */
function characterSheet(array $player): array
{
    return [
        'first_name' => $player['first_name'] ?? '',
        'last_name' => $player['last_name'] ?? '',
        'age_character' => $player['character_age'] ?? '',
        'rp_born' => $player['born'] ?? '',
        'rp_experience' => $player['experience'] ?? '',
        'rp_story' => $player['story'] ?? '',
    ];
}

/** Données d'un joueur renvoyées au navigateur. */
function publicPlayer(array $player): array
{
    $avatar = $player['avatar'] && $player['discord_id']
        ? "https://cdn.discordapp.com/avatars/{$player['discord_id']}/{$player['avatar']}.png?size=128"
        : null;

    $stats = null;
    if (!empty($player['mc_uuid'])) {
        $statement = db()->prepare('SELECT * FROM player_stats WHERE mc_uuid = ?');
        $statement->execute([$player['mc_uuid']]);
        $stats = $statement->fetch() ?: null;
    }

    return [
        'username' => $player['discord_username'],
        'displayName' => $player['display_name'] ?: $player['discord_username'],
        'avatarUrl' => $avatar,
        'whitelistedAt' => $player['whitelisted_at'],
        'character' => characterSheet($player),
        'minecraft' => [
            'username' => $player['mc_username'] ?? '',
            'uuid' => $player['mc_uuid'] ?? '',
            'linkedAt' => $player['mc_linked_at'] ?? null,
            'skinUrl' => $player['skin_url'] ?? '',
        ],
        'stats' => $stats ? [
            'playtimeSeconds' => (int) $stats['playtime_seconds'],
            'deaths' => (int) $stats['deaths'],
            'mobKills' => (int) $stats['mob_kills'],
            'playerKills' => (int) $stats['player_kills'],
            'lastSeen' => $stats['last_seen'],
            'online' => (bool) $stats['online'],
            'updatedAt' => $stats['updated_at'],
        ] : null,
    ];
}
