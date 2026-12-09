/**
 * Alpine data: `hidden` turns true while the element with the given id is
 * on screen. The floating WhatsApp buttons use it to step aside when the
 * footer, which has its own WhatsApp button, comes into view: never two
 * WhatsApp buttons visible at once. Without IntersectionObserver, nothing
 * hides.
 */
export default (targetId) => ({
    hidden: false,
    observer: null,

    init() {
        const target = document.getElementById(targetId);

        if (target === null || !('IntersectionObserver' in window)) {
            return;
        }

        this.observer = new IntersectionObserver(([entry]) => {
            this.hidden = entry.isIntersecting;
        });
        this.observer.observe(target);
    },

    destroy() {
        this.observer?.disconnect();
    },
});
