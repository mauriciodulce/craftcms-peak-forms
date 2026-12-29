import globals from 'globals';
import js from '@eslint/js';

export default [
   { ignores: ['node_modules', 'vendor'] },
   js.configs.recommended,
   { files: ['resources/js/**/*.js'], languageOptions: { globals: globals.browser } },
   { files: ['tests/**/*.js'], languageOptions: { globals: globals.node } },
];
