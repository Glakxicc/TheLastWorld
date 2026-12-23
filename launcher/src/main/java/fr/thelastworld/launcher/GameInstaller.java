package fr.thelastworld.launcher;

import com.google.gson.Gson;
import com.google.gson.GsonBuilder;
import com.google.gson.JsonArray;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;

import java.io.BufferedReader;
import java.io.DataOutputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.StandardCopyOption;
import java.security.MessageDigest;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.HashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;
import java.util.TimeZone;
import java.util.concurrent.TimeUnit;

/**
 * Prépare le jeu pour le launcher Minecraft officiel (qui gère la connexion Microsoft) :
 * modpack à jour dans un dossier dédié, Forge installé, profil « TheLastWorld » et serveur dans la liste.
 */
final class GameInstaller {

    static final String PROFILE_ID = "thelastworld";
    private static final String PROFILE_NAME = "TheLastWorld";

    /** Avancement affiché par l'interface ; fraction entre 0 et 1, ou négative si inconnue. */
    interface Progress {
        void update(String message, double fraction);
    }

    private final Progress progress;

    GameInstaller(Progress progress) {
        this.progress = progress;
    }

    // --- Dossiers ---

    /** Dossier du launcher Minecraft officiel. */
    static File minecraftDir() {
        String os = System.getProperty("os.name", "").toLowerCase(Locale.ROOT);
        String home = System.getProperty("user.home");
        if (os.contains("win")) {
            String appData = System.getenv("APPDATA");
            return new File(appData != null ? appData : home, ".minecraft");
        }
        if (os.contains("mac")) {
            return new File(home, "Library/Application Support/minecraft");
        }
        return new File(home, ".minecraft");
    }

    /** Dossier du jeu TheLastWorld : mods, configs et sauvegardes séparés du Minecraft habituel du joueur. */
    static File gameDir() {
        return new File(minecraftDir(), PROFILE_ID);
    }

    // --- Modpack ---

    void syncModpack(Site site) throws IOException {
        progress.update("Vérification du modpack…", -1);
        JsonObject manifest = site.get("launcher/modpack.php");
        File root = gameDir();
        root.mkdirs();
        String rootPath = root.getCanonicalPath() + File.separator;

        List<JsonObject> toDownload = new ArrayList<>();
        Set<String> expected = new HashSet<>();
        long totalBytes = 0;
        JsonArray files = manifest.getAsJsonArray("files");
        int checked = 0;
        for (JsonElement element : files) {
            JsonObject file = element.getAsJsonObject();
            File target = new File(root, file.get("path").getAsString());
            // Un chemin du manifeste ne doit jamais sortir du dossier du jeu
            if (!target.getCanonicalPath().startsWith(rootPath)) {
                throw new IOException("Chemin refusé dans le modpack : " + file.get("path").getAsString());
            }
            expected.add(target.getCanonicalPath());
            progress.update("Vérification du modpack… (" + (++checked) + "/" + files.size() + ")", (double) checked / Math.max(1, files.size()));
            if (!target.isFile() || target.length() != file.get("size").getAsLong() || !file.get("sha1").getAsString().equals(sha1(target))) {
                toDownload.add(file);
                totalBytes += file.get("size").getAsLong();
            }
        }

        // Anciens fichiers des dossiers gérés (mods retirés du modpack, mods ajoutés à la main)
        for (JsonElement dir : manifest.getAsJsonArray("managedDirs")) {
            for (File file : listFiles(new File(root, dir.getAsString()))) {
                if (!expected.contains(file.getCanonicalPath())) {
                    Log.info("Suppression de " + file + " (absent du modpack)");
                    if (!file.delete()) {
                        throw new IOException("Impossible de supprimer " + file.getName() + " : fermez Minecraft et réessayez.");
                    }
                }
            }
        }

        long done = 0;
        int index = 0;
        for (JsonObject file : toDownload) {
            index++;
            String path = file.get("path").getAsString();
            String label = "Téléchargement " + index + "/" + toDownload.size() + " : " + new File(path).getName();
            File target = new File(root, path);
            download(file.get("url").getAsString(), target, file.get("sha1").getAsString(), label, done, totalBytes);
            done += file.get("size").getAsLong();
        }
        Log.info("Modpack à jour : " + files.size() + " fichiers, " + toDownload.size() + " téléchargés.");
    }

    private void download(String url, File target, String sha1, String label, long doneBefore, long total) throws IOException {
        target.getParentFile().mkdirs();
        File temp = new File(target.getParentFile(), target.getName() + ".part");
        HttpURLConnection connection = (HttpURLConnection) new URL(url).openConnection();
        connection.setConnectTimeout(10000);
        connection.setReadTimeout(30000);
        connection.setRequestProperty("User-Agent", Site.USER_AGENT);
        try {
            if (connection.getResponseCode() != 200) {
                throw new IOException("Téléchargement impossible (" + connection.getResponseCode() + ") : " + target.getName());
            }
            MessageDigest digest = MessageDigest.getInstance("SHA-1");
            try (InputStream in = connection.getInputStream(); OutputStream out = new FileOutputStream(temp)) {
                byte[] buffer = new byte[65536];
                long read = 0;
                int count;
                while ((count = in.read(buffer)) != -1) {
                    out.write(buffer, 0, count);
                    digest.update(buffer, 0, count);
                    read += count;
                    if (total > 0) {
                        progress.update(label, (double) (doneBefore + read) / total);
                    }
                }
            }
            if (sha1 != null && !sha1.equals(hex(digest.digest()))) {
                throw new IOException("Fichier corrompu pendant le téléchargement : " + target.getName() + ". Réessayez.");
            }
            Files.move(temp.toPath(), target.toPath(), StandardCopyOption.REPLACE_EXISTING);
        } catch (java.security.NoSuchAlgorithmException error) {
            throw new IOException(error);
        } finally {
            connection.disconnect();
            temp.delete();
        }
    }

    // --- Forge ---

    /** Identifiant de la version Forge dans le launcher officiel, ex. 1.12.2-forge-14.23.5.2860. */
    static String forgeVersionId(String minecraft, String forge) {
        return minecraft + "-forge-" + forge;
    }

    void ensureForge(String minecraft, String forge) throws IOException, InterruptedException {
        String versionId = forgeVersionId(minecraft, forge);
        File versionJson = new File(minecraftDir(), "versions/" + versionId + "/" + versionId + ".json");
        if (versionJson.isFile()) {
            return;
        }
        if (!new File(minecraftDir(), "launcher_profiles.json").isFile()) {
            throw new IOException("Le launcher Minecraft officiel n'est pas installé (ou n'a jamais été ouvert). "
                + "Installez-le depuis minecraft.net, ouvrez-le une fois en vous connectant avec votre compte Microsoft, puis réessayez.");
        }

        String full = minecraft + "-" + forge;
        File installer = new File(Settings.DIR, "forge-" + full + "-installer.jar");
        if (!installer.isFile()) {
            download("https://maven.minecraftforge.net/net/minecraftforge/forge/" + full + "/forge-" + full + "-installer.jar",
                installer, null, "Téléchargement de Forge " + forge + "…", 0, 0);
        }

        // Installation sans fenêtre, puis avec l'installateur Forge si cette version ne le permet pas
        // Certaines versions de l'installateur ignorent l'option et s'ouvrent directement
        progress.update("Installation de Forge " + forge + "… Si une fenêtre Forge s'ouvre : « Install client » puis OK.", -1);
        int exit = runJava(installer, "--installClient", minecraftDir().getAbsolutePath());
        if (exit == 0 && versionJson.isFile()) {
            return;
        }
        Log.info("Installation automatique de Forge impossible (code " + exit + ") : ouverture de l'installateur.");
        progress.update("Dans la fenêtre Forge : choisissez « Install client » puis OK.", -1);
        runJava(installer);
        if (!versionJson.isFile()) {
            throw new IOException("Forge n'a pas été installé. Relancez « Jouer » et validez l'installateur Forge (Install client).");
        }
    }

    private static int runJava(File jar, String... args) throws IOException, InterruptedException {
        String javaHome = System.getProperty("java.home");
        boolean windows = System.getProperty("os.name", "").toLowerCase(Locale.ROOT).contains("win");
        List<String> command = new ArrayList<>();
        command.add(new File(javaHome, "bin/" + (windows ? "java.exe" : "java")).getAbsolutePath());
        command.add("-jar");
        command.add(jar.getAbsolutePath());
        for (String arg : args) {
            command.add(arg);
        }
        Process process = new ProcessBuilder(command).directory(Settings.DIR).redirectErrorStream(true).start();
        try (BufferedReader reader = new BufferedReader(new InputStreamReader(process.getInputStream(), StandardCharsets.UTF_8))) {
            String line;
            while ((line = reader.readLine()) != null) {
                Log.info("[forge] " + line);
            }
        }
        if (!process.waitFor(15, TimeUnit.MINUTES)) {
            process.destroy();
            return -1;
        }
        return process.exitValue();
    }

    // --- Launcher officiel ---

    /** Crée ou met à jour le profil TheLastWorld du launcher officiel, et le place en premier. */
    void writeProfile(String minecraft, String forge, int ramGb) throws IOException {
        progress.update("Préparation du profil TheLastWorld…", -1);
        File file = new File(minecraftDir(), "launcher_profiles.json");
        JsonObject root;
        try (InputStreamReader reader = new InputStreamReader(new FileInputStream(file), StandardCharsets.UTF_8)) {
            root = JsonParser.parseReader(reader).getAsJsonObject();
        } catch (Exception error) {
            throw new IOException("Fichier du launcher officiel illisible : " + file, error);
        }

        File backup = new File(file.getParentFile(), "launcher_profiles.json.thelastworld-backup");
        if (!backup.exists()) {
            Files.copy(file.toPath(), backup.toPath());
        }

        if (!root.has("profiles") || !root.get("profiles").isJsonObject()) {
            root.add("profiles", new JsonObject());
        }
        JsonObject profiles = root.getAsJsonObject("profiles");
        JsonObject profile = profiles.has(PROFILE_ID) ? profiles.getAsJsonObject(PROFILE_ID) : new JsonObject();
        String now = isoNow();
        if (!profile.has("created")) {
            profile.addProperty("created", now);
        }
        profile.addProperty("name", PROFILE_NAME);
        profile.addProperty("type", "custom");
        // Le profil le plus récemment utilisé est celui sélectionné à l'ouverture du launcher
        profile.addProperty("lastUsed", now);
        profile.addProperty("lastVersionId", forgeVersionId(minecraft, forge));
        profile.addProperty("gameDir", gameDir().getAbsolutePath());
        profile.addProperty("icon", "Furnace");
        profile.addProperty("javaArgs", "-Xmx" + ramGb + "G -Xms" + Math.min(2, ramGb) + "G -XX:+UseG1GC -XX:+UnlockExperimentalVMOptions "
            + "-XX:G1NewSizePercent=20 -XX:G1ReservePercent=20 -XX:MaxGCPauseMillis=50 -XX:G1HeapRegionSize=32M "
            + "-Dfml.ignorePatchDiscrepancies=true -Dfml.ignoreInvalidMinecraftCertificates=true");
        profiles.add(PROFILE_ID, profile);
        root.addProperty("selectedProfile", PROFILE_ID);

        Gson gson = new GsonBuilder().setPrettyPrinting().disableHtmlEscaping().create();
        File temp = new File(file.getParentFile(), "launcher_profiles.json.tmp");
        Files.write(temp.toPath(), gson.toJson(root).getBytes(StandardCharsets.UTF_8));
        Files.move(temp.toPath(), file.toPath(), StandardCopyOption.REPLACE_EXISTING);
    }

    /** Ajoute le serveur à la liste multijoueur du dossier TheLastWorld (servers.dat, format NBT). */
    void addServer(String name, String address) throws IOException {
        File file = new File(gameDir(), "servers.dat");
        if (address == null || address.isEmpty() || file.exists()) {
            return;
        }
        gameDir().mkdirs();
        try (DataOutputStream out = new DataOutputStream(new FileOutputStream(file))) {
            out.writeByte(10);          // Compound racine
            out.writeUTF("");
            out.writeByte(9);           // Liste « servers »
            out.writeUTF("servers");
            out.writeByte(10);          // … de compounds
            out.writeInt(1);
            out.writeByte(8);           // name
            out.writeUTF("name");
            out.writeUTF(name);
            out.writeByte(8);           // ip
            out.writeUTF("ip");
            out.writeUTF(address);
            out.writeByte(0);           // fin du serveur
            out.writeByte(0);           // fin de la racine
        }
    }

    /** Ouvre le launcher Minecraft officiel. Renvoie false s'il n'a pas été trouvé. */
    boolean openOfficialLauncher() {
        String os = System.getProperty("os.name", "").toLowerCase(Locale.ROOT);
        List<List<String>> attempts = new ArrayList<>();
        if (os.contains("win")) {
            for (String base : new String[] {System.getenv("ProgramFiles(x86)"), System.getenv("ProgramFiles")}) {
                if (base != null && new File(base, "Minecraft Launcher/MinecraftLauncher.exe").isFile()) {
                    attempts.add(list(new File(base, "Minecraft Launcher/MinecraftLauncher.exe").getAbsolutePath()));
                }
            }
            // Version Microsoft Store / Xbox
            attempts.add(list("explorer.exe", "shell:AppsFolder\\Microsoft.4297127D64EC6_8wekyb3d8bbwe!Minecraft"));
        } else if (os.contains("mac")) {
            attempts.add(list("open", "-a", "Minecraft"));
        } else {
            attempts.add(list("minecraft-launcher"));
        }

        for (List<String> command : attempts) {
            try {
                Process process = new ProcessBuilder(command).start();
                // « open » répond tout de suite : un code d'erreur veut dire « application introuvable »
                if (process.waitFor(3, TimeUnit.SECONDS) && process.exitValue() != 0 && !command.get(0).equals("explorer.exe")) {
                    continue;
                }
                Log.info("Launcher officiel ouvert : " + command);
                return true;
            } catch (Exception error) {
                Log.warn("Ouverture impossible : " + command, error);
            }
        }
        return false;
    }

    // --- Outils ---

    private static List<File> listFiles(File dir) {
        List<File> result = new ArrayList<>();
        File[] children = dir.listFiles();
        if (children == null) {
            return result;
        }
        for (File child : children) {
            if (child.isDirectory()) {
                result.addAll(listFiles(child));
            } else {
                result.add(child);
            }
        }
        return result;
    }

    private static String sha1(File file) throws IOException {
        try (InputStream in = new FileInputStream(file)) {
            MessageDigest digest = MessageDigest.getInstance("SHA-1");
            byte[] buffer = new byte[65536];
            int count;
            while ((count = in.read(buffer)) != -1) {
                digest.update(buffer, 0, count);
            }
            return hex(digest.digest());
        } catch (java.security.NoSuchAlgorithmException error) {
            throw new IOException(error);
        }
    }

    private static String hex(byte[] bytes) {
        StringBuilder result = new StringBuilder();
        for (byte value : bytes) {
            result.append(String.format("%02x", value));
        }
        return result.toString();
    }

    private static String isoNow() {
        SimpleDateFormat format = new SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss.SSS'Z'", Locale.ROOT);
        format.setTimeZone(TimeZone.getTimeZone("UTC"));
        return format.format(new Date());
    }

    private static List<String> list(String... values) {
        List<String> result = new ArrayList<>();
        for (String value : values) {
            result.add(value);
        }
        return result;
    }
}
