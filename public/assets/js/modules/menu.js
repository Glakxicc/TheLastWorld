/** Menu des petits écrans : ouverture, fermeture au clic dehors et avec Échap. */
export function initMenu() {
  const toggle = document.querySelector(".nav-toggle");
  const menu = document.querySelector(".navlink");
  if (!toggle || !menu) return;

  const label = toggle.querySelector(".nav-toggle-label");
  const setOpen = (open) => {
    toggle.setAttribute("aria-expanded", String(open));
    label.textContent = open ? "Fermer" : "Menu";
    menu.classList.toggle("is-open", open);
  };
  const isOpen = () => toggle.getAttribute("aria-expanded") === "true";

  toggle.addEventListener("click", () => setOpen(!isOpen()));
  document.addEventListener("click", (event) => {
    if (isOpen() && !event.target.closest(".navbar")) setOpen(false);
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && isOpen()) {
      setOpen(false);
      toggle.focus();
    }
  });
}
