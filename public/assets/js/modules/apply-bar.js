/**
 * Téléphone, pages longues (<body data-apply-bar="lien du formulaire">) : le bouton de candidature
 * reste accessible en bas de l'écran, sauf quand un bouton principal ou le pied de page est visible.
 */
export function initApplyBar() {
  const href = document.body.dataset.applyBar;
  if (!href) return;

  const link = document.createElement("a");
  link.className = "btn";
  link.href = href;
  link.textContent = "Déposer ma candidature";
  const bar = document.createElement("div");
  bar.className = "apply-bar";
  bar.inert = true;
  bar.append(link);

  const visible = new Set();
  const observer = new IntersectionObserver((entries) => {
    for (const entry of entries) {
      if (entry.isIntersecting) visible.add(entry.target);
      else visible.delete(entry.target);
    }
    const shown = visible.size === 0;
    bar.classList.toggle("is-visible", shown);
    bar.inert = !shown;
  });
  document.querySelectorAll("header.hero, .ending, footer").forEach((element) => observer.observe(element));
  document.body.append(bar);
}
