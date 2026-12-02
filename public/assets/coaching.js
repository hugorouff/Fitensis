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
        const panel = planner.querySelector('[data-coach-suggestions]');
        const status = panel?.querySelector('[data-coach-suggestion-status]');
        const results = panel?.querySelector('[data-coach-suggestion-results]');
        const datalist = document.getElementById('coach-exercise-list');
        const selected = () => [...planner.querySelectorAll('input[name="muscles[]"]:checked')];
        const exerciseName = exercise => String(exercise.name_fr || exercise.name || '').trim();
        async function catalogue(group, query, signal) {
            const params = new URLSearchParams({search: query, limit: '16'});
            if (group) {
                params.set('muscle', group);
                params.set('include_secondary', '0');
            }
            const response = await fetch('/api/exercises?' + params, {signal});
            if (!response.ok) throw new Error('Catalogue indisponible');
            const payload = await response.json();
            if (!Array.isArray(payload.data)) throw new Error('Catalogue invalide');
            return payload.data;
        }
        function insertExercise(name) {
            const fields = () => [...list.querySelectorAll('input[name$="[name]"]')];
            let field = fields().find(input => !input.value.trim());
            if (!field && fields().length < 20) {
                add.click();
                field = fields().find(input => !input.value.trim());
            }
            if (!field) {
                status.textContent = 'La séance contient déjà 20 exercices.';
                return;
            }
            field.value = name;
            field.focus();
        }
        let suggestionsRequest;
        async function suggestions() {
            if (!panel) return;
            suggestionsRequest?.abort();
            const request = new AbortController();
            suggestionsRequest = request;
            const groups = selected();
            results.replaceChildren();
            if (!groups.length) {
                status.textContent = 'Sélectionne un muscle pour afficher les suggestions.';
                return;
            }
            status.textContent = 'Chargement des exercices…';
            let total = 0;
            let errors = 0;
            // Fetch in small batches to avoid overloading the catalogue server.
            for (let offset = 0; offset < groups.length; offset += 3) {
                const batch = await Promise.allSettled(groups.slice(offset, offset + 3).map(async box => ({
                    label: box.closest('label')?.textContent.trim() || box.value,
                    exercises: await catalogue(box.value, '', request.signal)
                })));
                if (request.signal.aborted) return;
                for (const entry of batch) {
                    if (entry.status !== 'fulfilled') { errors++; continue; }
                    const names = [...new Set(entry.value.exercises.map(exerciseName).filter(Boolean))].slice(0, 6);
                    if (!names.length) continue;
                    const section = document.createElement('div');
                    section.style.flexBasis = '100%';
                    const heading = document.createElement('h4');
                    heading.textContent = entry.value.label;
                    section.append(heading);
                    const actions = document.createElement('div');
                    actions.className = 'actions';
                    for (const name of names) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'fitensis-action fitensis-action-add small';
                        button.textContent = '+ ' + name;
                        button.addEventListener('click', () => insertExercise(name));
                        actions.append(button);
                        total++;
                    }
                    section.append(actions);
                    results.append(section);
                }
            }
            status.textContent = total
                ? 'Clique sur un exercice pour l’ajouter à la séance.' + (errors ? ' Certains groupes sont indisponibles.' : '')
                : (errors ? 'Catalogue indisponible. Réessaie ou saisis un exercice manuellement.' : 'Aucun exercice correspondant. Essaie un autre muscle.');
        }
        let timer;
        let searchRequest;
        list.addEventListener('input', event => {
            if (!event.target.matches('input[name$="[name]"]')) return;
            clearTimeout(timer);
            searchRequest?.abort();
            datalist.replaceChildren();
            const query = event.target.value.trim();
            if (query.length < 2) return;
            const request = new AbortController();
            searchRequest = request;
            timer = setTimeout(async () => {
                const groups = selected().map(box => box.value);
                const names = new Set();
                const filters = groups.length ? groups : [''];
                for (let offset = 0; offset < filters.length; offset += 3) {
                    const batch = await Promise.allSettled(filters.slice(offset, offset + 3).map(group => catalogue(group, query, request.signal)));
                    if (request.signal.aborted) return;
                    for (const result of batch) {
                        if (result.status === 'fulfilled') result.value.map(exerciseName).filter(Boolean).forEach(name => names.add(name));
                    }
                }
                for (const name of [...names].slice(0, 40)) {
                    const option = document.createElement('option');
                    option.value = name;
                    datalist.append(option);
                }
            }, 300);
        });
        planner.addEventListener('change', event => {
            if (!event.target.matches('input[name="muscles[]"]')) return;
            clearTimeout(timer);
            searchRequest?.abort();
            datalist.replaceChildren();
            suggestions();
        });
        suggestions();
        refresh();
    }

})();
