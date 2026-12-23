// --- Import ---
import { api } from "./modules/api.js?v=20261223";
import { renderPosts } from "./modules/posts.js?v=20261223";

// --- Init ---
const lists = {
  actus: document.querySelector("#actus-list"),
  devlog: document.querySelector("#devlog-list"),
};

api("posts.php?categories=actus,devlog")
  .then(({ posts }) => {
    for (const [category, list] of Object.entries(lists)) {
      const categoryPosts = posts.filter((post) => post.category === category);
      if (categoryPosts.length) {
        renderPosts(list, categoryPosts);
      } else {
        showMessage(list, "Aucune publication pour le moment.");
      }
    }
  })
  .catch(() => {
    for (const list of Object.values(lists)) {
      showMessage(list, "Impossible de charger les publications. Réessayez plus tard.");
    }
  })
  .finally(() => {
    for (const list of Object.values(lists)) list.removeAttribute("aria-busy");
  });

/** Remplace les squelettes de chargement par un message. */
function showMessage(list, text) {
  const message = document.createElement("p");
  message.className = "empty-state";
  message.textContent = text;
  list.replaceChildren(message);
}
