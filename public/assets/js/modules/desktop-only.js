const DISMISSED_KEY = "tlw-mobile-notice-dismissed";

/**
 * Petit écran : bandeau d'information refermable. Le contenu de la page reste affiché
 * (lisible par tous, et par les moteurs de recherche qui indexent la version mobile).
 */
export function showDesktopOnlyNotice() {
  try {
    if (sessionStorage.getItem(DISMISSED_KEY)) return;
  } catch {
    // Stockage indisponible (navigation privée stricte) : on affiche le bandeau
  }

  const notice = document.createElement("div");
  notice.className = "mobile-notice";
  notice.setAttribute("role", "note");

  const text = document.createElement("p");
  text.textContent = "Le site est pensé pour un ordinateur : l'espace joueur est plus confortable sur grand écran.";

  const close = document.createElement("button");
  close.type = "button";
  close.textContent = "OK";
  close.addEventListener("click", () => {
    notice.remove();
    try {
      sessionStorage.setItem(DISMISSED_KEY, "1");
    } catch {
      // Ignoré
    }
  });

  notice.append(text, close);
  document.body.prepend(notice);
}
