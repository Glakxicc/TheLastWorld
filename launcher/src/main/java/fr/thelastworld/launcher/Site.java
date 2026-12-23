package fr.thelastworld.launcher;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/** Appels à l'API du site (dossier api/launcher/), authentifiés avec la clé du launcher. */
final class Site {

    /** Adresse du site ; -Dtlw.site=http://127.0.0.1:8000 pour tester avec le site en local. */
    static final String BASE = System.getProperty("tlw.site", "https://www.thelastworld.fr").replaceAll("/+$", "");
    static final String USER_AGENT = "TheLastWorld-Launcher/" + Launcher.VERSION;

    private final String token;

    Site(String token) {
        this.token = token;
    }

    JsonObject get(String path) throws IOException {
        return request("GET", path, null);
    }

    JsonObject post(String path, JsonObject body) throws IOException {
        return request("POST", path, body == null ? new JsonObject() : body);
    }

    private JsonObject request(String method, String path, JsonObject body) throws IOException {
        HttpURLConnection connection = (HttpURLConnection) new URL(BASE + "/api/" + path).openConnection();
        try {
            connection.setConnectTimeout(8000);
            connection.setReadTimeout(20000);
            connection.setUseCaches(false);
            connection.setRequestMethod(method);
            connection.setRequestProperty("Accept", "application/json");
            connection.setRequestProperty("User-Agent", USER_AGENT);
            if (token != null && !token.isEmpty()) {
                // Certains hébergeurs retirent l'en-tête Authorization : celui-ci passe toujours
                connection.setRequestProperty("X-TLW-Launcher", token);
            }
            if (body != null) {
                byte[] bytes = body.toString().getBytes(StandardCharsets.UTF_8);
                connection.setDoOutput(true);
                connection.setFixedLengthStreamingMode(bytes.length);
                connection.setRequestProperty("Content-Type", "application/json; charset=utf-8");
                try (OutputStream out = connection.getOutputStream()) {
                    out.write(bytes);
                }
            }

            int status;
            try {
                status = connection.getResponseCode();
            } catch (IOException error) {
                throw new SiteException(0, "Impossible de contacter le site : vérifiez votre connexion internet.", error);
            }
            String text = read(status >= 400 ? connection.getErrorStream() : connection.getInputStream());
            JsonObject json = parse(text);
            if (status != 200) {
                String message = json != null && json.has("error") ? json.get("error").getAsString() : "Erreur du site (" + status + ").";
                throw new SiteException(status, message, null);
            }
            if (json == null) {
                throw new SiteException(status, "Réponse du site illisible.", null);
            }
            return json;
        } finally {
            connection.disconnect();
        }
    }

    private static JsonObject parse(String text) {
        try {
            JsonElement element = JsonParser.parseString(text);
            return element.isJsonObject() ? element.getAsJsonObject() : null;
        } catch (Exception error) {
            return null;
        }
    }

    static String read(InputStream in) throws IOException {
        if (in == null) {
            return "";
        }
        try (InputStream input = in) {
            ByteArrayOutputStream out = new ByteArrayOutputStream();
            byte[] buffer = new byte[8192];
            int count;
            while ((count = input.read(buffer)) != -1) {
                out.write(buffer, 0, count);
            }
            return new String(out.toByteArray(), StandardCharsets.UTF_8);
        }
    }

    /** Erreur renvoyée par le site, avec un message à afficher au joueur. */
    static final class SiteException extends IOException {
        final int status;

        SiteException(int status, String message, Throwable cause) {
            super(message, cause);
            this.status = status;
        }
    }
}
