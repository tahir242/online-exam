# Third-party software

This project is licensed under **GPL-2.0-or-later** (see `LICENSE`). Every runtime dependency below is free software and compatible with that licence. **No commercial licence is needed to use, change or redistribute the system.**

## PHP (Composer)

| Package | Licence | Used for |
|---|---|---|
| laravel/framework | MIT | Application framework |
| livewire/livewire | MIT | Interactive components (Alpine.js is bundled, MIT) |
| spatie/laravel-permission | MIT | Roles and permissions |
| symfony/html-sanitizer | MIT | Cleaning rich text on the server |
| openspout/openspout | MIT | Reading and writing Excel files |
| phpmailer/phpmailer | LGPL-2.1 | Sending mail over SMTP |
| firebase/php-jwt | BSD-3-Clause | Checking OpenID Connect ID tokens |
| predis/predis | MIT | Optional Redis client |

## JavaScript and CSS (npm, bundled by Vite)

| Package | Licence | Used for |
|---|---|---|
| @tiptap/core, @tiptap/starter-kit, @tiptap/extension-* (with ProseMirror) | MIT | The rich-text editor for papers and questions (`resources/js/editor.js`). Only the free, MIT-licensed extensions are used. |
| katex | MIT | Rendering mathematical formulae |
| chart.js | MIT | Dashboard and report charts |
| tailwindcss | MIT | Styling (build time) |
| @fontsource-variable/inter, @fontsource/poppins, @fontsource/noto-nastaliq-urdu | SIL Open Font License 1.1 | Fonts served with the application |

Build tools (vite, laravel-vite-plugin, concurrently) are MIT-licensed and are not shipped at runtime.

## Notes for people who redistribute the system

- Under GPL-2.0-or-later, anyone who offers a modified copy to others must offer its source code under the same licence. Running the system on your own server for your own examinations has no such obligation.
- **The question editor was previously CKEditor 5** (GPL or commercial). It was replaced by TipTap (MIT). No runtime dependency now requires the GPL, so the project's licence is a free choice of its maintainers.
- **Dashboard charts previously used ApexCharts.** It was removed because its free licence excludes organisations with annual revenue of US$2 million or more. Do not add dependencies whose licence limits who may use them.

To check the licences of the installed packages:

```bash
composer licenses
npx license-checker --summary    # or inspect node_modules/<package>/package.json
```
