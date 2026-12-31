import { storage } from './dialog';

const SAVED_KEY = 'saved-items';
const MAX_SAVED = 100;

/**
 * Saving and sharing articles and projects, and loading more of the Explore feed. Saved items
 * stay in this browser. Without JavaScript the buttons are hidden and the feed uses page links.
 */
export function initExplore() {
    const store = storage('localStorage');
    const read = () => {
        const saved = store.get(SAVED_KEY, []);
        return Array.isArray(saved) ? saved.filter((key) => typeof key === 'string' && /^(article|project)-\d+$/.test(key)) : [];
    };

    const status = document.createElement('p');
    status.className = 'sr-only';
    status.setAttribute('aria-live', 'polite');
    document.body.append(status);

    const refresh = () => {
        const saved = read();
        document.querySelectorAll('[data-save-item]').forEach((button) => {
            const on = saved.includes(button.dataset.saveItem);
            button.hidden = false;
            button.setAttribute('aria-pressed', String(on));
            button.querySelector('[data-save-icon]')?.classList.toggle('fa-solid', on);
            button.querySelector('[data-save-icon]')?.classList.toggle('fa-regular', !on);
            const label = button.querySelector('[data-save-label]');
            if (label) label.textContent = on ? 'Saved' : 'Save';
        });
        document.querySelectorAll('[data-share-url]').forEach((button) => (button.hidden = false));

        const link = document.querySelector('[data-saved-link]');
        if (link) {
            const url = new URL(link.href);
            url.search = '';
            url.searchParams.set('items', saved.join(',') || 'none');
            link.href = url;
            link.hidden = false;
            link.querySelector('[data-saved-count]').textContent = saved.length || '';
        }
    };

    const toggleSaved = (key) => {
        const saved = read();
        const on = !saved.includes(key);
        store.set(SAVED_KEY, on ? [key, ...saved].slice(0, MAX_SAVED) : saved.filter((other) => other !== key));
        refresh();
        status.textContent = on ? 'Saved on this device.' : 'Removed from saved.';
    };

    const share = async (button) => {
        const { shareUrl: url, shareTitle: title } = button.dataset;
        const label = button.querySelector('[data-share-label]');
        const tell = (text) => {
            status.textContent = text;
            if (!label) return;
            label.textContent = text;
            setTimeout(() => (label.textContent = 'Share'), 2000);
        };
        if (navigator.share) {
            // Closing the share sheet rejects too, and needs no message.
            return navigator.share({ title, url }).catch(() => {});
        }
        try {
            await navigator.clipboard.writeText(url);
            tell('Link copied');
        } catch {
            tell('Could not copy');
        }
    };

    const loadMore = async (link) => {
        const feed = document.querySelector('[data-feed]');
        if (!feed || link.getAttribute('aria-busy') === 'true') return;
        link.setAttribute('aria-busy', 'true');
        link.textContent = 'Loading...';
        try {
            const response = await fetch(link.href, { headers: { Accept: 'text/html' } });
            if (!response.ok) throw new Error(String(response.status));
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const shown = new Set([...feed.querySelectorAll('[data-feed-item]')].map((item) => item.dataset.feedItem));
            const added = [...page.querySelectorAll('[data-feed-item]')].filter((item) => !shown.has(item.dataset.feedItem));
            feed.append(...added);
            const next = page.querySelector('[data-load-more]');
            if (next) {
                link.href = next.href;
                link.textContent = 'Show more';
                link.removeAttribute('aria-busy');
            } else {
                link.remove();
            }
            refresh();
            status.textContent = `${added.length} more shown.`;
            added[0]?.querySelector('h2 a')?.focus({ preventScroll: true });
        } catch {
            // Fall back to opening the next page.
            location.href = link.href;
        }
    };

    document.addEventListener('click', (event) => {
        const target = event.target.closest?.('[data-save-item], [data-share-url], [data-load-more]');
        if (!target) return;
        if (target.matches('[data-save-item]')) return toggleSaved(target.dataset.saveItem);
        if (target.matches('[data-share-url]')) return share(target);
        if (event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        loadMore(target);
    });
    // Another tab saved something, or the browser restored this page from its back/forward cache.
    window.addEventListener('storage', refresh);
    window.addEventListener('pageshow', refresh);
    refresh();
}
