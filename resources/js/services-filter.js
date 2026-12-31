/**
 * Services page: narrows the grid to one service area. Without JavaScript every service is
 * listed and the filter bar stays hidden. The choice is kept in the address (#category-networking),
 * so an area can be linked to directly.
 */
export function initServicesFilter() {
    const grid = document.getElementById('services-grid');
    const bar = document.querySelector('[data-services-filter]');
    if (!grid || !bar) return;

    const cards = [...grid.querySelectorAll('[data-service-area]')];
    const buttons = [...bar.querySelectorAll('[data-filter]')];
    const descriptions = [...document.querySelectorAll('[data-area-description]')];
    const status = document.querySelector('[data-services-status]');

    const apply = (area) => {
        const active = buttons.find((button) => button.dataset.filter === area) ?? buttons[0];
        const value = active.dataset.filter;

        buttons.forEach((button) => button.setAttribute('aria-pressed', String(button === active)));
        cards.forEach((card) => (card.hidden = value !== '' && card.dataset.serviceArea !== value));
        descriptions.forEach((text) => (text.hidden = text.dataset.areaDescription !== value));

        if (status) {
            const count = cards.filter((card) => !card.hidden).length;
            status.textContent = `Showing ${count} ${count === 1 ? 'service' : 'services'}${value ? ` in ${active.dataset.label}` : ''}.`;
        }
    };

    const fromHash = () => apply(decodeURIComponent(location.hash.slice(1)));

    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            const area = button.dataset.filter;
            history.replaceState(null, '', area ? `#${area}` : location.pathname + location.search);
            apply(area);
        });
    });
    window.addEventListener('hashchange', fromHash);

    bar.hidden = false;
    fromHash();
}
