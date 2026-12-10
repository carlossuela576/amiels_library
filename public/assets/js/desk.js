/* Circulation desk: borrower lookup suggestions (server enforces everything on submit). */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const input = document.querySelector('[data-patron-lookup]');
    const box = document.getElementById('patronResults');
    if (!input || !box) return;
    const esc = window.LMS.esc;
    let timer = null;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { box.classList.add('d-none'); return; }
      timer = setTimeout(async () => {
        const data = await window.LMS.fetchJson('/admin/api/patron?q=' + encodeURIComponent(q));
        if (!data.ok || !data.items.length) { box.classList.add('d-none'); return; }
        box.innerHTML = data.items.map((i) => `<button type="button" class="list-group-item list-group-item-action small" data-v="${esc(i.value)}">${esc(i.label)}</button>`).join('');
        box.classList.remove('d-none');
      }, 200);
    });
    box.addEventListener('click', (e) => {
      const b = e.target.closest('[data-v]');
      if (!b) return;
      input.value = b.dataset.v;
      box.classList.add('d-none');
      input.form.submit();
    });
    document.addEventListener('click', (e) => { if (!box.contains(e.target) && e.target !== input) box.classList.add('d-none'); });
  });
})();
