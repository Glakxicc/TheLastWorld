// --- Import ---
import { api } from "./api.js?v=20261229";

/**
 * Statut choisi par le staff (/statut sur Discord) dans les éléments [data-server-status],
 * et nombre de joueurs connectés dans [data-player-count]. Tout passe par l'API du site :
 * le navigateur du visiteur ne contacte aucun service tiers.
 */
export async function showServerStatus() {
  const targets = document.querySelectorAll("[data-server-status]");
  const counters = document.querySelectorAll("[data-player-count]");
  if (!targets.length && !counters.length) return;

  try {
    const { status, players } = await api("status.php");
    targets.forEach((target) => {
      target.textContent = status === "closed" ? "Serveur fermé" : "Serveur ouvert";
      target.dataset.serverStatus = status;
      target.hidden = false;
    });
    counters.forEach((counter) => {
      counter.textContent = players ? `${players.online} / ${players.max}` : "indisponible";
      // Serveur fermé : le nombre de joueurs n'a pas de sens
      counter.parentElement.hidden = status === "closed";
    });
  } catch {
    counters.forEach((counter) => {
      counter.textContent = "indisponible";
    });
  }
}
