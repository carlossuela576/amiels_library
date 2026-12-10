/* Amiel's Library — front-end behaviour (no inline scripts: CSP script-src 'self'). */
(function () {
  'use strict';
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  window.LMS = {
    csrf,
    esc,
    async fetchJson(url, opts = {}) {
      const res = await fetch(url, {
        credentials: 'same-origin',
        ...opts,
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf, ...(opts.headers || {}) },
      });
      let data = {};
      try { data = await res.json(); } catch (e) { data = { ok: false, message: 'Unexpected server response.' }; }
      if (!res.ok && data.ok === undefined) data.ok = false;
      return data;
    },
    toast(message, type = 'success') {
      let box = $('.toast-container');
      if (!box) { box = document.createElement('div'); box.className = 'toast-container position-fixed top-0 end-0 p-3'; document.body.appendChild(box); }
      const icon = { success: 'check-circle-fill', danger: 'exclamation-octagon-fill', warning: 'exclamation-triangle-fill', info: 'info-circle-fill' }[type] || 'info-circle-fill';
      const el = document.createElement('div');
      el.className = `toast align-items-center text-bg-${type} border-0`;
      el.setAttribute('role', 'alert');
      el.innerHTML = `<div class="d-flex"><div class="toast-body"><i class="bi bi-${icon} me-2"></i>${esc(message)}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>`;
      box.appendChild(el);
      new bootstrap.Toast(el, { delay: type === 'danger' ? 8000 : 5000 }).show();
    },
  };

  document.addEventListener('DOMContentLoaded', () => {
    // Flash messages → toasts
    $$('script[type="application/json"].flash-data').forEach((s) => {
      try { JSON.parse(s.textContent).forEach((f) => LMS.toast(f.message, f.type)); } catch (e) { /* ignore */ }
    });

    // Sidebar toggle (mobile)
    $$('[data-toggle-sidebar]').forEach((b) => b.addEventListener('click', () => document.body.classList.toggle('sidebar-open')));
    $('.sidebar-backdrop')?.addEventListener('click', () => document.body.classList.remove('sidebar-open'));

    // Password visibility toggles
    $$('[data-toggle-password]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const input = document.getElementById(btn.dataset.togglePassword);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.innerHTML = `<i class="bi bi-eye${show ? '-slash' : ''}"></i>`;
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      });
    });

    // Confirmation modal for any form with data-confirm
    const modalEl = $('#confirmModal');
    let pendingForm = null;
    if (modalEl) {
      const modal = new bootstrap.Modal(modalEl);
      document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') return;
        e.preventDefault();
        pendingForm = form;
        $('#confirmModalBody', modalEl).textContent = form.dataset.confirm;
        const reasonWrap = $('#confirmReasonWrap', modalEl);
        const reason = $('#confirmReason', modalEl);
        const needsReason = form.dataset.reason !== undefined;
        reasonWrap.classList.toggle('d-none', !needsReason);
        reason.value = '';
        reason.required = needsReason && form.dataset.reason !== 'optional';
        $('#confirmReasonLabel', modalEl).textContent = form.dataset.reasonLabel || (form.dataset.reason && form.dataset.reason !== 'optional' ? form.dataset.reason : 'Reason');
        const okBtn = $('#confirmModalOk', modalEl);
        okBtn.className = 'btn ' + (form.dataset.confirmClass || 'btn-primary');
        okBtn.textContent = form.dataset.confirmText || 'Confirm';
        modal.show();
        if (needsReason) setTimeout(() => reason.focus(), 300);
      });
      $('#confirmModalOk', modalEl).addEventListener('click', () => {
        if (!pendingForm) return;
        const reason = $('#confirmReason', modalEl);
        if (reason.required && !reason.value.trim()) { reason.classList.add('is-invalid'); return; }
        reason.classList.remove('is-invalid');
        if (pendingForm.dataset.reason !== undefined) {
          let hidden = pendingForm.querySelector('input[name="reason"]');
          if (!hidden) { hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = 'reason'; pendingForm.appendChild(hidden); }
          hidden.value = reason.value.trim();
        }
        pendingForm.dataset.confirmed = '1';
        modal.hide();
        pendingForm.requestSubmit ? pendingForm.requestSubmit() : pendingForm.submit();
      });
    }

    // Loading state on submit (prevents double submission)
    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (e.defaultPrevented || form.dataset.noLoading !== undefined) return;
      const btn = form.querySelector('button[type="submit"]:not([formaction]), button:not([type])');
      if (btn && !btn.disabled) {
        setTimeout(() => {
          btn.disabled = true;
          btn.dataset.original = btn.innerHTML;
          btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + btn.innerHTML;
        }, 0);
      }
    });

    // Auto-submit selects in filter bars
    $$('select[data-auto]').forEach((s) => s.addEventListener('change', () => s.form.submit()));

    // Data tables (client-side sort/search) for moderately sized tables
    if (window.simpleDatatables) {
      $$('table.datatable').forEach((t) => {
        if (t.tBodies[0] && t.tBodies[0].rows.length > 0 && !t.querySelector('td[colspan]')) {
          new simpleDatatables.DataTable(t, { perPage: 25, perPageSelect: [10, 25, 50, 100], searchable: t.dataset.search !== 'false', labels: { placeholder: 'Filter…' } });
        }
      });
    }

    // Catalogue autocomplete
    $$('[data-autocomplete]').forEach((input) => {
      const wrap = input.parentElement;
      wrap.style.position = 'relative';
      let menu = null; let timer = null; let idx = -1;
      const close = () => { menu?.remove(); menu = null; idx = -1; };
      input.setAttribute('autocomplete', 'off');
      input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) { close(); return; }
        timer = setTimeout(async () => {
          const data = await LMS.fetchJson('/api/suggest?q=' + encodeURIComponent(q));
          close();
          if (!data.items || !data.items.length) return;
          menu = document.createElement('div');
          menu.className = 'autocomplete-menu';
          menu.innerHTML = data.items.map((b) => `<a href="/catalog/${b.id}"><div>${esc(b.title)}</div><small>${esc(b.authors || '')}</small></a>`).join('');
          wrap.appendChild(menu);
        }, 200);
      });
      input.addEventListener('keydown', (e) => {
        if (!menu) return;
        const links = $$('a', menu);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          idx = (idx + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
          links.forEach((l, i) => l.classList.toggle('active', i === idx));
        } else if (e.key === 'Enter' && idx >= 0) { e.preventDefault(); links[idx].click(); }
        else if (e.key === 'Escape') close();
      });
      document.addEventListener('click', (e) => { if (!wrap.contains(e.target)) close(); });
    });

    // Charts (data embedded as JSON scripts)
    if (window.Chart) {
      Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
      Chart.defaults.color = '#5b6675';
      $$('canvas[data-chart]').forEach((c) => {
        const src = document.getElementById(c.dataset.chart);
        if (!src) return;
        try { new Chart(c, JSON.parse(src.textContent)); } catch (e) { console.error(e); }
      });
    }

    // Print buttons
    $$('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

    // Autofocus scan inputs
    $('[data-autofocus]')?.focus();

    // Notification bell: mark all read
    $$('[data-mark-read]').forEach((b) => b.addEventListener('click', async (e) => {
      e.preventDefault();
      await LMS.fetchJson('/notifications/read', { method: 'POST' });
      $$('.notif-count').forEach((x) => x.remove());
      $$('.notif-item.unread').forEach((x) => x.classList.remove('unread'));
    }));

    // Show/hide dependent inputs, e.g. return outcome → damage charge
    $$('[data-show-when]').forEach((el) => {
      const [name, values] = el.dataset.showWhen.split('=');
      const inputs = $$(`[name="${name}"]`);
      const update = () => {
        const checked = inputs.find((i) => (i.type === 'radio' ? i.checked : true));
        el.classList.toggle('d-none', !values.split(',').includes(checked ? checked.value : ''));
      };
      inputs.forEach((i) => i.addEventListener('change', update));
      update();
    });
  });
})();
