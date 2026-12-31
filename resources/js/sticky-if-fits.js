/**
 * Alpine data for the side column of the project and unit pages: `fits`
 * is true while the column (plus its top margin) fits in the window, so it
 * may stay fixed while scrolling. A taller column scrolls with the page:
 * fixed, its bottom part could never be reached. Measured again when the
 * column or the window changes size (the visit form grows with its
 * messages). Without ResizeObserver, it measures on window resizes only.
 */
export default (topMargin = 24) => ({
    fits: false,
    resizeObserver: null,
    onResize: null,

    init() {
        this.onResize = () => this.measure();
        this.measure();
        window.addEventListener('resize', this.onResize, { passive: true });

        if ('ResizeObserver' in window) {
            this.resizeObserver = new ResizeObserver(this.onResize);
            this.resizeObserver.observe(this.$el);
        }
    },

    measure() {
        this.fits = this.$el.offsetHeight + topMargin * 2 <= window.innerHeight;
    },

    destroy() {
        window.removeEventListener('resize', this.onResize);
        this.resizeObserver?.disconnect();
    },
});
