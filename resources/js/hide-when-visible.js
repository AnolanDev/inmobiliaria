/**
 * Alpine data: `hidden` turns true while any element with one of the given
 * ids is on screen (ids missing from the page are skipped). The floating
 * WhatsApp buttons use it to step aside when the footer, or the home
 * page's "Walk the land" block, which have their own WhatsApp button, come
 * into view: never two WhatsApp buttons visible at once. Without
 * IntersectionObserver, nothing hides.
 */
export default (...targetIds) => ({
    hidden: false,
    observer: null,

    init() {
        const targets = targetIds
            .map((id) => document.getElementById(id))
            .filter((target) => target !== null);

        if (targets.length === 0 || !('IntersectionObserver' in window)) {
            return;
        }

        const visible = new Set();

        this.observer = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    visible.add(entry.target);
                } else {
                    visible.delete(entry.target);
                }
            }

            this.hidden = visible.size > 0;
        });

        targets.forEach((target) => this.observer.observe(target));
    },

    destroy() {
        this.observer?.disconnect();
    },
});
