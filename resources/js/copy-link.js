// A link the person is meant to pass on (a partner link): one button copies it. Without this file the link is still on the page to select.
document.querySelectorAll('[data-copy-from]').forEach((btn) => {
    const label = btn.querySelector('[data-copy-label]');
    const words = label.textContent;
    btn.hidden = false;
    btn.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(document.getElementById(btn.dataset.copyFrom).textContent.trim());
            label.textContent = 'Copied';
        } catch {
            label.textContent = 'Press and hold the link to copy';
        }
        window.setTimeout(() => { label.textContent = words; }, 2200);
    });
});
