/**
 * Apparition au défilement des éléments [data-reveal]. Seuls ceux encore sous l'écran sont
 * masqués puis révélés, une seule fois ; les autres ne bougent pas.
 */
export function initReveal(root = document) {
  if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;

  const observer = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        entry.target.classList.add("is-visible");
        observer.unobserve(entry.target);
      }
    },
    { rootMargin: "0px 0px -8% 0px" },
  );

  root.querySelectorAll("[data-reveal]").forEach((element) => {
    if (element.getBoundingClientRect().top < window.innerHeight) return;
    // Éléments voisins : ils arrivent l'un après l'autre (3 au plus)
    const siblings = [...element.parentElement.children].filter((child) => child.hasAttribute("data-reveal"));
    element.style.setProperty("--order", Math.min(siblings.indexOf(element), 3));
    element.classList.add("reveal");
    observer.observe(element);
  });
}
