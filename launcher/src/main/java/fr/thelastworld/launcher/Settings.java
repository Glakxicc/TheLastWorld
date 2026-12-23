package fr.thelastworld.launcher;

import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.util.Properties;

/** Réglages du launcher, gardés dans ~/.thelastworld/launcher.properties (clé de connexion, mémoire). */
final class Settings {

    static final File DIR = new File(System.getProperty("user.home"), ".thelastworld");
    private static final File FILE = new File(DIR, "launcher.properties");

    private final Properties properties = new Properties();

    static Settings load() {
        Settings settings = new Settings();
        if (FILE.isFile()) {
            try (InputStream in = new FileInputStream(FILE)) {
                settings.properties.load(in);
            } catch (IOException error) {
                Log.warn("Lecture des réglages impossible", error);
            }
        }
        return settings;
    }

    String token() {
        return properties.getProperty("token", "");
    }

    void token(String token) {
        if (token == null || token.isEmpty()) {
            properties.remove("token");
        } else {
            properties.setProperty("token", token);
        }
        save();
    }

    int ramGb(int fallback) {
        try {
            return Integer.parseInt(properties.getProperty("ram", String.valueOf(fallback)));
        } catch (NumberFormatException error) {
            return fallback;
        }
    }

    void saveRamGb(int ram) {
        properties.setProperty("ram", String.valueOf(ram));
        save();
    }

    private void save() {
        DIR.mkdirs();
        try (OutputStream out = new FileOutputStream(FILE)) {
            properties.store(out, "Launcher TheLastWorld");
        } catch (IOException error) {
            Log.warn("Enregistrement des réglages impossible", error);
        }
        // La clé de connexion n'est lisible que par l'utilisateur
        FILE.setReadable(false, false);
        FILE.setReadable(true, true);
        FILE.setWritable(false, false);
        FILE.setWritable(true, true);
    }
}
