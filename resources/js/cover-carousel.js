/**
 * Alpine data for the home page cover with several featured projects
 * (components/site/home-cover). It moves on every 7 seconds while
 * "playing", unless a mouse is over it (not a finger: touches also send
 * mouse events), the keyboard focus (:focus-visible) is inside or the tab
 * is hidden. Choosing a dot, tapping the photo or swiping it stops the
 * rotation until "play", which resumes it even with the mouse or the focus
 * still inside: the visitor asked for it. Without motion
 * (prefers-reduced-motion) it starts stopped and only moves if "play" is
 * pressed. The touch listeners are passive and the slides only hand
 * vertical panning to the browser (touch-action: pan-y): a clearly
 * horizontal swipe changes the slide, anything else scrolls the page.
 *
 * "warmed" holds the slides whose photo may load: the first one, the next
 * one once the page has loaded, and then the one after the slide shown.
 */
const INTERVAL_MS = 7000;
const SWIPE_PX = 40;
const TAP_PX = 10;

export default (count) => ({
    current: 0,
    playing: false,
    hover: false,
    focused: false,
    hidden: false,
    warmed: [0],
    timer: null,
    touch: null,
    onVisibilityChange: null,

    init() {
        this.playing = ! window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.hidden = document.hidden;

        if (document.readyState === 'complete') {
            this.warm(1);
        } else {
            window.addEventListener('load', () => this.warm(1), { once: true });
        }

        this.onVisibilityChange = () => {
            this.hidden = document.hidden;
            this.schedule();
        };
        document.addEventListener('visibilitychange', this.onVisibilityChange);

        this.schedule();
    },

    destroy() {
        clearTimeout(this.timer);
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
    },

    schedule() {
        clearTimeout(this.timer);

        if (! this.playing || this.hover || this.focused || this.hidden) {
            return;
        }

        this.timer = setTimeout(() => {
            this.show(this.current + 1);
            this.schedule();
        }, INTERVAL_MS);
    },

    show(index) {
        this.current = (index + count) % count;
        this.warm(this.current);
        this.warm(this.current + 1);
    },

    warm(index) {
        const slide = index % count;

        if (! this.warmed.includes(slide)) {
            this.warmed.push(slide);
        }
    },

    choose(index) {
        this.stop();
        this.show(index);
    },

    toggle() {
        this.playing = ! this.playing;

        if (this.playing) {
            this.hover = false;
            this.focused = false;
        }

        this.schedule();
    },

    stop() {
        this.playing = false;
        this.schedule();
    },

    pointerEnter(event) {
        if (event.pointerType === 'mouse') {
            this.hover = true;
            this.schedule();
        }
    },

    pointerLeave() {
        this.hover = false;
        this.schedule();
    },

    focusIn(event) {
        if (event.target.matches(':focus-visible')) {
            this.focused = true;
            this.schedule();
        }
    },

    focusOut(event) {
        if (! this.$root.contains(event.relatedTarget)) {
            this.focused = false;
            this.schedule();
        }
    },

    touchStart(event) {
        const point = event.changedTouches[0];
        this.touch = { x: point.clientX, y: point.clientY };
    },

    touchEnd(event) {
        if (this.touch === null) {
            return;
        }

        const point = event.changedTouches[0];
        const dx = point.clientX - this.touch.x;
        const dy = point.clientY - this.touch.y;
        this.touch = null;

        if (Math.abs(dx) >= SWIPE_PX && Math.abs(dx) > Math.abs(dy) * 1.5) {
            this.stop();
            this.show(this.current + (dx < 0 ? 1 : -1));
        } else if (Math.abs(dx) < TAP_PX && Math.abs(dy) < TAP_PX) {
            this.stop();
        }
    },
});
