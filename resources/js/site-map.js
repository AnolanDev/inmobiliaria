/**
 * Read-only map for a public project page. It is created only after the
 * visitor clicks "Ver mapa": until then neither Leaflet nor any tile is
 * downloaded. Tiles come from the server set in config/media.php, with its
 * attribution shown on the map.
 */
export default ({ tileUrl, attribution, maxZoom, center, zoom }) => ({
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

        const map = L.map(this.$el, { scrollWheelZoom: false }).setView(center, zoom);
        L.tileLayer(tileUrl, { maxZoom, attribution }).addTo(map);
        L.marker(center).addTo(map);
    },
});
