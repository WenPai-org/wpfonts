/* WindA11y v1.0: Zero-Dependency Accessibility Clarity Toggle (<1 KB)
 * Boosts stroke clarity via Windfonts VF (wght 500 + opsz 12 / GRAD +40) with 0px layout reflow.
 */
(function (root) {
  "use strict";
  const KEY = "wf_a11y_clarity_v1";

  function apply(enabled) {
    const el = document.documentElement;
    if (enabled) el.setAttribute("data-wf-a11y", "clarity");
    else el.removeAttribute("data-wf-a11y");
    try {
      localStorage.setItem(KEY, enabled ? "1" : "0");
    } catch (_e) {}
    document.querySelectorAll("[data-wf-a11y-toggle]").forEach((btn) => {
      btn.setAttribute("aria-pressed", enabled ? "true" : "false");
      btn.classList.toggle("is-active", enabled);
    });
  }

  function isEnabled() {
    try {
      return localStorage.getItem(KEY) === "1";
    } catch (_e) {
      return false;
    }
  }

  function toggle() {
    apply(!isEnabled());
  }

  root.WindA11y = { apply, isEnabled, toggle };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => apply(isEnabled()));
  } else {
    apply(isEnabled());
  }
})(window);
