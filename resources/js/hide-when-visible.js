/**
 * Alpine data: `hidden` turns true while any element with one of the given
 * ids is on screen (ids missing from the page are skipped). The floating
 * WhatsApp button and the phone bar of the project and unit pages use it
 * to step aside while a block with its own WhatsApp button is in view (the
 * footer, the home page's "Walk the land" block, the project's header
 * actions, the advisors, "¿Este es su lote?"): never two WhatsApp buttons
 * visible at once. On the home page, the floating one (from 640 px) and
 * the phone bar (below) also step aside while the cover (#portada) is in
 * view, so they never cover the carousel's controls or the search. Without IntersectionObserver, nothing hides.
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

        // Measured at once, so a bar does not flash in before the observer's first report.
        const visible = new Set(
            targets.filter((target) => {
                const box = target.getBoundingClientRect();

                return box.height > 0 && box.bottom > 0 && box.top < window.innerHeight;
            }),
        );

        this.hidden = visible.size > 0;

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
