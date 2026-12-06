import mapPicker from './map-picker';
import sequentialUpload from './sequential-upload';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('mapPicker', mapPicker);
    window.Alpine.data('sequentialUpload', sequentialUpload);
});
