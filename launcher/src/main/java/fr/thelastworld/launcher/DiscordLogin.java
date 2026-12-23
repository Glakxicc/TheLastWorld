package fr.thelastworld.launcher;

import com.google.gson.JsonObject;
import com.sun.net.httpserver.HttpServer;

import java.awt.Desktop;
import java.io.IOException;
import java.io.OutputStream;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.net.URI;
import java.net.URLDecoder;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.SecureRandom;
import java.util.Base64;
import java.util.HashMap;
import java.util.Map;
import java.util.concurrent.CompletableFuture;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.TimeoutException;

/**
 * Connexion Discord : le navigateur s'ouvre sur le site, qui renvoie ensuite vers un petit serveur
 * local du launcher (127.0.0.1) avec un code à usage unique, échangé contre la clé du launcher.
 * Le secret (verifier) ne quitte jamais le launcher : seul son empreinte (challenge) passe par le navigateur.
 */
final class DiscordLogin {

    private static final SecureRandom RANDOM = new SecureRandom();
    private static final long TIMEOUT_MINUTES = 5;

    private DiscordLogin() {
    }

    /** Renvoie la clé du launcher. Bloquant : à appeler hors du thread de l'interface. */
    static String login() throws Exception {
        String verifier = randomToken(32);
        String state = randomToken(24);
        String challenge = base64Url(MessageDigest.getInstance("SHA-256").digest(verifier.getBytes(StandardCharsets.US_ASCII)));

        CompletableFuture<Map<String, String>> result = new CompletableFuture<>();
        HttpServer server = HttpServer.create(new InetSocketAddress(InetAddress.getLoopbackAddress(), 0), 0);
        server.createContext("/callback", exchange -> {
            Map<String, String> params = query(exchange.getRequestURI().getRawQuery());
            boolean ok = params.containsKey("code") && state.equals(params.get("state"));
            byte[] page = page(ok ? "Connexion réussie" : "Connexion impossible",
                ok ? "Vous pouvez fermer cette page et revenir au launcher." : "Revenez au launcher pour plus de détails.").getBytes(StandardCharsets.UTF_8);
            exchange.getResponseHeaders().set("Content-Type", "text/html; charset=utf-8");
            exchange.sendResponseHeaders(200, page.length);
            try (OutputStream out = exchange.getResponseBody()) {
                out.write(page);
            }
            result.complete(params);
        });
        server.start();

        try {
            String url = Site.BASE + "/api/launcher/login.php?port=" + server.getAddress().getPort()
                + "&state=" + URLEncoder.encode(state, "UTF-8") + "&challenge=" + URLEncoder.encode(challenge, "UTF-8");
            openBrowser(url);

            Map<String, String> params;
            try {
                params = result.get(TIMEOUT_MINUTES, TimeUnit.MINUTES);
            } catch (TimeoutException error) {
                throw new IOException("Connexion annulée : pas de réponse du navigateur.");
            }

            if (!state.equals(params.get("state"))) {
                throw new IOException("Réponse de connexion inattendue : recommencez.");
            }
            if (params.containsKey("error")) {
                throw new IOException(errorMessage(params.get("error")));
            }

            JsonObject body = new JsonObject();
            body.addProperty("code", params.get("code"));
            body.addProperty("verifier", verifier);
            return new Site(null).post("launcher/token.php", body).get("token").getAsString();
        } finally {
            // Laisse le temps au navigateur de recevoir la page
            server.stop(1);
        }
    }

    static void openBrowser(String url) throws IOException {
        Log.info("Ouverture du navigateur : " + url.replaceAll("challenge=[^&]+", "challenge=…"));
        try {
            if (Desktop.isDesktopSupported() && Desktop.getDesktop().isSupported(Desktop.Action.BROWSE)) {
                Desktop.getDesktop().browse(URI.create(url));
                return;
            }
        } catch (Exception error) {
            Log.warn("Desktop.browse impossible", error);
        }
        // Linux sans intégration bureau Java
        try {
            new ProcessBuilder("xdg-open", url).start();
        } catch (IOException error) {
            throw new IOException("Impossible d'ouvrir le navigateur. Ouvrez cette adresse : " + url);
        }
    }

    private static String errorMessage(String reason) {
        switch (reason) {
            case "non-whitelist":
                return "Votre compte Discord n'est pas whitelisté. Envoyez votre candidature sur le site, "
                    + "puis reconnectez-vous une fois acceptée.";
            case "annulee":
                return "Connexion Discord annulée.";
            case "erreur-session":
                return "Le navigateur a perdu la connexion (cookies bloqués ?). Réessayez.";
            default:
                return "Discord n'a pas pu confirmer votre compte. Réessayez dans un instant.";
        }
    }

    private static Map<String, String> query(String raw) {
        Map<String, String> params = new HashMap<>();
        if (raw == null) {
            return params;
        }
        for (String pair : raw.split("&")) {
            int equals = pair.indexOf('=');
            if (equals > 0) {
                try {
                    params.put(URLDecoder.decode(pair.substring(0, equals), "UTF-8"), URLDecoder.decode(pair.substring(equals + 1), "UTF-8"));
                } catch (Exception ignored) {
                    // Paramètre mal formé : ignoré
                }
            }
        }
        return params;
    }

    private static String page(String title, String text) {
        return "<!doctype html><html lang=\"fr\"><head><meta charset=\"utf-8\"><title>TheLastWorld</title>"
            + "<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#303030;color:#fff;"
            + "font-family:system-ui,sans-serif;text-align:center}h1{color:#ff4242}</style></head>"
            + "<body><div><h1>" + title + "</h1><p>" + text + "</p></div></body></html>";
    }

    private static String randomToken(int bytes) {
        byte[] data = new byte[bytes];
        RANDOM.nextBytes(data);
        return base64Url(data);
    }

    private static String base64Url(byte[] data) {
        return Base64.getUrlEncoder().withoutPadding().encodeToString(data);
    }
}
