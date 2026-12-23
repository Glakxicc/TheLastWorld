// --- Import ---
import { api } from "./api.js?v=20261223";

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
    const { status, label, players } = await api("status.php");
    targets.forEach((target) => {
      target.textContent = `Serveur ${label}`;
      target.dataset.serverStatus = status;
      target.hidden = false;
    });
    counters.forEach((counter) => {
      counter.textContent = players ? `${players.online} / ${players.max} 🟢` : "Hors ligne 🔴";
    });
  } catch {
    counters.forEach((counter) => {
      counter.textContent = "Indisponible";
    });
  }
}
