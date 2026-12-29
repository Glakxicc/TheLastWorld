const DURATION = 350;
const EASING = "cubic-bezier(0.4, 0, 0.2, 1)";
const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

/**
 * Questions fréquentes : la réponse se déplie et se replie en douceur. Un clic en plein
 * mouvement repart de la hauteur affichée. Sans JavaScript, <details> s'ouvre normalement.
 */
export function initFaq() {
  document.querySelectorAll(".faq details").forEach((details) => {
    const summary = details.querySelector("summary");
    const answer = details.querySelector("p");
    let animations = [];
    let expanded = details.open;

    // Cadre de sélection réservé au clavier : inutile après un clic
    summary.addEventListener("pointerdown", () => summary.classList.add("by-pointer"));
    summary.addEventListener("keydown", () => summary.classList.remove("by-pointer"));
    summary.addEventListener("blur", () => summary.classList.remove("by-pointer"));

    summary.addEventListener("click", (event) => {
      if (reduceMotion.matches) {
        expanded = !details.open;
        details.classList.toggle("is-expanded", expanded);
        return;
      }
      event.preventDefault();

      const startHeight = details.offsetHeight;
      const startOpacity = details.open ? getComputedStyle(answer).opacity : 0;
      animations.forEach((animation) => animation.cancel());

      expanded = !expanded;
      details.classList.toggle("is-expanded", expanded);
      details.open = true;
      const border = details.offsetHeight - details.clientHeight;
      const endHeight = expanded ? details.offsetHeight : summary.offsetHeight + border;

      details.style.overflow = "hidden";
      const options = { duration: DURATION, easing: EASING, fill: "forwards" };
      const current = [
        details.animate({ height: [`${startHeight}px`, `${endHeight}px`] }, options),
        answer.animate({ opacity: [startOpacity, expanded ? 1 : 0] }, options),
      ];
      animations = current;
      current[0].onfinish = () => {
        details.open = expanded;
        details.style.overflow = "";
        current.forEach((animation) => animation.cancel());
        animations = [];
      };
    });
  });
}
