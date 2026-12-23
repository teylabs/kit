# Kit

Guidance for contributors and coding agents working in this repository. `tey/kit` is a feature kit for tenant-aware Laravel apps, built for the Tey Labs fleet. Public but unsupported.

- Behaviour changes need a matching check. Identities (release and feature pins) are immutable: a changed resource byte means a re-pin, listed old to new in the PR body.
- Checks use synthetic fixtures only. No external services, production data or provider side effects.
- Fail closed. A refusal or incomplete run exits nonzero.
- State missing coverage (consumer, product, browser, database) explicitly rather than implying it.
- Every new page, layout or shell component needs a surfaces row (`resources/adoption/surfaces.json`) or a `resources/adoption/internal.json` entry; every `handRolled` signal needs a fixture under `tests/fixtures/adoption`. `composer test:adoption-completeness` enforces both (docs/adoption.md).

## Gates

```sh
composer update --prefer-dist --no-interaction
composer test:scaffold
composer test:features
composer test:catalog
composer test:host-boot
composer test:migrations
composer test:table-names
composer test:resources
composer test:library
composer test:rui
sh bin/privacy-check.sh
```

CI runs every `composer test:*` script on PHP 8.4 and 8.5, plus the Privacy job.

## Conventions

- Match the surrounding code: names, comment density, idiom. Class names stay `Blueprint`, `Catalog` and so on; the namespace is `Tey\Kit`.
- Commit as Jasper Tey <jasper@teylabs.com>. Commits and PRs carry no attribution lines or trailers. Stage explicit paths only.
- Ship with the Amp flow: commit, rebase onto `origin/main`, run the gates, then push to `main`. A sensitive change (sign-in or auth, migrations, RLS or tenancy, error handling) is pushed only after its Amp review passes.
- Only the project's lead thread tags and releases, and only once CI on `main` is green. Helper orbs, jobs and subagents never push to `main`, tag or release; they hand their commit to the lead.
- Never commit private project names, internal tooling references or local paths. `bin/privacy-check.sh` runs in CI.
