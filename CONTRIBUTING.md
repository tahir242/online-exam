# Contributing

Thank you for helping. Bug reports, documentation fixes and code are all welcome.

## Before you start

- For a bug, open an issue with the steps to reproduce it, what you expected and what happened. Include the PHP, database and browser versions. **Do not paste real student data, answer keys, `.env` files or logs that contain personal data.**
- For a security problem, do not open a public issue. Follow [SECURITY.md](SECURITY.md).
- For a larger change, open an issue first so the design can be agreed before you write the code.

## Development set-up

See the quick start in [README.md](README.md). Use a separate, empty database for the tests (`online_exam_test`, as configured in `phpunit.xml`).

## Making a change

1. Create a branch from `main`.
2. Keep the change focused. Follow the existing structure: business rules go in `app/Services`, permission checks in `app/Policies`, and controllers stay thin.
3. Add or update tests in `tests/Feature`. `RouteSmokeTest` opens every page as every role, so a broken view or query shows up there.
4. Run the checks:

   ```bash
   php artisan test
   vendor/bin/pint --dirty     # code style
   npm run build               # the assets must build
   ```

5. Update the documentation in `docs/` when you change behaviour, configuration or the database.
6. Open a pull request that explains what changed and why, and how you tested it.

## Rules the code must keep

- **Papers:** questions belong to one paper. An approved or delivered paper is never edited in place; changes go into a new version.
- **Answer keys** must only reach staff with the `papers.keys` permission, never a candidate before publication.
- **Results** are visible to students only when they are published.
- **Imports** never overwrite existing data without an explicit, confirmed choice.
- **Rich text** is always passed through `App\Support\RichText::clean()` before it is stored.
- **No hard-coded** organisation names, addresses, IP addresses, time zones or credentials. Use configuration.
- **Dependencies** must be free software compatible with GPL-2.0-or-later, with no limits on who may use them. Add new ones to `docs/third-party.md`.
- **Accessibility:** use labelled form controls and keyboard-operable widgets, and respect `prefers-reduced-motion`. Add no animations to the examination screen.

## Licence

By contributing you agree that your contribution is licensed under GPL-2.0-or-later, the licence of this project.
