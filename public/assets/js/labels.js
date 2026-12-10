/* Label sheet: print button (no inline handlers under CSP). */
document.querySelectorAll('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));
