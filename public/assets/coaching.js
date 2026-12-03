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
                updateCoverage();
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
            if (fields().some(input => input.value.trim().toLowerCase() === name.trim().toLowerCase())) {
                status.textContent = 'Cet exercice est déjà dans la séance.'; return;
            }
            if (!field) {
                status.textContent = 'La séance contient déjà 20 exercices.';
                return;
            }
            field.value = name;
            field.dispatchEvent(new Event("change", {bubbles:true}));
            field.focus();
        }
        const requests = new WeakMap();
        const profiles = new WeakMap();
        const coverage = planner.querySelector('[data-coach-coverage]');
        const equipment = planner.querySelector('[data-coach-equipment]');
        function updateCoverage() {
            const rows = [...list.querySelectorAll('[data-coach-exercise]')].filter(row => row.querySelector('input[name$="[name]"]').value.trim());
            const mapped = rows.map(row=>profiles.get(row)).filter(Boolean);
            const covered = new Set(mapped.flatMap(e=>e.primaryGroups || [e.primaryGroup]));
            const missing = selected().filter(b=>!covered.has(b.value)).map(b=>b.closest('label')?.textContent.trim() || b.value);
            if (coverage) coverage.textContent = rows.length ? `${mapped.length}/${rows.length} exercices identifiés. ${missing.length ? 'Cibles sans exercice principal identifié : '+missing.join(', ') : 'Toutes les cibles sélectionnées sont couvertes.'}` : 'Ajoute des exercices pour voir les muscles couverts.';
        }
        const profile = e => e ? `Zone : ${e.bodyRegion} · Principal : ${e.primaryLabel} · Secondaires : ${(e.secondaryLabels || []).join(', ') || 'Non renseignés'}` : 'Muscles non renseignés (exercice non identifié).';
        async function alternatives(row, show = false) {
            const field = row.querySelector('input[name$="[name]"]');
            const info = row.querySelector('[data-coach-muscle-info]');
            const output = row.querySelector('[data-coach-alternative-results]');
            requests.get(row)?.abort();
            const request = new AbortController(); requests.set(row, request);
            output.replaceChildren(); info.textContent = ''; profiles.delete(row); updateCoverage();
            if (!field.value.trim() && !show) return;
            if (show) output.textContent = 'Recherche des alternatives…';
            try {
                const params = new URLSearchParams({name:field.value, groups:selected().map(b=>b.value).join(','), exclude:[...list.querySelectorAll('input[name$="[name]"]')].map(f=>f.value).join('|'), equipment:equipment?.value || ''});
                const response = await fetch('/api/exercises/alternatives?' + params, {signal:request.signal});
                if (!response.ok) throw new Error();
                const payload = await response.json();
                if (request.signal.aborted) return;
                info.textContent = profile(payload.exercise);
                if (payload.exercise) profiles.set(row,payload.exercise); updateCoverage();
                if (!show) return;
                output.replaceChildren();
                if (!payload.exercise) output.append(document.createTextNode('Exercice non identifié : suggestions selon les muscles sélectionnés. '));
                for (const exercise of payload.data || []) {
                    const button = document.createElement('button'); button.type = 'button'; button.className = 'secondary';
                    button.textContent = exerciseName(exercise) + ' — ' + profile(exercise) + ' · ' + exercise.equipment;
                    button.onclick = () => { field.value = exerciseName(exercise); row.querySelector('input[name$="[weight]"]').value = '0'; alternatives(row); };
                    output.append(button);
                }
                if (!payload.data?.length) output.append(document.createTextNode('Aucune alternative disponible.'));
            } catch (_) { if (!request.signal.aborted) { info.textContent = 'Catalogue indisponible.'; output.replaceChildren(); } }
        }
        list.addEventListener('click', e => { const button = e.target.closest('[data-coach-alternatives]'); if (button) alternatives(button.closest('[data-coach-exercise]'), true); });
        list.addEventListener('change', e => { if (e.target.matches('input[name$="[name]"]')) alternatives(e.target.closest('[data-coach-exercise]')); });
        list.querySelectorAll('[data-coach-exercise]').forEach(row => alternatives(row));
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
                    const choices = [...new Map(entry.value.exercises.filter(e=>exerciseName(e)).map(e=>[exerciseName(e),e])).values()].slice(0, 6);
                    if (!choices.length) continue;
                    const section = document.createElement('div');
                    section.style.flexBasis = '100%';
                    const heading = document.createElement('h4');
                    heading.textContent = entry.value.label;
                    section.append(heading);
                    const actions = document.createElement('div');
                    actions.className = 'actions';
                    for (const exercise of choices) {
                        const name = exerciseName(exercise);
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'fitensis-action fitensis-action-add small';
                        button.textContent = '+ ' + name + ' · ' + (exercise.primaryLabel || entry.value.label);
                        button.title = profile(exercise);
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
            if (event.target === equipment) { list.querySelectorAll("[data-coach-exercise]").forEach(row => alternatives(row)); return; }
            if (!event.target.matches('input[name="muscles[]"]')) return;
            clearTimeout(timer);
            searchRequest?.abort();
            datalist.replaceChildren();
            suggestions();
            list.querySelectorAll("[data-coach-exercise]").forEach(row => alternatives(row));
        });
        suggestions();
        refresh();
        updateCoverage();
    }

})();
