// --- Import ---
import { api } from "./modules/api.js?v=20261229";
import { inlineCheck } from "./modules/inline-check.js?v=20261229";
import { renderChecklist, renderMinecraft } from "./modules/minecraft-card.js?v=20261229";
import { formatDate, renderPosts } from "./modules/posts.js?v=20261229";
import { initStaffPanel } from "./modules/staff-panel.js?v=20261229";
import { toast } from "./modules/toast.js?v=20261229";

// --- Variable ---
const avatar = document.querySelector("#player-avatar");
const displayName = document.querySelector("#player-name");
const username = document.querySelector("#player-username");
const rankBadge = document.querySelector("#player-rank");
const whitelistInfo = document.querySelector("#whitelist-info");
const logoutBtn = document.querySelector("#logout");
const characterForm = document.querySelector("#character-form");
const saveBtn = document.querySelector("#save-character");
const profileForm = document.querySelector("#profile-form");
const saveProfileBtn = document.querySelector("#save-profile");
const linkForm = document.querySelector("#link-form");
const linkBtn = document.querySelector("#link-submit");
const unlinkBtn = document.querySelector("#unlink-minecraft");
const serverAddress = document.querySelector("#server-address");
const copyAddressBtn = document.querySelector("#copy-address");
const newsList = document.querySelector("#members-news");
const staffPanel = document.querySelector("#staff-panel");

const required = (message) => (value) => (value ? "" : message);
const checkCharacter = inlineCheck(characterForm, {
  first_name: required("Écrivez le prénom du personnage."),
  last_name: required("Écrivez le nom du personnage."),
  age_character: (value) => (/^\d{1,4}$/.test(value) ? "" : "Écrivez l'âge en chiffres, par exemple 34."),
  rp_born: required("Écrivez le lieu de naissance."),
  rp_experience: required("Décrivez votre expérience RP."),
  rp_story: required("Racontez l'histoire du personnage."),
});
const checkProfile = inlineCheck(profileForm, {
  // Facultatif : vide, le lien est simplement retiré
  skin_url: (value) =>
    !value || (/^https:\/\/\S+$/.test(value) && URL.canParse(value)) ? "" : "Collez l'adresse complète, qui commence par https://.",
});
const checkLink = inlineCheck(linkForm, {
  code: (value) =>
    value.replace(/[\s-]/g, "").length === 6 ? "" : "Il faut les 6 caractères affichés par le serveur Minecraft.",
});

// --- Init ---
init();

async function init() {
  let me;
  try {
    me = await api("me.php");
  } catch (err) {
    toast(`${err.message} Rechargez la page pour réessayer.`, "error", 6000);
    return;
  }

  if (!me.loggedIn) {
    window.location.replace("./joinus.html");
    return;
  }

  renderPlayer(me.player);
  renderRank(me.rank);
  document.body.classList.remove("loading");
  document.body.removeAttribute("aria-busy");
  loadServerInfo();
  loadNews();
  if (me.isStaff) {
    initStaffPanel(staffPanel);
  }
}

function renderPlayer(player) {
  displayName.textContent = player.displayName;
  username.textContent = `@${player.username}`;
  if (player.avatarUrl) {
    avatar.src = player.avatarUrl;
    avatar.hidden = false;
  }
  whitelistInfo.textContent = player.whitelistedAt
    ? `Whitelisté depuis le ${formatDate(player.whitelistedAt)}`
    : "Whitelisté";

  for (const [key, value] of Object.entries(player.character)) {
    if (characterForm.elements[key]) {
      characterForm.elements[key].value = value;
    }
  }
  renderMinecraft(player);
}

/** Rôle le plus haut du joueur sur le serveur Discord, dans la couleur du rôle. */
function renderRank(rank) {
  rankBadge.hidden = !rank;
  if (!rank) return;
  rankBadge.textContent = rank.name;
  if (rank.color) {
    rankBadge.style.setProperty("--rank-color", rank.color);
  }
}

async function loadServerInfo() {
  try {
    const { address } = await api("status.php");
    serverAddress.textContent = address || "Bientôt disponible";
    copyAddressBtn.hidden = !address;
  } catch {
    serverAddress.textContent = "Indisponible";
  }
}

async function loadNews() {
  try {
    const { posts } = await api("posts.php?categories=membres");
    if (posts.length) {
      renderPosts(newsList, posts);
    } else {
      newsMessage("Aucune annonce pour le moment.");
    }
  } catch {
    newsMessage("Impossible de charger les annonces. Réessayez plus tard.");
  } finally {
    newsList.removeAttribute("aria-busy");
  }
}

function newsMessage(text) {
  const message = document.createElement("p");
  message.className = "hint";
  message.textContent = text;
  newsList.replaceChildren(message);
}

// --- EventListener ---
copyAddressBtn.addEventListener("click", async () => {
  try {
    await navigator.clipboard.writeText(serverAddress.textContent);
    toast("Adresse copiée.", "success", 1300);
  } catch {
    toast("Impossible de copier l'adresse.", "error");
  }
});

logoutBtn.addEventListener("click", async () => {
  try {
    await api("auth/logout.php", { method: "POST", body: {} });
  } finally {
    window.location.href = "./joinus.html";
  }
});

characterForm.addEventListener("submit", async (event) => {
  event.preventDefault();

  const payload = Object.fromEntries(
    [...new FormData(characterForm)].map(([key, value]) => [key, value.trim()]),
  );
  if (!checkCharacter()) return;

  saveBtn.disabled = true;
  try {
    const { player } = await api("character.php", { method: "POST", body: payload });
    renderChecklist(player);
    toast("Fiche personnage enregistrée.", "success");
  } catch (err) {
    if (err.status === 401) {
      window.location.replace("./joinus.html");
      return;
    }
    toast(err.message, "error");
  } finally {
    saveBtn.disabled = false;
  }
});

profileForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!checkProfile()) return;

  const payload = { skin_url: profileForm.elements.skin_url.value.trim() };

  saveProfileBtn.disabled = true;
  try {
    const { player } = await api("profile.php", { method: "POST", body: payload });
    renderMinecraft(player);
    toast("Informations enregistrées.", "success");
  } catch (err) {
    if (err.status === 401) {
      window.location.replace("./joinus.html");
      return;
    }
    toast(err.message, "error");
  } finally {
    saveProfileBtn.disabled = false;
  }
});

linkForm.addEventListener("submit", async (event) => {
  event.preventDefault();

  const code = linkForm.elements.code.value.replace(/[\s-]/g, "").toUpperCase();
  if (!checkLink()) return;

  linkBtn.disabled = true;
  try {
    const { player } = await api("minecraft/link.php", { method: "POST", body: { code } });
    linkForm.reset();
    renderMinecraft(player);
    toast(`Compte Minecraft ${player.minecraft.username} lié : vous pouvez rejoindre le serveur.`, "success");
  } catch (err) {
    if (err.status === 401) {
      window.location.replace("./joinus.html");
      return;
    }
    toast(err.message, "error");
  } finally {
    linkBtn.disabled = false;
  }
});

unlinkBtn.addEventListener("click", async () => {
  if (!confirm("Délier votre compte Minecraft ? Vous ne pourrez plus rejoindre le serveur avant de le lier à nouveau.")) {
    return;
  }

  unlinkBtn.disabled = true;
  try {
    const { player } = await api("minecraft/link.php", { method: "DELETE" });
    renderMinecraft(player);
    toast("Compte Minecraft délié.", "success");
  } catch (err) {
    if (err.status === 401) {
      window.location.replace("./joinus.html");
      return;
    }
    toast(err.message, "error");
  } finally {
    unlinkBtn.disabled = false;
  }
});
