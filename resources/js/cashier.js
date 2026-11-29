import { createApp } from 'vue';
import CashierApp from './components/cashier/CashierApp.vue';

const root = document.getElementById('kasir-app');

createApp(CashierApp, {
    userName: root?.dataset.user || 'Kasir',
    logoUrl: root?.dataset.logo || '/images/logo-cic.png',
}).mount(root);
