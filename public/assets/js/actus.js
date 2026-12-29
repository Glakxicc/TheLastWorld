// --- Import ---
import { api } from "./modules/api.js?v=20261229";
import { renderPosts } from "./modules/posts.js?v=20261229";

// --- Variable ---
const list = document.querySelector("#posts-list");
const filter = document.querySelector("#posts-filter");
const marker = filter.querySelector(".filter-marker");
const buttons = [...filter.querySelectorAll("button")];
const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

let posts = [];
let current = "all";

// --- Init ---
api("posts.php?categories=actus,devlog")
  .then((data) => {
    posts = data.posts;
    filter.hidden = false;
    select(current);
  })
  .catch(() => showMessage("Impossible de charger les publications. Réessayez plus tard."))
  .finally(() => list.removeAttribute("aria-busy"));

// --- EventListener ---
buttons.forEach((button) => {
  button.addEventListener("click", () => {
    if (button.dataset.filter === current) return;
    select(button.dataset.filter);
    // Le changement est aussi annoncé aux lecteurs d'écran
    const count = current === "all" ? posts.length : posts.filter((post) => post.category === current).length;
    document.querySelector("#posts-count").textContent = `${count} publication${count > 1 ? "s" : ""}`;
    if (!reduceMotion.matches) {
      list.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200, easing: "ease-out" });
    }
  });
});

window.addEventListener("resize", placeMarker);
document.fonts?.ready.then(placeMarker);

/** Affiche une catégorie et déplace le repère du filtre. */
function select(category) {
  current = category;
  buttons.forEach((button) => button.setAttribute("aria-pressed", String(button.dataset.filter === category)));
  placeMarker();

  const visible = category === "all" ? posts : posts.filter((post) => post.category === category);
  if (visible.length) {
    renderPosts(list, visible, { showCategory: true });
  } else {
    showMessage("Aucune publication pour le moment.");
  }
}

function placeMarker() {
  const active = buttons.find((button) => button.dataset.filter === current);
  marker.style.width = `${active.offsetWidth}px`;
  marker.style.transform = `translateX(${active.offsetLeft}px)`;
  // Première mise en place sans animation, les suivantes glissent
  requestAnimationFrame(() => marker.classList.add("is-ready"));
}

/** Remplace la liste (ou les squelettes de chargement) par un message. */
function showMessage(text) {
  const message = document.createElement("p");
  message.className = "empty-state";
  message.textContent = text;
  list.replaceChildren(message);
}
