(() => {
    const cache = new Map();
    let pending = false;
    function label(profile) {
        if (!profile) return 'Muscles : exercice non identifié dans le catalogue.';
        return `${profile.bodyRegion} · Principal : ${profile.primaryLabel} · Secondaires : ${(profile.secondaryLabels || []).join(', ') || 'Non renseignés'}`;
    }
    function paint(node) {
        const name = node.dataset.exerciseMuscles;
        if (!cache.has(name)) return;
        node.textContent = label(cache.get(name));
        node.dataset.musclesLoaded = '1';
    }
    async function refresh() {
        pending = false;
        const nodes = [...document.querySelectorAll('[data-exercise-muscles]:not([data-muscles-loaded])')];
        nodes.forEach(paint);
        const names = [...new Set(nodes.map(n => n.dataset.exerciseMuscles).filter(n => n && !cache.has(n)))];
        for (let i=0; i<names.length; i+=40) {
            const batch = names.slice(i,i+40), params = new URLSearchParams();
            batch.forEach(name => params.append('names[]',name));
            try {
                const response = await fetch('/api/exercises/muscle-profiles?' + params);
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (!Array.isArray(data.data)) throw new Error();
                batch.forEach(name => cache.set(name, data.data.find(e=>e.name===name)?.profile || null));
            } catch (_) {
                nodes.filter(n=>batch.includes(n.dataset.exerciseMuscles)).forEach(n=>{ n.textContent='Muscles : catalogue temporairement indisponible.'; n.dataset.musclesLoaded='1'; });
            }
        }
        nodes.forEach(paint);
    }
    function schedule() { if (!pending) {pending=true; queueMicrotask(refresh);} }
    new MutationObserver(records => {
        if (records.some(r => [...r.addedNodes].some(n => n.nodeType===1 && (n.matches('[data-exercise-muscles]') || n.querySelector('[data-exercise-muscles]'))))) schedule();
    }).observe(document.body,{childList:true,subtree:true});
    schedule();
})();
