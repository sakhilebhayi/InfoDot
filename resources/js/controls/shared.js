// What the form controls share: the id counter (one sequence for every control on the page) and placing a panel.

let counter = 0;
export const uid = (prefix) => `${prefix}-${(counter += 1)}`;

/**
 * Puts a fixed-position panel under (or, when there is no room, over) its anchor. Fixed positioning means no ancestor with overflow can clip it.
 * Called when the panel opens and again while it is open and the page scrolls or resizes.
 */
export function place(anchor, panel, { matchWidth = true } = {}) {
    const rect = anchor.getBoundingClientRect();
    const gap = 4;
    const room = 8;
    const below = window.innerHeight - rect.bottom - room;
    const above = rect.top - room;
    const wanted = Math.min(panel.scrollHeight || 0, 320);
    const up = below < Math.min(wanted, 220) && above > below;
    const width = matchWidth ? rect.width : Math.max(rect.width, panel.offsetWidth || 0);
    const left = Math.max(room, Math.min(rect.left, window.innerWidth - width - room));

    Object.assign(panel.style, {
        position: 'fixed',
        left: `${left}px`,
        width: matchWidth ? `${width}px` : '',
        top: up ? 'auto' : `${rect.bottom + gap}px`,
        bottom: up ? `${window.innerHeight - rect.top + gap}px` : 'auto',
        maxHeight: `${Math.max(120, (up ? above : below) - gap)}px`,
    });
}
