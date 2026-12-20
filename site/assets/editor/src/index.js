import './polyfills.js';
import {createEditor} from './editor.js';

// Панель, режимы и связь с полем формы -- в site/assets/scripts/admin/post-visual-editor.js.
window.AdminMarkdownEditor = {create: createEditor};
