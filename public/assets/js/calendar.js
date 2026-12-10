/* Staff appointment calendar (FullCalendar, local bundle). */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const el = document.getElementById('apptCalendar');
    if (!el || !window.FullCalendar) return;
    const cal = new FullCalendar.Calendar(el, {
      initialView: window.innerWidth < 768 ? 'listWeek' : 'timeGridWeek',
      headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek' },
      slotMinTime: '07:00:00', slotMaxTime: '19:00:00', allDaySlot: false, nowIndicator: true, height: 'auto',
      events: el.dataset.feed,
      eventClick: (info) => {
        if (!info.event.id) return;
        const p = info.event.extendedProps;
        window.location.href = '/admin/appointments?view=list&status=' + encodeURIComponent(p.status === 'pending' ? 'pending' : 'all') + '#appt-' + info.event.id;
      },
      eventDidMount: (info) => {
        const p = info.event.extendedProps;
        if (p.resource) info.el.title = `${info.event.title}\n${p.resource} · ${p.status}${p.purpose ? '\n' + p.purpose : ''}`;
      },
    });
    cal.render();
  });
})();
