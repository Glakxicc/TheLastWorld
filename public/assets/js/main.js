// --- Import ---
import { initApplyBar } from "./modules/apply-bar.js?v=20261229";
import { initMenu } from "./modules/menu.js?v=20261229";
import { initReveal } from "./modules/reveal.js?v=20261229";
import { showServerStatus } from "./modules/server-status.js?v=20261229";

// --- Init ---
initMenu();
initReveal();
initApplyBar();
showServerStatus();
