/**
 * Map for a project's location (panel). Leaflet is bundled from npm (no
 * CDN) and loaded only on pages that show a map. Tiles come from the server
 * set in config/media.php.
 *
 * A click marks the point; the coordinates go to the Livewire component's
 * "latitude" and "longitude", which also accept typed values.
 */
export default ({ tileUrl, attribution, maxZoom, center, zoom, editable }) => ({
    map: null,
    marker: null,
    leaflet: null,

    async init() {
        const [{ default: L }, icon, icon2x, shadow] = await Promise.all([
            import('leaflet'),
            import('leaflet/dist/images/marker-icon.png'),
            import('leaflet/dist/images/marker-icon-2x.png'),
            import('leaflet/dist/images/marker-shadow.png'),
            import('leaflet/dist/leaflet.css'),
        ]);

        // Bundlers break Leaflet's automatic icon paths.
        L.Icon.Default.mergeOptions({
            iconUrl: icon.default,
            iconRetinaUrl: icon2x.default,
            shadowUrl: shadow.default,
        });

        this.leaflet = L;
        this.map = L.map(this.$refs.map).setView(center, zoom);
        L.tileLayer(tileUrl, { maxZoom, attribution }).addTo(this.map);

        this.placeMarker();

        if (editable) {
            this.map.on('click', (event) => {
                this.$wire.latitude = event.latlng.lat.toFixed(7);
                this.$wire.longitude = event.latlng.lng.toFixed(7);
            });
        }

        this.$watch('$wire.latitude', () => this.placeMarker());
        this.$watch('$wire.longitude', () => this.placeMarker());
    },

    placeMarker() {
        const latitude = Number.parseFloat(this.$wire.latitude);
        const longitude = Number.parseFloat(this.$wire.longitude);
        const valid = Number.isFinite(latitude) && Number.isFinite(longitude)
            && Math.abs(latitude) <= 90 && Math.abs(longitude) <= 180;

        if (!valid) {
            this.marker?.remove();
            this.marker = null;

            return;
        }

        if (this.marker) {
            this.marker.setLatLng([latitude, longitude]);
        } else {
            this.marker = this.leaflet.marker([latitude, longitude]).addTo(this.map);
        }
    },

    destroy() {
        this.map?.remove();
    },
});
