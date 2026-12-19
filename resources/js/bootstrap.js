import axios from 'axios';
import Alpine from 'alpinejs';
import AOS from 'aos';
import richTextEditor from './rich-text-editor';
import savedItemToggle from './saved-item-toggle';
import vacancyLiveSearch from './vacancy-live-search';
import vacancyShare from './vacancy-share';
import compensationRange from './compensation-range';

window.Alpine = Alpine;
Alpine.data('richTextEditor', richTextEditor);
Alpine.data('savedItemToggle', savedItemToggle);
Alpine.data('vacancyLiveSearch', vacancyLiveSearch);
Alpine.data('vacancyShare', vacancyShare);
Alpine.data('compensationRange', compensationRange);
Alpine.start();

AOS.init({
    once: true,
    // disable: 'phone',
    duration: 500,
    easing: 'ease-out-cubic',
});

window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
