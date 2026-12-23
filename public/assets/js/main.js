// --- Import ---
import { showDesktopOnlyNotice } from "./modules/desktop-only.js?v=20261223";
import { showServerStatus } from "./modules/server-status.js?v=20261223";

// --- Init ---
if (window.matchMedia("(max-width: 768px)").matches) {
  showDesktopOnlyNotice();
}
showServerStatus();
