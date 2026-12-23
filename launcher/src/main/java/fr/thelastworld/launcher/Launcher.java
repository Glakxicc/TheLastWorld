package fr.thelastworld.launcher;

import com.google.gson.JsonElement;
import com.google.gson.JsonObject;

import javax.imageio.ImageIO;
import javax.swing.BorderFactory;
import javax.swing.Box;
import javax.swing.BoxLayout;
import javax.swing.ImageIcon;
import javax.swing.JButton;
import javax.swing.JComboBox;
import javax.swing.JComponent;
import javax.swing.JFrame;
import javax.swing.JLabel;
import javax.swing.JOptionPane;
import javax.swing.JPanel;
import javax.swing.JProgressBar;
import javax.swing.JTextField;
import javax.swing.SwingConstants;
import javax.swing.SwingUtilities;
import javax.swing.UIManager;
import javax.swing.text.AbstractDocument;
import javax.swing.text.AttributeSet;
import javax.swing.text.BadLocationException;
import javax.swing.text.DocumentFilter;
import java.awt.BasicStroke;
import java.awt.BorderLayout;
import java.awt.CardLayout;
import java.awt.Color;
import java.awt.Component;
import java.awt.Cursor;
import java.awt.Desktop;
import java.awt.Dimension;
import java.awt.FlowLayout;
import java.awt.Font;
import java.awt.Graphics;
import java.awt.Graphics2D;
import java.awt.GridLayout;
import java.awt.Image;
import java.awt.RenderingHints;
import java.awt.image.BufferedImage;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.Locale;

/**
 * Launcher TheLastWorld : connexion Discord au site, accès au serveur (whitelist), liaison du compte
 * Minecraft, puis installation du modpack et ouverture du launcher Minecraft officiel pour jouer.
 */
public final class Launcher extends JFrame {

    static final String VERSION = "1.0.0";

    // Couleurs du site (assets/css/styles.css)
    private static final Color BG = new Color(0x303030);
    private static final Color SURFACE = new Color(0x242424);
    private static final Color TEXT = Color.WHITE;
    private static final Color MUTED = new Color(0xb5b5b5);
    private static final Color ACCENT = new Color(0xff4242);
    private static final Color SUCCESS = new Color(0x25d940);
    private static final Color DISCORD = new Color(0x5865f2);
    private static final Color BORDER = new Color(255, 255, 255, 43);

    private static Font titleFont = new Font(Font.SANS_SERIF, Font.BOLD, 30);
    private static final Font BODY = new Font(Font.SANS_SERIF, Font.PLAIN, 14);
    private static final Font SMALL = new Font(Font.SANS_SERIF, Font.PLAIN, 12);

    private final Settings settings = Settings.load();
    private Site site;
    private JsonObject me;
    private boolean busy;

    private final CardLayout screens = new CardLayout();
    private final JPanel root = new JPanel(screens);

    // Écran de connexion
    private final JLabel loginStatus = text("", BODY, MUTED);
    private final JButton loginButton = button("Se connecter avec Discord", DISCORD);
    private final JButton retryButton = button("Réessayer", SURFACE);

    // Écran principal
    private final JLabel serverLabel = text("", BODY, MUTED);
    private final JLabel avatar = new JLabel();
    private final JLabel playerName = text("", font(20f), TEXT);
    private final JLabel playerUsername = text("", BODY, MUTED);
    private final JLabel playerRank = text("", BODY, MUTED);
    private final JLabel accessLabel = text("", BODY, TEXT);

    private final CardLayout minecraftCards = new CardLayout();
    private final JPanel minecraftPanel = new JPanel(minecraftCards);
    private final JLabel mcHead = new JLabel();
    private final JLabel mcName = text("", font(20f), TEXT);
    private final JTextField codeField = new JTextField();
    private final JButton linkButton = button("Lier", SUCCESS);

    private final JProgressBar progressBar = new JProgressBar(0, 1000);
    private final JLabel statusLabel = text(" ", BODY, MUTED);
    private final JComboBox<String> ramChoice = new JComboBox<>();
    private final JButton playButton = button("JOUER", ACCENT);

    public static void main(String[] args) {
        Log.info("Launcher TheLastWorld " + VERSION + " (Java " + System.getProperty("java.version") + ", "
            + System.getProperty("os.name") + ") - site : " + Site.BASE);
        try {
            UIManager.setLookAndFeel(UIManager.getCrossPlatformLookAndFeelClassName());
        } catch (Exception ignored) {
            // Apparence par défaut
        }
        try (InputStream in = Launcher.class.getResourceAsStream("/BlackOpsOne-Regular.ttf")) {
            titleFont = Font.createFont(Font.TRUETYPE_FONT, in).deriveFont(30f);
        } catch (Exception error) {
            Log.warn("Police Black Ops One indisponible", error);
        }
        SwingUtilities.invokeLater(() -> new Launcher().start());
    }

    private Launcher() {
        super("TheLastWorld");
        setDefaultCloseOperation(EXIT_ON_CLOSE);
        setMinimumSize(new Dimension(860, 560));
        setSize(940, 600);
        setLocationRelativeTo(null);
        try {
            setIconImage(ImageIO.read(Launcher.class.getResource("/logo.png")));
        } catch (Exception ignored) {
            // Pas d'icône
        }

        root.setBackground(BG);
        root.add(loginScreen(), "login");
        root.add(mainScreen(), "main");
        setContentPane(root);
    }

    private void start() {
        setVisible(true);
        if (settings.token().isEmpty()) {
            showLogin("");
        } else {
            site = new Site(settings.token());
            refresh();
        }
    }

    // --- Écrans ---

    private JPanel loginScreen() {
        JPanel column = column();
        JLabel title = text("THELASTWORLD", titleFont.deriveFont(46f), TEXT);
        JLabel subtitle = text("Launcher officiel du serveur", BODY, MUTED);
        JLabel help = text("<html><div style='text-align:center;width:420px'>Connectez-vous avec le compte Discord "
            + "de votre candidature. Votre navigateur va s'ouvrir sur le site TheLastWorld.</div></html>", BODY, MUTED);
        for (JComponent component : new JComponent[] {title, subtitle, help, loginButton, retryButton, loginStatus}) {
            component.setAlignmentX(Component.CENTER_ALIGNMENT);
        }
        help.setHorizontalAlignment(SwingConstants.CENTER);
        help.setMaximumSize(help.getPreferredSize());
        loginStatus.setHorizontalAlignment(SwingConstants.CENTER);
        loginButton.setPreferredSize(new Dimension(300, 48));
        loginButton.setMaximumSize(new Dimension(300, 48));
        retryButton.setMaximumSize(new Dimension(300, 40));

        column.add(Box.createVerticalGlue());
        column.add(title);
        column.add(subtitle);
        column.add(Box.createVerticalStrut(28));
        column.add(help);
        column.add(Box.createVerticalStrut(24));
        column.add(loginButton);
        column.add(Box.createVerticalStrut(10));
        column.add(retryButton);
        column.add(Box.createVerticalStrut(18));
        column.add(loginStatus);
        column.add(Box.createVerticalGlue());

        loginButton.addActionListener(event -> discordLogin());
        retryButton.addActionListener(event -> {
            site = new Site(settings.token());
            refresh();
        });
        return column;
    }

    private JPanel mainScreen() {
        JPanel screen = new JPanel(new BorderLayout(0, 18));
        screen.setBackground(BG);
        screen.setBorder(BorderFactory.createEmptyBorder(20, 24, 20, 24));

        // En-tête : titre, statut du serveur, déconnexion
        JPanel header = new JPanel(new BorderLayout());
        header.setOpaque(false);
        JPanel titles = column();
        titles.add(text("THELASTWORLD", titleFont, TEXT));
        titles.add(serverLabel);
        header.add(titles, BorderLayout.WEST);
        JButton logout = linkButton("Se déconnecter");
        logout.addActionListener(event -> logout());
        JButton dashboard = linkButton("Mon espace sur le site");
        dashboard.addActionListener(event -> openUrl(Site.BASE + "/pages/dashboard.html"));
        JPanel links = new JPanel(new FlowLayout(FlowLayout.RIGHT, 14, 0));
        links.setOpaque(false);
        links.add(dashboard);
        links.add(logout);
        header.add(links, BorderLayout.EAST);
        screen.add(header, BorderLayout.NORTH);

        JPanel cards = new JPanel(new GridLayout(1, 2, 18, 0));
        cards.setOpaque(false);
        cards.add(accountCard());
        cards.add(minecraftCard());
        screen.add(cards, BorderLayout.CENTER);
        screen.add(playBar(), BorderLayout.SOUTH);
        return screen;
    }

    private JPanel accountCard() {
        JPanel card = card("Compte Discord");
        avatar.setPreferredSize(new Dimension(72, 72));
        JPanel identity = new JPanel(new BorderLayout(14, 0));
        identity.setOpaque(false);
        identity.setAlignmentX(Component.LEFT_ALIGNMENT);
        identity.add(avatar, BorderLayout.WEST);
        JPanel names = column();
        names.add(playerName);
        names.add(playerUsername);
        names.add(playerRank);
        identity.add(names, BorderLayout.CENTER);
        identity.setMaximumSize(new Dimension(Integer.MAX_VALUE, 80));

        card.add(identity);
        card.add(Box.createVerticalStrut(18));
        card.add(accessLabel);
        card.add(Box.createVerticalGlue());
        return card;
    }

    private JPanel minecraftCard() {
        JPanel card = card("Compte Minecraft");
        minecraftPanel.setOpaque(false);
        minecraftPanel.setAlignmentX(Component.LEFT_ALIGNMENT);

        // Compte lié
        JPanel linked = column();
        JPanel identity = new JPanel(new BorderLayout(14, 0));
        identity.setOpaque(false);
        identity.setAlignmentX(Component.LEFT_ALIGNMENT);
        identity.setMaximumSize(new Dimension(Integer.MAX_VALUE, 72));
        mcHead.setPreferredSize(new Dimension(64, 64));
        identity.add(mcHead, BorderLayout.WEST);
        JPanel names = column();
        names.add(mcName);
        names.add(text("Compte vérifié et lié à votre Discord", BODY, SUCCESS));
        identity.add(names, BorderLayout.CENTER);
        linked.add(identity);
        linked.add(Box.createVerticalStrut(14));
        linked.add(text("<html><div style='width:300px'>Pour changer de compte Minecraft, déliez-le depuis "
            + "« Mon espace » sur le site.</div></html>", SMALL, MUTED));
        minecraftPanel.add(linked, "linked");

        // Compte à lier avec le code donné par le serveur
        JPanel unlinked = column();
        unlinked.add(text("<html><div style='width:300px'>Votre compte Minecraft n'est pas encore lié.<br><br>"
            + "1. Cliquez sur <b>JOUER</b> et connectez-vous au serveur TheLastWorld.<br>"
            + "2. Le serveur vous refuse et affiche un code de 6 caractères.<br>"
            + "3. Entrez ce code ici : vous pourrez ensuite jouer.</div></html>", BODY, TEXT));
        unlinked.add(Box.createVerticalStrut(14));
        JPanel codeRow = new JPanel(new BorderLayout(10, 0));
        codeRow.setOpaque(false);
        codeRow.setAlignmentX(Component.LEFT_ALIGNMENT);
        codeRow.setMaximumSize(new Dimension(340, 42));
        codeField.setFont(new Font(Font.MONOSPACED, Font.BOLD, 20));
        codeField.setBackground(new Color(0x2b2b2b));
        codeField.setForeground(TEXT);
        codeField.setCaretColor(TEXT);
        codeField.setBorder(BorderFactory.createCompoundBorder(BorderFactory.createLineBorder(Color.BLACK),
            BorderFactory.createEmptyBorder(4, 10, 4, 10)));
        ((AbstractDocument) codeField.getDocument()).setDocumentFilter(new CodeFilter());
        codeField.addActionListener(event -> linkMinecraft());
        codeRow.add(codeField, BorderLayout.CENTER);
        linkButton.setPreferredSize(new Dimension(90, 42));
        linkButton.addActionListener(event -> linkMinecraft());
        codeRow.add(linkButton, BorderLayout.EAST);
        unlinked.add(codeRow);
        minecraftPanel.add(unlinked, "unlinked");

        // Joueur pas (ou plus) whitelisté
        JPanel blocked = column();
        blocked.add(text("<html><div style='width:300px'>Vous n'avez pas accès au serveur pour le moment.<br><br>"
            + "Envoyez votre candidature sur le site : une fois acceptée par le staff, revenez ici.</div></html>", BODY, TEXT));
        blocked.add(Box.createVerticalStrut(14));
        JButton apply = button("Candidater sur le site", ACCENT);
        apply.setMaximumSize(new Dimension(260, 42));
        apply.addActionListener(event -> openUrl(Site.BASE + "/pages/joinus.html"));
        blocked.add(apply);
        minecraftPanel.add(blocked, "blocked");

        card.add(minecraftPanel);
        card.add(Box.createVerticalGlue());
        return card;
    }

    private JPanel playBar() {
        JPanel bar = new JPanel(new BorderLayout(18, 0));
        bar.setOpaque(false);

        JPanel progress = column();
        progressBar.setAlignmentX(Component.LEFT_ALIGNMENT);
        progressBar.setForeground(ACCENT);
        progressBar.setBackground(SURFACE);
        progressBar.setBorderPainted(false);
        progressBar.setMaximumSize(new Dimension(Integer.MAX_VALUE, 8));
        progressBar.setPreferredSize(new Dimension(100, 8));
        progressBar.setVisible(false);
        progress.add(Box.createVerticalGlue());
        progress.add(statusLabel);
        progress.add(Box.createVerticalStrut(8));
        progress.add(progressBar);
        progress.add(Box.createVerticalGlue());
        bar.add(progress, BorderLayout.CENTER);

        JPanel actions = new JPanel(new FlowLayout(FlowLayout.RIGHT, 12, 0));
        actions.setOpaque(false);
        JButton folder = linkButton("Dossier du jeu");
        folder.addActionListener(event -> openFolder());
        actions.add(folder);
        actions.add(text("Mémoire", SMALL, MUTED));
        for (int gb = 2; gb <= 12; gb++) {
            ramChoice.addItem(gb + " Go");
        }
        ramChoice.setFont(BODY);
        ramChoice.addActionListener(event -> settings.saveRamGb(selectedRam()));
        actions.add(ramChoice);
        playButton.setFont(titleFont.deriveFont(24f));
        playButton.setPreferredSize(new Dimension(200, 56));
        playButton.addActionListener(event -> play());
        actions.add(playButton);
        bar.add(actions, BorderLayout.EAST);
        return bar;
    }

    // --- Actions ---

    private void showLogin(String message) {
        loginStatus.setText(message.isEmpty() ? " " : "<html><div style='text-align:center;width:460px'>" + escape(message) + "</div></html>");
        loginStatus.setMaximumSize(loginStatus.getPreferredSize());
        retryButton.setVisible(!settings.token().isEmpty());
        loginButton.setEnabled(true);
        screens.show(root, "login");
    }

    private void discordLogin() {
        loginButton.setEnabled(false);
        loginStatus.setText("Terminez la connexion dans votre navigateur…");
        background(() -> {
            String token = DiscordLogin.login();
            settings.token(token);
            site = new Site(token);
            Log.info("Connecté avec Discord.");
            SwingUtilities.invokeLater(this::refresh);
        }, error -> showLogin(error.getMessage()));
    }

    private void logout() {
        Site current = site;
        settings.token("");
        site = null;
        me = null;
        showLogin("Vous êtes déconnecté.");
        background(() -> current.post("launcher/logout.php", null), error -> { });
    }

    /** Recharge le joueur depuis le site et met à jour l'écran. */
    private void refresh() {
        background(() -> {
            JsonObject data = site.get("launcher/me.php");
            SwingUtilities.invokeLater(() -> render(data));
        }, error -> {
            if (error instanceof Site.SiteException && ((Site.SiteException) error).status == 401) {
                settings.token("");
                showLogin(error.getMessage());
            } else {
                showLogin(error.getMessage());
            }
        });
    }

    private void render(JsonObject data) {
        me = data;
        JsonObject player = data.getAsJsonObject("player");
        JsonObject server = data.getAsJsonObject("server");
        JsonObject minecraft = player.getAsJsonObject("minecraft");
        boolean whitelisted = data.get("whitelisted").getAsBoolean();
        boolean linked = !string(minecraft, "uuid").isEmpty();

        serverLabel.setText(("open".equals(string(server, "status")) ? "Serveur ouvert" : "Serveur fermé")
            + (string(server, "address").isEmpty() ? "" : "  ·  " + string(server, "address")));
        serverLabel.setForeground("open".equals(string(server, "status")) ? SUCCESS : ACCENT);

        playerName.setText(string(player, "displayName"));
        playerUsername.setText("@" + string(player, "username"));
        JsonElement rank = data.get("rank");
        if (rank != null && rank.isJsonObject()) {
            playerRank.setText(string(rank.getAsJsonObject(), "name"));
            String color = string(rank.getAsJsonObject(), "color");
            playerRank.setForeground(color.isEmpty() ? MUTED : Color.decode(color));
        } else {
            playerRank.setText(" ");
        }
        avatar.setVisible(!string(player, "avatarUrl").isEmpty());
        loadImage(avatar, string(player, "avatarUrl"), 72);

        if (!whitelisted) {
            accessLabel.setText("Non whitelisté : pas d'accès au serveur");
            accessLabel.setForeground(ACCENT);
        } else if (!linked) {
            accessLabel.setText("Whitelisté · compte Minecraft à lier");
            accessLabel.setForeground(new Color(0xffb142));
        } else {
            accessLabel.setText("Whitelisté · accès au serveur autorisé");
            accessLabel.setForeground(SUCCESS);
        }

        if (!whitelisted) {
            minecraftCards.show(minecraftPanel, "blocked");
        } else if (linked) {
            mcName.setText(string(minecraft, "username"));
            loadImage(mcHead, "https://mc-heads.net/avatar/" + string(minecraft, "uuid") + "/64", 64);
            minecraftCards.show(minecraftPanel, "linked");
        } else {
            minecraftCards.show(minecraftPanel, "unlinked");
        }

        int defaultRam = data.getAsJsonObject("game").get("ram").getAsInt();
        ramChoice.setSelectedItem(settings.ramGb(defaultRam) + " Go");
        playButton.setEnabled(whitelisted && !busy);
        screens.show(root, "main");
    }

    private void linkMinecraft() {
        String code = codeField.getText().trim();
        if (code.length() != 6) {
            status("Entrez le code de 6 caractères affiché par le serveur Minecraft.", ACCENT);
            return;
        }
        linkButton.setEnabled(false);
        background(() -> {
            JsonObject body = new JsonObject();
            body.addProperty("code", code);
            site.post("launcher/link.php", body);
            SwingUtilities.invokeLater(() -> {
                linkButton.setEnabled(true);
                codeField.setText("");
                status("Compte Minecraft lié : vous pouvez rejoindre le serveur.", SUCCESS);
                refresh();
            });
        }, error -> {
            linkButton.setEnabled(true);
            status(error.getMessage(), ACCENT);
        });
    }

    private void play() {
        if (busy || me == null) {
            return;
        }
        busy = true;
        playButton.setEnabled(false);
        progressBar.setVisible(true);
        int ram = selectedRam();
        GameInstaller installer = new GameInstaller((message, fraction) -> SwingUtilities.invokeLater(() -> {
            statusLabel.setForeground(MUTED);
            statusLabel.setText(message);
            progressBar.setIndeterminate(fraction < 0);
            if (fraction >= 0) {
                progressBar.setValue((int) (fraction * 1000));
            }
        }));

        background(() -> {
            // Accès revérifié à chaque partie (un joueur peut avoir été retiré de la whitelist)
            JsonObject data = site.get("launcher/me.php");
            SwingUtilities.invokeLater(() -> render(data));
            if (!data.get("whitelisted").getAsBoolean()) {
                throw new Site.SiteException(403, "Vous n'êtes plus whitelisté sur le serveur.", null);
            }
            JsonObject game = data.getAsJsonObject("game");
            JsonObject server = data.getAsJsonObject("server");
            String minecraft = game.get("minecraft").getAsString();
            String forge = game.get("forge").getAsString();

            installer.syncModpack(site);
            installer.ensureForge(minecraft, forge);
            installer.writeProfile(minecraft, forge, ram);
            installer.addServer(string(server, "name"), string(server, "address"));
            boolean opened = installer.openOfficialLauncher();
            boolean linked = !string(data.getAsJsonObject("player").getAsJsonObject("minecraft"), "uuid").isEmpty();

            SwingUtilities.invokeLater(() -> {
                finishPlay();
                if (!opened) {
                    status("Ouvrez le launcher Minecraft officiel, choisissez le profil TheLastWorld puis Jouer.", TEXT);
                    JOptionPane.showMessageDialog(this, "Le launcher Minecraft officiel est introuvable.\n"
                        + "Installez-le depuis minecraft.net, puis choisissez le profil « TheLastWorld » et cliquez sur Jouer.",
                        "TheLastWorld", JOptionPane.INFORMATION_MESSAGE);
                } else if (linked) {
                    status("Dans le launcher Minecraft : profil « TheLastWorld » puis Jouer. Le serveur est dans Multijoueur.", SUCCESS);
                } else {
                    status("Dans le launcher Minecraft : profil « TheLastWorld » puis Jouer. Rejoignez le serveur pour obtenir votre code.", SUCCESS);
                }
            });
        }, error -> {
            finishPlay();
            status(error.getMessage(), ACCENT);
        });
    }

    private void finishPlay() {
        busy = false;
        progressBar.setVisible(false);
        progressBar.setIndeterminate(false);
        playButton.setEnabled(me != null && me.get("whitelisted").getAsBoolean());
    }

    private void openFolder() {
        try {
            GameInstaller.gameDir().mkdirs();
            Desktop.getDesktop().open(GameInstaller.gameDir());
        } catch (Exception error) {
            status("Dossier du jeu : " + GameInstaller.gameDir().getAbsolutePath(), TEXT);
        }
    }

    private void openUrl(String url) {
        try {
            DiscordLogin.openBrowser(url);
        } catch (Exception error) {
            status(error.getMessage(), ACCENT);
        }
    }

    // --- Outils ---

    interface Task {
        void run() throws Exception;
    }

    interface ErrorHandler {
        void handle(Exception error);
    }

    /** Tâche hors du thread de l'interface ; l'erreur est traitée sur le thread de l'interface. */
    private static void background(Task task, ErrorHandler onError) {
        Thread thread = new Thread(() -> {
            try {
                task.run();
            } catch (Exception error) {
                Log.warn("Erreur", error);
                SwingUtilities.invokeLater(() -> onError.handle(error));
            }
        }, "launcher-task");
        thread.setDaemon(true);
        thread.start();
    }

    private void status(String message, Color color) {
        statusLabel.setForeground(color);
        statusLabel.setText("<html>" + escape(message) + "</html>");
    }

    private int selectedRam() {
        Object item = ramChoice.getSelectedItem();
        return item == null ? 4 : Integer.parseInt(item.toString().replace(" Go", ""));
    }

    private static void loadImage(JLabel label, String url, int size) {
        label.setIcon(null);
        if (url == null || url.isEmpty()) {
            return;
        }
        background(() -> {
            HttpURLConnection connection = (HttpURLConnection) new URL(url).openConnection();
            connection.setRequestProperty("User-Agent", Site.USER_AGENT);
            connection.setConnectTimeout(8000);
            connection.setReadTimeout(8000);
            BufferedImage image;
            try (InputStream in = connection.getInputStream()) {
                image = ImageIO.read(in);
            }
            if (image != null) {
                // Pixel art (têtes Minecraft) : agrandi sans flou
                Image scaled = image.getWidth() < size ? pixelScale(image, size) : image.getScaledInstance(size, size, Image.SCALE_SMOOTH);
                SwingUtilities.invokeLater(() -> label.setIcon(new ImageIcon(scaled)));
            }
        }, error -> { });
    }

    private static Image pixelScale(BufferedImage image, int size) {
        BufferedImage scaled = new BufferedImage(size, size, BufferedImage.TYPE_INT_ARGB);
        Graphics2D g = scaled.createGraphics();
        g.setRenderingHint(RenderingHints.KEY_INTERPOLATION, RenderingHints.VALUE_INTERPOLATION_NEAREST_NEIGHBOR);
        g.drawImage(image, 0, 0, size, size, null);
        g.dispose();
        return scaled;
    }

    private static String string(JsonObject object, String key) {
        JsonElement value = object == null ? null : object.get(key);
        return value == null || value.isJsonNull() ? "" : value.getAsString();
    }

    private static String escape(String text) {
        return text == null ? "" : text.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace("\n", "<br>");
    }

    private static Font font(float size) {
        return titleFont.deriveFont(size);
    }

    private static JLabel text(String value, Font font, Color color) {
        JLabel label = new JLabel(value);
        label.setFont(font);
        label.setForeground(color);
        label.setAlignmentX(Component.LEFT_ALIGNMENT);
        return label;
    }

    private static JPanel column() {
        JPanel panel = new JPanel();
        panel.setLayout(new BoxLayout(panel, BoxLayout.Y_AXIS));
        panel.setOpaque(false);
        panel.setAlignmentX(Component.LEFT_ALIGNMENT);
        return panel;
    }

    /** Bloc du site : fond sombre, bordure discrète, titre en Black Ops One. */
    private static JPanel card(String title) {
        JPanel card = new JPanel() {
            @Override
            protected void paintComponent(Graphics graphics) {
                Graphics2D g = (Graphics2D) graphics.create();
                g.setColor(SURFACE);
                g.fillRect(0, 0, getWidth(), getHeight());
                g.setColor(BORDER);
                g.drawRect(0, 0, getWidth() - 1, getHeight() - 1);
                g.dispose();
            }
        };
        card.setLayout(new BoxLayout(card, BoxLayout.Y_AXIS));
        card.setOpaque(false);
        card.setBorder(BorderFactory.createEmptyBorder(18, 20, 18, 20));
        JLabel heading = text(title, font(18f), ACCENT);
        card.add(heading);
        card.add(Box.createVerticalStrut(14));
        return card;
    }

    /** Bouton plein, arrondi, dans les couleurs du site. */
    private static JButton button(String label, Color color) {
        JButton button = new JButton(label) {
            @Override
            protected void paintComponent(Graphics graphics) {
                Graphics2D g = (Graphics2D) graphics.create();
                g.setRenderingHint(RenderingHints.KEY_ANTIALIASING, RenderingHints.VALUE_ANTIALIAS_ON);
                Color fill = !isEnabled() ? color.darker().darker() : getModel().isRollover() ? color.brighter() : color;
                g.setColor(fill);
                g.fillRoundRect(0, 0, getWidth(), getHeight(), 8, 8);
                if (color.equals(SURFACE)) {
                    g.setColor(BORDER);
                    g.setStroke(new BasicStroke(1f));
                    g.drawRoundRect(0, 0, getWidth() - 1, getHeight() - 1, 8, 8);
                }
                g.dispose();
                super.paintComponent(graphics);
            }
        };
        button.setFont(BODY.deriveFont(Font.BOLD, 15f));
        button.setForeground(TEXT);
        button.setContentAreaFilled(false);
        button.setBorderPainted(false);
        button.setFocusPainted(false);
        button.setRolloverEnabled(true);
        button.setCursor(Cursor.getPredefinedCursor(Cursor.HAND_CURSOR));
        return button;
    }

    /** Bouton discret, comme un lien. */
    private static JButton linkButton(String label) {
        JButton button = new JButton(label);
        button.setFont(SMALL.deriveFont(13f));
        button.setForeground(MUTED);
        button.setContentAreaFilled(false);
        button.setBorderPainted(false);
        button.setFocusPainted(false);
        button.setBorder(BorderFactory.createEmptyBorder());
        button.setCursor(Cursor.getPredefinedCursor(Cursor.HAND_CURSOR));
        return button;
    }

    /** Champ du code de liaison : 6 lettres et chiffres, en majuscules. */
    private static final class CodeFilter extends DocumentFilter {
        @Override
        public void insertString(FilterBypass bypass, int offset, String text, AttributeSet attributes) throws BadLocationException {
            replace(bypass, offset, 0, text, attributes);
        }

        @Override
        public void replace(FilterBypass bypass, int offset, int length, String text, AttributeSet attributes) throws BadLocationException {
            String clean = text == null ? "" : text.toUpperCase(Locale.ROOT).replaceAll("[^A-Z0-9]", "");
            int room = 6 - (bypass.getDocument().getLength() - length);
            super.replace(bypass, offset, length, clean.substring(0, Math.max(0, Math.min(room, clean.length()))), attributes);
        }
    }
}
