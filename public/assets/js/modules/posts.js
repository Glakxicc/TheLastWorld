// --- Import ---
import { openPostModal } from "./post-modal.js?v=20261229";

const CATEGORY_LABELS = { actus: "Actu", devlog: "DevLog", membres: "Annonce" };

const dateFormat = new Intl.DateTimeFormat("fr-FR", { dateStyle: "long" });
const dateTimeFormat = new Intl.DateTimeFormat("fr-FR", { dateStyle: "long", timeStyle: "short" });

export function formatDate(isoDate) {
  return dateFormat.format(new Date(isoDate));
}

/** Date et heure, à l'heure du visiteur (ex. « 11 octobre 2026 à 14:05 »). */
export function formatDateTime(isoDate) {
  return dateTimeFormat.format(new Date(isoDate));
}

/** Remplace le contenu de `list` par les publications (texte brut, jamais de HTML). */
export function renderPosts(list, posts, { showCategory = false } = {}) {
  list.replaceChildren(...posts.map((post) => createPost(post, showCategory)));
}

function createPost(post, showCategory) {
  const item = document.createElement("article");
  item.className = "news-item";

  const meta = document.createElement("div");
  meta.className = "news-meta";
  if (showCategory) {
    const category = document.createElement("span");
    category.className = "news-category";
    category.textContent = CATEGORY_LABELS[post.category] ?? post.category;
    meta.append(category);
  }
  const date = document.createElement("time");
  date.dateTime = post.created_at;
  date.textContent = formatDate(post.created_at);
  meta.append(date);
  if (post.personal) {
    const badge = document.createElement("span");
    badge.className = "post-badge";
    badge.textContent = "Message personnel";
    meta.append(badge);
  }

  const body = document.createElement("div");
  const title = document.createElement("h3");
  title.textContent = post.title;
  const content = document.createElement("p");
  content.textContent = post.content;

  const seeMore = document.createElement("button");
  seeMore.type = "button";
  seeMore.className = "link-button";
  seeMore.textContent = "Lire la suite";
  seeMore.setAttribute("aria-label", `Lire la suite : ${post.title}`);
  seeMore.addEventListener("click", () => {
    openPostModal(
      {
        title: post.title,
        date: formatDate(post.created_at),
        dateTime: post.created_at,
        content: post.content,
        personal: post.personal,
      },
      item,
    );
  });

  body.append(title, content, seeMore);
  item.append(meta, body);
  return item;
}
