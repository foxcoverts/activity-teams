## Public form pages

Pages that use `layouts.filament-form` (mail-preference links from email and similar token or signed-out forms) are not Filament panel schemas. That layout loads CDN Tailwind without `@tailwindcss/forms`, so a class like `border-slate-300` with no `border` or padding renders as a naked native control. Invitation create-account uses Filament `SimplePage` with `ContactFields` like profile and annual confirm.

Style those controls with the shared Blade components, not ad-hoc input classes:

- `x-form.input` for text, email, and password fields (`rounded border`, `px-3 py-2`)
- `x-form.select` for selects (`appearance-none`, `pl-3 pr-10`, chevron)

Labels are `block text-sm font-medium`. Helper copy is `text-sm` or `text-xs font-normal` and does not replace a visible field border. When adding a public form on this layout, reuse the components. Do not invent a third set of input classes. Filament panel pages keep using Filament fields.
