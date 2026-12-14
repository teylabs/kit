import { defineConfig, mergeConfig } from 'vite';
import path from 'node:path';
import base from './vite.config.js';

const here = (p) => path.resolve(import.meta.dirname, p);

// The auth pages' build (auth.html, the leave guard's leave.html and the notes composer's notes.html and the dashboard grid's dashboard.html and the workspace list's workspaces.html and the comment components' comments.html and FormCard over useForm's formcard.html, into dist-auth): the base config with the real @inertiajs/vue3 in place of the stand-in, so the kit's guest pages run on
// Inertia's own <Form>, router and error modal, and shadcn-vue's real Input (src/shadcn/input), so a form reset meets the control a host installs, and its real
// Sheet (src/shadcn/sheet), so the shell's drawer slides as in an app (shell.html loads tw-animate-css, shadcn-vue's animation utilities, through src/shell.css).
const aliases = [{ find: /^@\/components\/ui\/input$/, replacement: here('src/shadcn/input/index.ts') }, { find: /^@\/components\/ui\/sheet$/, replacement: here('src/shadcn/sheet/index.ts') }, ...base.resolve.alias.filter((alias) => String(alias.find) !== String(/^@inertiajs\/vue3$/))];
export default mergeConfig({ ...base, resolve: { ...base.resolve, alias: aliases } }, defineConfig({ build: { outDir: here('dist-auth'), rollupOptions: { input: { auth: here('auth.html'), leave: here('leave.html'), notes: here('notes.html'), dashboard: here('dashboard.html'), workspaces: here('workspaces.html'), shell: here('shell.html'), error: here('error.html'), rui: here('rui.html'), forms: here('forms.html'), comments: here('comments.html'), 'early-access': here('early-access.html'), formcard: here('formcard.html') } } } }));
