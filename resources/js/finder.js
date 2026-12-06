// The idea finder: as the person answers, the bar at the foot of the form says how many published packs still fit. The rules are the ones
// IdeaFinder::match() applies on the server, and nothing is sent until the form is. Without this file the form works as it always did.
const form = document.querySelector('[data-finder]');

if (form) {
    const fit = form.querySelector('[data-fit]');
    let packs = [];
    try { packs = JSON.parse(form.dataset.packs || '[]'); } catch { packs = []; }

    const many = (name) => [...form.querySelectorAll(`input[name="${name}[]"]:checked`)].map((i) => i.value);
    const one = (name) => form.querySelector(`input[name="${name}"]:checked`)?.value ?? '';

    const paint = () => {
        const skills = many('skills');
        const enjoys = many('enjoys');
        const budget = Number(one('budget')) * 100;
        const device = one('device');
        const place = one('place');

        if (skills.length === 0) {
            fit.textContent = 'Choose at least one thing you are good at.';

            return;
        }

        const n = packs.filter((p) => {
            if (p.w === 'laptop' && device === 'phone') return false;
            if (p.b > budget) return false;
            if (place !== 'both' && p.p !== 'both' && p.p !== place) return false;

            return p.s.some((s) => skills.includes(s)) || p.e.some((e) => enjoys.includes(e));
        }).length;

        fit.textContent = n === 0
            ? 'No business fits these answers yet. Try more skills or a bigger budget.'
            : `${n} ${n === 1 ? 'business fits' : 'businesses fit'} so far.${n > 5 ? ' You will see the best 5.' : ''}`;
        fit.classList.toggle('is-on', n > 0);
    };

    if (fit && packs.length > 0) {
        form.addEventListener('change', paint);
        paint();
    }
}
