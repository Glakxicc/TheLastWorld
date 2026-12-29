// --- Import ---
import { api, API_BASE } from "./modules/api.js?v=20261229";
import { discordIdError, groupDigits } from "./modules/inline-check.js?v=20261229";

// --- Variable ---
const form = document.querySelector("#whitelist-form");
const steps = [...form.querySelectorAll(".form-step")];
const submitBtn = document.querySelector("#send-form");
const backBtn = document.querySelector("#form-back");
const alertBox = document.querySelector("#form-alert");
const progressLabel = document.querySelector("#progress-label");
const progressBar = document.querySelector("#progress-bar");
const discordId = form.elements.discord_id;
const loginLink = document.querySelector("#login");
const loginMessage = document.querySelector("#login-message");
const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

const LOGIN_MESSAGES = {
  "non-whitelist": "Ce compte Discord n'est pas encore whitelisté par le staff.",
  annulee: "Connexion annulée.",
  erreur: "La connexion avec Discord a échoué, réessayez.",
  "erreur-session": "Session expirée pendant la connexion : autorisez les cookies puis réessayez.",
  "erreur-discord": "Discord a refusé la connexion. Prévenez le staff si cela continue.",
  "erreur-serveur": "Le site rencontre un problème. Prévenez le staff si cela continue.",
  indisponible: "La connexion n'est pas encore disponible.",
};

// Contrôles propres à certains champs : message d'erreur, ou "" si la valeur est bonne
const RULES = {
  discord_id: discordIdError,
  age_irl: (value) => (/^\d{1,3}$/.test(value) && Number(value) <= 120 ? "" : "Écrivez votre âge en chiffres, par exemple 18."),
  age_character: (value) => (/^\d{1,4}$/.test(value) ? "" : "Écrivez l'âge en chiffres, par exemple 34."),
};

// Champ laissé vide : dire quoi écrire
const EMPTY = {
  discord: "Écrivez votre pseudo Discord.",
  age_irl: "Écrivez votre âge.",
  discord_id: "Collez votre identifiant Discord.",
  first_name: "Écrivez le prénom du personnage.",
  last_name: "Écrivez le nom du personnage.",
  age_character: "Écrivez l'âge du personnage.",
  rp_born: "Écrivez son lieu de naissance.",
  rp_experience: "Décrivez votre expérience du RP, même si vous débutez.",
  rp_story: "Racontez l'histoire du personnage.",
};

let step = 0;
let animation;

// --- Connexion ---
loginLink.href = `${API_BASE}/api/auth/login.php`;

const loginResult = new URLSearchParams(window.location.search).get("connexion");
if (LOGIN_MESSAGES[loginResult]) {
  loginMessage.textContent = LOGIN_MESSAGES[loginResult];
  loginMessage.hidden = false;
  loginMessage.scrollIntoView({ block: "center" });
  history.replaceState(null, "", window.location.pathname);
}

api("me.php")
  .then(({ loggedIn }) => {
    if (loggedIn) {
      loginLink.textContent = "Ouvrir mon espace";
      loginLink.href = "./dashboard.html";
    }
  })
  .catch(() => {});

// --- Champs ---
const fields = [...form.querySelectorAll(".input-box :is(input, textarea)")];

fields.forEach((input) => {
  const counter = document.querySelector(`#${input.id}-count`);
  const updateCounter = () => {
    if (counter) counter.textContent = `${input.value.length.toLocaleString("fr-FR")} / 1 024 caractères`;
  };
  updateCounter();

  input.addEventListener("input", () => {
    if (input === discordId) groupDigits(input);
    updateCounter();
    // Le vert arrive dès que c'est bon ; l'erreur attend que la personne quitte le champ
    const error = fieldError(input);
    setValid(input, !error);
    if (!error) setError(input, "");
  });

  input.addEventListener("blur", () => {
    if (input.value.trim()) setError(input, fieldError(input));
  });
});

function fieldError(input) {
  const value = input.value.trim();
  if (!value) return EMPTY[input.name];
  return RULES[input.name]?.(value) ?? "";
}

function setError(input, message) {
  const error = document.querySelector(`#${input.id}-error`);
  error.textContent = message;
  error.hidden = !message;
  input.closest(".input-box").classList.toggle("is-invalid", Boolean(message));
  input.setAttribute("aria-invalid", String(Boolean(message)));
}

function setValid(input, valid) {
  input.closest(".input-box").classList.toggle("is-valid", valid);
}

/** Affiche les erreurs d'une étape et va à la première. Retourne true si tout est bon. */
function checkStep(index) {
  let first;
  steps[index].querySelectorAll(".input-box :is(input, textarea)").forEach((input) => {
    const error = fieldError(input);
    setError(input, error);
    setValid(input, !error);
    if (error) first ??= input;
  });
  first?.focus();
  return !first;
}

// --- Étapes ---
function goTo(index) {
  const direction = index > step ? 1 : -1;
  step = index;
  steps.forEach((element, i) => {
    element.hidden = i !== step;
  });

  const isLast = step === steps.length - 1;
  progressLabel.textContent = `Étape ${step + 1} sur ${steps.length}`;
  progressBar.style.transform = `scaleX(${(step + 1) / steps.length})`;
  submitBtn.textContent = isLast ? "Envoyer ma candidature" : "Continuer";
  backBtn.hidden = step === 0;
  alertBox.hidden = true;

  // On avance : l'étape arrive de la droite. On revient : de la gauche.
  animation?.cancel();
  if (!reduceMotion.matches) {
    animation = steps[step].animate(
      [
        { opacity: 0, transform: `translateX(${direction * 48}px)` },
        { opacity: 1, transform: "none" },
      ],
      { duration: 300, easing: "cubic-bezier(0.2, 0.8, 0.2, 1)" },
    );
  }
  document.querySelector("#form-zone").scrollIntoView({ block: "start" });
  steps[step].querySelector("legend").focus({ preventScroll: true });
}

backBtn.addEventListener("click", () => goTo(step - 1));

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (submitBtn.disabled || !checkStep(step)) return;
  if (step < steps.length - 1) {
    goTo(step + 1);
    return;
  }

  const payload = Object.fromEntries([...new FormData(form)].map(([key, value]) => [key, value.trim()]));
  payload.discord_id = payload.discord_id.replace(/\s/g, "");
  payload.staff = form.elements.staff.checked;
  payload.illegal = form.elements.illegal.checked;

  submitBtn.disabled = true;
  submitBtn.textContent = "Envoi en cours…";
  alertBox.hidden = true;
  try {
    await api("formulaire.php", { method: "POST", body: payload });
    showDone(payload.discord);
  } catch (err) {
    alertBox.textContent = `${err.message} Vos réponses sont toujours là.`;
    alertBox.hidden = false;
  } finally {
    submitBtn.disabled = false;
    submitBtn.textContent = "Envoyer ma candidature";
  }
});

/** Le formulaire laisse la place à la confirmation, sans recharger la page. */
function showDone(username) {
  const done = document.querySelector("#form-done");
  document.querySelector("#done-name").textContent = username;
  document.querySelector("#form-zone").hidden = true;
  form.reset();
  done.hidden = false;
  if (!reduceMotion.matches) {
    done.animate(
      [
        { opacity: 0, transform: "translateY(24px)" },
        { opacity: 1, transform: "none" },
      ],
      { duration: 400, easing: "cubic-bezier(0.2, 0.8, 0.2, 1)" },
    );
  }
  done.scrollIntoView({ block: "center" });
  done.querySelector("h2").focus({ preventScroll: true });
}
