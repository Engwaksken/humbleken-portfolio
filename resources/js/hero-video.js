/**
 * Background video in a page header.
 *
 * The video is not downloaded until this script plays it, so visitors who prefer reduced
 * motion (system setting or accessibility panel) or data saving keep the still image and can
 * start it with the button. The button also lets everyone pause it.
 */
function prefersStill() {
    return matchMedia('(prefers-reduced-motion: reduce)').matches
        || document.documentElement.classList.contains('a11y-reduced-motion')
        || navigator.connection?.saveData === true;
}

export function initHeroVideo() {
    const video = document.querySelector('[data-hero-video]');
    const button = document.querySelector('[data-hero-video-toggle]');
    if (!video || !button) return;

    // Autoplay rules look at the property, not only the attribute.
    video.muted = true;

    const update = () => {
        const { paused } = video;
        button.setAttribute('aria-label', paused ? 'Play background video' : 'Pause background video');
        button.querySelector('[data-hero-video-pause]').classList.toggle('hidden', paused);
        button.querySelector('[data-hero-video-play]').classList.toggle('hidden', !paused);
    };
    // Rejected when the browser blocks autoplay (e.g. low power mode): the still and button remain.
    const play = () => video.play().catch(update);

    video.addEventListener('playing', () => video.classList.remove('opacity-0'));
    video.addEventListener('play', update);
    video.addEventListener('pause', update);
    video.addEventListener('error', () => {
        video.classList.add('opacity-0');
        button.hidden = true;
    });
    button.addEventListener('click', () => (video.paused ? play() : video.pause()));

    button.hidden = false;
    update();
    if (!prefersStill()) play();

    // Reduced motion switched on later from the accessibility panel.
    let wasStill = prefersStill();
    new MutationObserver(() => {
        const still = prefersStill();
        if (still && !wasStill) video.pause();
        wasStill = still;
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
}
