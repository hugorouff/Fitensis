(() => {
    'use strict';
    const calendar = document.querySelector('[data-coaching-calendar]');
    if (calendar) {
        document.querySelectorAll('.flash.booking-success').forEach(notice => {
            notice.setAttribute('role', 'status');
            notice.setAttribute('aria-live', 'polite');
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'coach-notice-close';
            close.setAttribute('aria-label', 'Fermer la notification');
            close.textContent = '×';
            close.addEventListener('click', () => notice.remove());
            notice.append(close);
            window.setTimeout(() => notice.remove(), 15000);
        });
        if (window.location.hash === '#calendrier-coaching') {
            const error = document.querySelector('.flash.error');
            if (error) {
                error.scrollIntoView({block: 'center'});
            }
        }
    }

    document.querySelectorAll('[data-booking-preferences]').forEach(fields => {
        const boxes = [...fields.querySelectorAll('input[name="requested_muscles[]"]')];
        const toggle = fields.querySelector('[data-select-muscles]');
        toggle.addEventListener('click', () => {
            const select = boxes.some(box => !box.checked);
            boxes.forEach(box => { box.checked = select; });
        });
    });

    const planner = document.querySelector('[data-coach-planner]');
    if (planner) {
        const list = planner.querySelector('[data-coach-exercises]');
        const template = planner.querySelector('[data-coach-exercise-template]');
        const add = planner.querySelector('[data-coach-add]');
        let next = list.querySelectorAll('[data-coach-exercise]').length;
        function refresh() {
            const rows = [...list.querySelectorAll('[data-coach-exercise]')];
            add.disabled = rows.length >= 20;
            rows.forEach(row => row.querySelector('[data-coach-remove]').disabled = rows.length <= 1);
        }
        add.addEventListener('click', () => {
            if (list.querySelectorAll('[data-coach-exercise]').length >= 20) return;
            const row = template.content.cloneNode(true);
            row.querySelectorAll('[name]').forEach(input => input.name = input.name.replace('__INDEX__', String(next)));
            next++;
            list.append(row);
            refresh();
        });
        list.addEventListener('click', e => {
            const button = e.target.closest('[data-coach-remove]');
            if (button && list.querySelectorAll('[data-coach-exercise]').length > 1) {
                button.closest('[data-coach-exercise]').remove();
                refresh();
            }
        });
        let timer, sequence = 0;
        list.addEventListener('input', e => {
            if (!e.target.matches('input[name$="[name]"]')) return;
            clearTimeout(timer);
            const q = e.target.value.trim(), current = ++sequence;
            if (q.length < 2) return;
            timer = setTimeout(async () => {
                try {
                    const groups = [...planner.querySelectorAll('input[name="muscles[]"]:checked')].map(box => box.value);
                    // The existing catalogue API accepts one muscle per request.
                    // Use a single bounded request, then filter the returned catalogue locally.
                    const params = new URLSearchParams({search: q, limit: groups.length > 1 ? '500' : '12'});
                    if (groups.length === 1) params.set('muscle', groups[0]);
                    const response = await fetch('/api/exercises?' + params);
                    if (!response.ok) return;
                    const payload = await response.json();
                    if (current !== sequence) return;
                    const datalist = document.getElementById('coach-exercise-list');
                    datalist.replaceChildren();
                    const matches = (payload.data || []).filter(exercise => !groups.length || groups.some(group => exercise.primaryGroup === group || (exercise.secondaryGroups || []).includes(group)));
                    for (const exercise of matches.slice(0, 20)) {
                        const option = document.createElement('option');
                        option.value = exercise.name_fr || exercise.name;
                        datalist.append(option);
                    }
                } catch (_) {}
            }, 300);
        });
        refresh();
    }

})();
