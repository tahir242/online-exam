# Security policy

Examination systems hold personal data, unpublished results and answer keys. Please report vulnerabilities privately.

## Reporting a vulnerability

- Use the repository's **private vulnerability reporting** ("Report a vulnerability" under the *Security* tab), or contact the maintainers privately.
- Do **not** open a public issue, and do not share the details publicly until a fix has been released.
- Describe the affected version, the steps to reproduce it and the impact. Do not include real personal data.

We aim to acknowledge reports within five working days and will keep you informed until the problem is fixed. Reporters are credited unless they ask not to be.

## Supported versions

Security fixes are made on the latest release.

## Scope

These are especially important:

- a candidate seeing answer keys, other candidates' answers, or unpublished results;
- changing answers after the deadline or for another candidate;
- privilege escalation between roles;
- stored cross-site scripting through rich text, imports or branding;
- access to private files (photos, attachments, imports and exports) without permission;
- leaking secrets (`.env`, encrypted settings, password-reset tokens).

## Hardening checklist for operators

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS only, and `SESSION_SECURE_COOKIE=true`.
- Only `public/` is reachable from the web.
- The database user has rights on the application database only.
- Keep PHP, the database server and the dependencies up to date (`composer audit`, `npm audit`).
- Back up the database and `storage/app/private`, encrypt the backups, and restrict who can read them.
- Review the audit log and the users who hold the super administrator and administrator roles regularly.
