// Dernières publications sur l'accueil. Le bloc reste masqué s'il n'y en a pas.

// --- Import ---
import { initFaq } from "./modules/faq.js?v=20261229";
import { api } from "./modules/api.js?v=20261229";
import { renderPosts } from "./modules/posts.js?v=20261229";

initFaq();

const section = document.querySelector("#home-news");

api("posts.php?categories=actus,devlog")
  .then(({ posts }) => {
    if (!posts.length) return;
    renderPosts(section.querySelector(".news-list"), posts.slice(0, 3), { showCategory: true });
    section.hidden = false;
  })
  .catch(() => {});
