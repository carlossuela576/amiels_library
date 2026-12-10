/* Stocktake scanning: posts each code via fetch and prepends the result without reloading. */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('scanForm');
    if (!form) return;
    const code = form.querySelector('#code');
    const feed = document.getElementById('scanFeed');
    const rows = document.getElementById('scanRows');
    const count = document.getElementById('scanCount');
    const esc = window.LMS.esc;
    const colors = { verified: 'success', duplicate: 'secondary', damaged: 'danger', wrong_location: 'warning', unexpected_status: 'warning', not_found_in_system: 'danger' };
    let busy = false;
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (busy || !code.value.trim()) return;
      busy = true;
      const body = new URLSearchParams(new FormData(form));
      const data = await window.LMS.fetchJson(form.action, { method: 'POST', body, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
      busy = false;
      const cls = data.ok ? (colors[data.result] || 'secondary') : 'danger';
      feed.innerHTML = `<div class="alert alert-${cls} py-2 mb-0">${esc(data.message || 'Error')}</div>`;
      if (data.ok) {
        const tr = document.createElement('tr');
        const t = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        tr.innerHTML = `<td class="font-monospace small">${esc(data.barcode)}</td><td class="small">${esc(data.title || '—')}</td><td><span class="badge text-bg-${cls}">${esc(data.result.replace(/_/g, ' '))}</span></td><td class="small">${esc(t)}</td>`;
        rows.prepend(tr);
        if (data.result !== 'duplicate') count.textContent = String(parseInt(count.textContent, 10) + 1);
      }
      code.value = '';
      form.querySelector('#note').value = '';
      form.querySelector('#damaged').checked = false;
      code.focus();
    });
  });
})();
