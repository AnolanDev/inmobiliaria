import coverCarousel from './cover-carousel';
import hideWhenVisible from './hide-when-visible';
import mapPicker from './map-picker';
import sequentialUpload from './sequential-upload';
import siteMap from './site-map';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('coverCarousel', coverCarousel);
    window.Alpine.data('hideWhenVisible', hideWhenVisible);
    window.Alpine.data('mapPicker', mapPicker);
    window.Alpine.data('sequentialUpload', sequentialUpload);
    window.Alpine.data('siteMap', siteMap);
});
