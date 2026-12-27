// A website or social profile field: when the person leaves it, the server says what the value will be saved as, or what
// to fix. The rules live on the server only; without this file the same answer arrives when the form is saved.
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

document.querySelectorAll('[data-capture]').forEach((input) => {
    const hint = document.getElementById(input.getAttribute('aria-describedby'));
    if (!hint) return;
    const words = hint.dataset.captureWords ?? hint.textContent;
    let asked = 0;

    const say = (text, wrong) => {
        hint.textContent = text;
        hint.classList.toggle('ix-hint', !wrong);
        hint.classList.toggle('ix-error', wrong);
        if (wrong) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
    };

    input.addEventListener('change', async () => {
        const mine = ++asked;
        if (input.value.trim() === '') return say(words, false);
        try {
            const res = await fetch(input.dataset.captureUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ kind: input.dataset.capture, value: input.value }),
                credentials: 'same-origin',
            });
            if (!res.ok || mine !== asked) return;
            const answer = await res.json();
            if (answer.ok) say(answer.shown ? `We will save this as ${answer.shown}` : words, false);
            else say(answer.message, true);
        } catch {
            // The save checks the same thing, so a failed request needs no message.
        }
    });
});
