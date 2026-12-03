---
name: release
description: Runs this repo's git release workflow end to end — commit and push pending changes to develop, cut a release/x.y.z branch from it, open a PR to main, fix any CI failure in place until green, merge, then fast-forward develop to match main. Use whenever the user asks to "criar uma release", "subir para main", "fazer o release", or otherwise describes this commit → release branch → PR → merge → sync-develop sequence for the certflow repo.
---

# Release workflow (certflow)

The user has authorized this exact sequence of git/GitHub actions (commit,
push, branch, PR, merge, fast-forward) whenever they invoke this skill —
don't re-confirm each step, just run it. Still stop and surface anything
that doesn't fit the happy path described below (a non-fast-forward
develop/main divergence, a CI failure you can't attribute to the diff, a
`git status` showing unrelated in-progress work, etc.) instead of forcing
past it.

## 0. Sanity check before starting

- `git status --short` — if there's nothing pending and no explicit diff was
  described by the user, confirm what should be committed before proceeding.
- Never touch `.env` (it's gitignored — real secrets belong there, not in
  any commit). If a change looks like it hardcodes a credential that should
  instead be an env-backed `config/*.php` value, fix that first (see the
  `AdminUserSeeder` / `config/admin.php` pair for the pattern used in this
  repo: `env()` only inside `config/`, everything else reads via `config()`).

## 1. Commit and push to develop

```
git checkout develop
git add <the specific files — never `git add -A` blindly>
git commit -m "$(cat <<'EOF'
<type>: <summary>

<why, in 1-3 sentences, if not obvious from the summary>

Co-Authored-By: Claude Sonnet 5 <noreply@anthropic.com>
EOF
)"
git push origin develop
```

If the working tree has multiple unrelated pending changes (e.g. a large
pre-existing feature someone else was mid-way through, mixed with your own
edits), split into separate commits by file rather than one giant commit —
see prior sessions for the `git add -p` pattern used to split a single file
with two unrelated hunks.

## 2. Verify locally before ever pushing a release branch

Run the exact same checks CI runs, inside the app container — this is the
single most valuable step in this whole skill, learned the hard way after
two release PRs failed CI on things `php artisan test` alone doesn't catch:

```
docker compose exec -T laravel.test composer ci:check
```

This runs, in order: `npm run lint:check` (ESLint), `npm run format:check`
(Prettier), `npm run types:check` (**phpstan/Larastan, level 7** — this is
the one that's bitten us: unresolvable closure return types on
`->through()`, `env()` calls outside `config/`, `?->` on a PHPDoc'd
non-nullable type), then `php artisan test`. Fix everything here before
touching GitHub. If JS files changed, also run `npx vue-tsc --noEmit` on
the host (faster feedback loop than the container for this one).

## 3. Cut the release branch from develop

Version: `release/MAJOR.MINOR.PATCH`. No tags exist in this repo yet — infer
the next number from the last `release/*` branch (`git branch -a | grep
release`) and semver convention (new feature → minor bump, fix-only →
patch). If it's genuinely ambiguous, ask; otherwise just pick it.

```
git checkout develop
git pull origin develop
git checkout -b release/X.Y.Z
git push -u origin release/X.Y.Z
```

## 4. Open the PR

```
gh pr create --base main --head release/X.Y.Z --title "Release X.Y.Z" --body "$(cat <<'EOF'
## Summary
- <bullet per logical change>

## Test plan
- [x] `composer ci:check` local (lint, format, phpstan, testes) — tudo verde

🤖 Generated with [Claude Code](https://claude.com/claude-code)
EOF
)"
```

## 5. Wait for CI, fix in place if it fails

Poll instead of guessing:

```
gh pr checks <PR#>
```

If it's still `pending`, use the Monitor tool with a polling loop (not a
blocking sleep) so you get a single notification when it settles:

```bash
prev=""
while true; do
  out=$(gh pr checks <PR#> 2>&1)
  cur=$(echo "$out" | sort)
  [ "$cur" != "$prev" ] && echo "$out" && prev=$cur
  echo "$out" | grep -qi "pending|in_progress|queued" || { echo "CI finished"; break; }
  sleep 15
done
```

**If CI fails**, don't guess — read the actual failure:

```
gh run view <run-id> --log-failed
```

Fix the real cause (never suppress with `phpstan.neon` ignoreErrors or
`--no-verify`-style shortcuts unless the finding is truly a false positive).
Commit the fix as a new commit on the same release branch (never amend/force
— the branch is already pushed and possibly under review), push, and go
back to step 5. Repeat until CI passes. Every fix-round so far has been a
one-line-cause problem (Prettier formatting, an untyped closure, a raw
`env()` call) — if a CI failure looks bigger than that, stop and flag it
rather than pushing fix after fix.

## 6. Merge into main

```
gh pr merge <PR#> --merge --delete-branch=false
```

Always a real merge commit (`--merge`), never squash or rebase, and keep the
release branch around (`--delete-branch=false`) — it's cheap history, not
clutter. Confirm with `gh pr view <PR#> --json state,mergedAt,mergeCommit`.

## 7. Fast-forward develop to match main

Because release branches sometimes pick up CI-fix commits that never land
on develop, main ends up ahead of develop by those commits after each merge.
Reconcile with a fast-forward (never a merge commit here, never
`--force`):

```
git checkout develop
git fetch origin
git merge --ff-only origin/main
git push origin develop
```

If `--ff-only` refuses (real divergence, not just "main has commits develop
lacks"), stop and surface it — don't fall back to a force-push or a merge
commit without checking with the user first.

## 8. Leave the user on develop

```
git checkout develop
```

This is the resting state between requests — confirm with `git branch
--show-current` and a quick `git rev-parse origin/develop origin/main` to
show both branches now point at the same commit.
