/**
 * Contrôle d'un formulaire pendant la saisie : le vert arrive dès que c'est bon, l'erreur
 * quand la personne quitte le champ, écrite juste en dessous.
 * `rules` associe le nom d'un champ à une fonction : message d'erreur, ou "" si c'est bon.
 */
export function inlineCheck(form, rules) {
  const checks = Object.entries(rules).map(([name, rule]) => {
    const input = form.elements[name];
    const box = input.closest(".input-box");
    const error = document.createElement("p");
    error.id = `${input.id}-error`;
    error.className = "field-error";
    error.hidden = true;
    error.setAttribute("role", "alert");
    box.append(error);
    input.setAttribute("aria-describedby", error.id);

    const setError = (message) => {
      error.textContent = message;
      error.hidden = !message;
      box.classList.toggle("is-invalid", Boolean(message));
      input.setAttribute("aria-invalid", String(Boolean(message)));
    };
    const setValid = (valid) => box.classList.toggle("is-valid", valid && input.value.trim() !== "");

    input.addEventListener("input", () => {
      const message = rule(input.value.trim());
      setValid(!message);
      if (!message) setError("");
    });
    input.addEventListener("blur", () => {
      if (input.value.trim()) setError(rule(input.value.trim()));
    });
    form.addEventListener("reset", () => {
      setError("");
      setValid(false);
    });

    return () => {
      const message = rule(input.value.trim());
      setError(message);
      setValid(!message);
      return message ? input : null;
    };
  });

  /** Affiche toutes les erreurs et va à la première. Retourne true si tout est bon. */
  return () => {
    const first = checks.map((check) => check()).find(Boolean);
    first?.focus();
    return !first;
  };
}

/** Identifiant Discord : message d'erreur, ou "" s'il est bon. */
export function discordIdError(value) {
  const digits = value.replace(/\s/g, "");
  if (!/^\d*$/.test(digits)) return "L'identifiant ne contient que des chiffres. Ce n'est pas le pseudo.";
  return /^\d{17,20}$/.test(digits) ? "" : `Il faut 17 à 20 chiffres, il y en a ${digits.length}.`;
}

/** 123456789012345678 → 123 456 789 012 345 678, sans déplacer le curseur de saisie. */
export function groupDigits(input) {
  const raw = input.value;
  if (/[^\d\s]/.test(raw)) return; // l'erreur sera expliquée sous le champ
  const digitsBefore = raw.slice(0, input.selectionStart).replace(/\s/g, "").length;
  const grouped = raw.replace(/\s/g, "").slice(0, 20).replace(/(\d{3})(?=\d)/g, "$1 ");
  if (grouped === raw) return;

  input.value = grouped;
  let position = 0;
  for (let seen = 0; position < grouped.length && seen < digitsBefore; position++) {
    if (grouped[position] !== " ") seen++;
  }
  input.setSelectionRange(position, position);
}
