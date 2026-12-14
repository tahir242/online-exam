# Long-term preservation (GitHub Archive Program, Software Heritage, Internet Archive)

Research notes, December 2026. Sources are linked at the end; re-check them before relying on details, because the programmes change.

## Summary

| Initiative | Enrollment needed? | What this repository does |
|---|---|---|
| **GitHub Archive Program** | No. Every **public** repository is included by default. | Stays public, keeps *Preserve this repository* ticked, and uses an OSI-approved licence. |
| **Software Heritage** (warm storage partner) | No, it crawls GitHub. *Save Code Now* requests an immediate archive. | A workflow sends a *Save Code Now* request on every release. |
| **Internet Archive** (warm storage partner) | No. It archives raw GitHub data as part of the programme. | Nothing to do; optionally save the repository page in the Wayback Machine. |
| **Arctic Code Vault** (cold storage) | Closed. It was a one-time snapshot taken on 2 February 2020. | Not possible for a repository created later. GitHub says it reviews the programme every five years and *may* take another snapshot; there is no application. |

There is **no application form** for a repository to "join" the GitHub Archive Program. Eligibility is simply being a public repository with the preservation setting left on. The *Become a partner* link on the programme website is for archiving organisations, not for projects.

## How the GitHub Archive Program works

- **Hot storage:** GH Archive and GHTorrent record public GitHub events.
- **Warm storage:** the Internet Archive and the Software Heritage Foundation crawl public repositories, including history, issues and pull requests, at intervals of days to years.
- **Cold storage:** the Arctic Code Vault in the Arctic World Archive (Svalbard) holds the default branch of repositories that met the 2020 snapshot criteria (activity between the announcement and 2 February 2020, or at least 1 star with commits in the prior year, or 250+ stars). A duplicate of the most-starred and most-depended-upon repositories is held by the Bodleian Library.

## Steps for this repository

1. **Keep the repository public.** Making it private removes it from the programme.
2. **Check the setting:** repository → **Settings** → **General**, section *Features* (older documentation calls it *Data Services*) → make sure **Preserve this repository** is ticked. It is on by default.
3. **Keep a clear open-source licence** (GPL-2.0-or-later, in `LICENSE`). GitHub notes that a licence increases archivability.
4. **Keep the default branch meaningful:** tagged releases, a changelog and documentation inside the repository, so an archived copy is usable on its own.
5. **Software Heritage — Save Code Now:**
   - Manually: open <https://archive.softwareheritage.org/save/>, choose *git* and enter `https://github.com/tahir242/online-exam`. Requests for known forges such as GitHub are scheduled quickly.
   - Automatically: the `software-heritage` job in `.github/workflows/release.yml` calls the Software Heritage *save* API after each release; `.github/workflows/archive.yml` does the same on demand from the Actions tab. Failures never affect the release.
   - After the first archive, open the repository in the Software Heritage archive, use the **Permalinks** tab to copy the **SWHID** and the archived-repository **badge**, and add the badge to `README.md`.
6. **Internet Archive (optional):** submit `https://github.com/tahir242/online-exam` at <https://web.archive.org/save> to capture the project page in the Wayback Machine.
7. **Citations:** `CITATION.cff` lets GitHub show *Cite this repository*. For a DOI, connect the repository to Zenodo (Zenodo → GitHub integration), which archives each release; add the DOI badge afterwards.

## What not to claim

Do not add an *Arctic Code Vault* badge or say the project is "in the Arctic vault": it was created after the 2020 snapshot. GitHub shows the *Arctic Code Vault Contributor* achievement only for contributions to repositories in that snapshot.

## Sources

- GitHub Docs — [Opting into or out of the GitHub Archive Program for your public repository](https://docs.github.com/en/get-started/archiving-your-github-personal-account-and-public-repositories/opting-into-or-out-of-the-github-archive-program-for-your-public-repository)
- GitHub Docs — [About archiving content and data on GitHub](https://docs.github.com/en/repositories/archiving-a-github-repository/about-archiving-content-and-data-on-github)
- GitHub Archive Program — [FAQ](https://archiveprogram.github.com/faq), [Partners](https://archiveprogram.github.com/partners)
- GitHub Blog — [The Arctic Code Vault starts production](https://github.blog/2020-02-03-the-arctic-code-vault-starts-production-and-your-open-source-projects-are-being-archived)
- Software Heritage — [How to archive and reference your code](https://softwareheritage.org/how-to-archive-reference-code), [FAQ](https://docs.softwareheritage.org/user/faq/)
