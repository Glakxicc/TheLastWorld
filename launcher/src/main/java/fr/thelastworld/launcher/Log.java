package fr.thelastworld.launcher;

import java.io.File;
import java.io.FileOutputStream;
import java.io.OutputStreamWriter;
import java.io.PrintWriter;
import java.nio.charset.StandardCharsets;
import java.text.SimpleDateFormat;
import java.util.Date;

/** Journal du launcher (~/.thelastworld/launcher.log), utile quand un joueur demande de l'aide. */
final class Log {

    private static final File FILE = new File(Settings.DIR, "launcher.log");
    private static PrintWriter out;

    private Log() {
    }

    static synchronized void info(String message) {
        write("INFO", message, null);
    }

    static synchronized void warn(String message, Throwable error) {
        write("WARN", message, error);
    }

    private static void write(String level, String message, Throwable error) {
        String line = new SimpleDateFormat("yyyy-MM-dd HH:mm:ss").format(new Date()) + " [" + level + "] " + message
            + (error != null ? " : " + error : "");
        System.out.println(line);
        try {
            if (out == null) {
                Settings.DIR.mkdirs();
                // Nouveau journal à chaque lancement
                out = new PrintWriter(new OutputStreamWriter(new FileOutputStream(FILE, false), StandardCharsets.UTF_8), true);
            }
            out.println(line);
            if (error != null) {
                error.printStackTrace(out);
            }
        } catch (Exception ignored) {
            // Pas de journal sur disque : la console suffit
        }
    }

    static File file() {
        return FILE;
    }
}
