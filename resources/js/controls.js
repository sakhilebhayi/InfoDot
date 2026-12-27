// The complex form controls (R-64 phase 4): a searchable select (single and multiple), a date picker and a file dropzone. Each one is an
// enhancement of a real form control that is still in the page: the native <select>, <input type="date"> and <input type="file"> carry the value
// and submit with the form, and work on their own when this file has not loaded. Registered on alpine:init, like the attachments widget, so
// they work whether Livewire or app.js starts Alpine.
import { registerCombobox } from './controls/combobox.js';
import { registerDatePicker } from './controls/date-picker.js';
import { registerDropzone } from './controls/dropzone.js';

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    registerCombobox(Alpine);
    registerDatePicker(Alpine);
    registerDropzone(Alpine);
});
