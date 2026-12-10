/* Student appointment booking: loads live slots from the server (which enforces all rules again on submit). */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const dateEl = document.getElementById('apptDate');
    const box = document.getElementById('slotBox');
    if (!dateEl || !box) return;
    const fService = document.getElementById('fService');
    const fStart = document.getElementById('fStart');
    const fSummary = document.getElementById('fSummary');
    const fSubmit = document.getElementById('fSubmit');
    const resWrap = document.getElementById('resourceWrap');
    const fRes = document.getElementById('fResource');
    const esc = window.LMS.esc;

    const service = () => document.querySelector('input[name="service_pick"]:checked');

    async function load() {
      const s = service();
      fStart.value = ''; fSubmit.disabled = true; fSummary.textContent = 'No slot selected.'; resWrap.hidden = true;
      if (!s) { box.innerHTML = '<span class="text-muted small">Select a service.</span>'; return; }
      const max = new Date(); max.setDate(max.getDate() + parseInt(s.dataset.maxDays || '30', 10));
      dateEl.max = max.toISOString().slice(0, 10);
      fService.value = s.value;
      box.innerHTML = '<span class="spinner-border spinner-border-sm text-secondary"></span> <span class="small text-muted">Loading available times…</span>';
      const data = await window.LMS.fetchJson(`/student/api/slots?service=${encodeURIComponent(s.value)}&date=${encodeURIComponent(dateEl.value)}`);
      if (!data.ok) { box.innerHTML = `<span class="text-danger small">${esc(data.message || 'Could not load slots.')}</span>`; return; }
      if (!data.slots.length) {
        box.innerHTML = `<span class="text-muted small"><i class="bi bi-calendar-x me-1"></i>${esc(data.closed || 'No available times on this date. The library may be closed, fully booked, or outside the booking window.')}</span>`;
        return;
      }
      box.innerHTML = '';
      data.slots.forEach((slot) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-sm btn-outline-primary';
        const spots = slot.resources.reduce((n, r) => n + r.remaining, 0);
        b.innerHTML = `${esc(slot.label)} <span class="badge text-bg-light ms-1">${spots}</span>`;
        b.title = `${spots} spot(s) left`;
        b.addEventListener('click', () => {
          box.querySelectorAll('button').forEach((x) => x.classList.replace('btn-primary', 'btn-outline-primary'));
          b.classList.replace('btn-outline-primary', 'btn-primary');
          fStart.value = slot.start;
          fRes.innerHTML = '<option value="">Any available</option>' + slot.resources.map((r) => `<option value="${r.id}">${esc(r.name)} (${r.remaining} left)</option>`).join('');
          resWrap.hidden = slot.resources.length < 2;
          fSummary.innerHTML = `<i class="bi bi-calendar-check me-1"></i><strong>${esc(dateEl.value)}</strong>, ${esc(slot.label)}`;
          fSubmit.disabled = false;
        });
        box.appendChild(b);
      });
    }

    document.querySelectorAll('input[name="service_pick"]').forEach((r) => r.addEventListener('change', load));
    dateEl.addEventListener('change', load);
    load();
  });
})();
