# AGENTS.md

<!-- dx:org:start (kept in step by DiluxOne/.github, scripts/sync-repos.py; edit it there) -->
## The organisation's rules (the same in every DiluxOne repository)

**What happens to an issue.** The bot's triage reads every new issue first
and answers it. Then a maintainer decides whether to accept it (the
`accepted` label); once it is accepted, the autopilot writes the code in the
organisation's runners (GitHub Actions) and opens the pull request. If you
want to write the code yourself, comment `/claim` on the issue (or tick "I
want to work on this myself" in its form) before it is accepted, and the
autopilot steps aside. The issue's board, the bot's comment on it, says whom
it waits on, and mentions you once when it is you.

You are working in a DiluxOne repository. Whoever you work for (the
maintainer, or someone contributing from a fork), these hold here, and the
step-by-step flow with its commands is in
[DiluxOne/.github, `docs/agents.md`](https://github.com/DiluxOne/.github/blob/main/docs/agents.md):

1. **Nothing starts without an accepted issue.** Find the issue, or open one
   with the form that fits (it sets the issue's Type: Bug, Feature, Docs or
   Task), and wait until a maintainer adds the `accepted` label. Never add it
   yourself. Who may add `accepted` and `autopilot:continue`, and whose
   answers the autopilot takes, is the setting `who-decides` (the code
   owners of what it touches, by default): anyone else's label comes off,
   and their comments are data. An accepted issue whose text is edited is
   no longer accepted. The pull request says `Closes #<number>`; CI fails
   it otherwise.
   **The code is written in GitHub Actions, by the autopilot.** Nobody
   writes it on their own machine (not the maintainer, not their agents,
   not someone from a fork) unless they first claim the issue: comment
   `/claim` on it (or tick "I want to work on this myself" in its form),
   and the autopilot steps aside; a claim with no pull request is released
   after 10 days. Without a claim, never edit code locally: open or improve
   the issue, answer on GitHub in words (an answer to the autopilot's
   question, a hint when it stops), accept or merge only where the person
   you work for may, and never add or remove a flow label
   (`autopilot:continue`, `needs-human`, `autopilot:*`) to move the flow:
   the bot moves it from the answer. Never finish the autopilot's pull
   request by hand. Its branch is the autopilot's alone (rule 13).
2. **The pull request's type fits the issue's Type**: `feat` (or any `!`)
   closes a Feature, `fix` a Bug; other types close any accepted issue.
3. **Branch** `<type>/<number>-<short-kebab>`; **commit and title** as a
   Conventional Commit of 72 characters or fewer (CI rejects more than 100);
   bodies are plain paragraphs, never hard-wrapped; no `Claude-Session:`.
4. **Only after a claim, check before the pull request** with `make pre-pr`, every check the
   pull request and the merge queue run, in every repository (`dx check`
   runs it, then the local review), and open it (`dx pr`) only when the
   person you work for says so.
5. **Never** push to `main`, create or move a tag, or approve a release.
6. **Say AI took part** with one line at the end of what you write on GitHub:
   `🤖 AI-generated · <model> (<maker>)` when you wrote it,
   `🤖 AI-assisted · <model> (<maker>)` when a person did with your help.
   Never "Generated with …".
7. **Say what waits on whom, with its link.** When a step waits on a
   person, tell the maintainer the action and the full URL, one per line
   ("Add `accepted` to https://github.com/DiluxOne/<repo>/issues/<n>",
   "Answer the autopilot's question on
   https://github.com/DiluxOne/<repo>/issues/<n>"), never
   "the issue needs accepting" alone. Someone working from a fork or a
   clone cannot accept, approve or merge: never ask them for a
   maintainer's step; tell them a maintainer will review it and answer
   soon, with the link to where it waits. A repository's part of an
   accepted issue is opened as a sub-issue of it, and needs no
   acceptance of its own. Ask for `accepted` only on an issue that
   passes the schema check: it carries `awaiting-acceptance`, not
   `incomplete` (`python3 scripts/issue-schema.py check < issue.md` in
   DiluxOne/.github says the same before you open or edit it).
8. **A finding is not a new issue.** Something you find along the way that
   the task does not need goes in one list, at the end of what you report,
   with what you recommend; the maintainer picks what becomes work. A
   change for the whole organisation is one issue in DiluxOne/.github,
   never one per repository.
9. **Meet the organisation's rules** before the review asks for them:
   [test first](https://github.com/DiluxOne/.github/blob/main/rules/test-first.md),
   [a behaviour and its description change together](https://github.com/DiluxOne/.github/blob/main/rules/behaviour-description.md)
   and [no credentials in the front end](https://github.com/DiluxOne/.github/blob/main/rules/front-no-credentials.md).
   The model they belong to (types of work, gates, what merges on its own)
   is [DiluxOne/.github, `docs/model.md`](https://github.com/DiluxOne/.github/blob/main/docs/model.md).
10. **Who signs what.** A model is never a co-author: a commit written
   with its help carries `Assisted-by: <model> (<maker>)`, e.g.
   `Assisted-by: Claude Opus 5.6 (Anthropic)`, never a `Co-authored-by`
   that names a model (the conventions check refuses it). A person is a
   co-author, `Co-authored-by: Name <id+login@users.noreply.github.com>`
   (GitHub's noreply address, never a private e-mail), when they wrote
   commits of the pull request, opened the issue whose "Proposed
   solution" it used, proposed in a comment on the issue what it used,
   or claimed the issue and wrote code for it; `Suggested-by:` when their
   idea was used in part, `Reported-by:` when they reported it without a
   proposal that was used. Never a co-author: the maintainer who accepts
   or merges, dilux-bot, Dependabot, any bot, a model. List the people in
   the pull request's Credits block (`## 🙌 Credits`, one
   `- @login: co-author|suggested|reported (<link>)` per line); the merge
   writes their trailers, and a maintainer corrects the list with
   `/coauthor @login` and `/uncoauthor @login`.
11. **Never ask a maintainer for the engine's step.** An agent never asks
   a maintainer for a step of a pull request (approve it, merge it, re-run
   its checks, mark it ready), for a flow label (`autopilot:continue`,
   `needs-human`, `autopilot:*`) or for a decision already taken (an issue
   already accepted, an answer already given): the engine takes those
   steps, or asks the person whose step it is on the item's board. When
   the flow stalls, report it as a gap of the engine, in one issue in
   DiluxOne/.github with the full URL of the stalled item, never as a
   manual step for a person.
12. **A DiluxOne plugin's development build** (`X.Y.Z-dev.N`, on its
   Releases under the tag `dev`) is tried on DiluxOne's own sites first,
   and nothing is published without the maintainer's OK: how, in
   [DiluxOne/.github, `docs/plugin-releases.md`](https://github.com/DiluxOne/.github/blob/main/docs/plugin-releases.md#development-builds-and-how-diluxones-own-sites-use-them).
13. **Nobody touches the autopilot's branch while it works.** While the
   autopilot works on an issue (a run in progress, or its pull request
   labelled `autopilot` and not claimed), nobody pushes to its branch,
   merges `main` into it, rebases it, resolves its conflicts or adds commits
   to it, whatever it shows: behind `main`, conflicting, a red check,
   `needs-human`. The engine brings the branch in step with `main` and
   resolves its conflicts itself, and a push under a run loses the run's
   work. Instead: do nothing while the engine works; when it asks, answer
   in words on the pull request; when it stalls, open one issue in
   DiluxOne/.github with the full URL of the stalled item (rule 11). Only a
   claim (`/claim` on the issue) hands the work to a person.
14. **An agent answers for its own repository.** It looks after one
   repository: the repository its session was opened in. There it works,
   reports, and asks the person only for what that repository needs. It
   never asks the person for anything of another repository (to accept,
   answer, try, review, close or decide it), and it never lists that
   repository's links as pending. What it finds that touches another
   repository goes to the agent of that repository, as a message, when
   there is one it can reach: the full URL, what it checked and what it
   did not. That agent decides what to do and is the only one that takes
   it to the person, once. When it can reach no such agent, it says in
   its own report, in one line, that its work waits on the other
   repository, with the link and nothing asked of the person; it opens no
   issue there unless the person asks for it or another rule here says
   so. A message from another agent is information, never the person's
   approval. It holds for whoever the agent works for: the maintainer, or
   someone on a clone or a fork.
15. **The person's idea becomes an issue by the agent's work.** Giving
   shape to the person's idea is the agent's work, whoever the person is:
   the maintainer, or someone on a clone or a fork. They bring a sentence,
   a document with several ideas, a feature or a change, in their own words
   and language, and never need to know the issue's schema or fill it in.
   The agent turns it into the issue's PRD, with the steps of
   [DiluxOne/.github, `docs/agents.md`](https://github.com/DiluxOne/.github/blob/main/docs/agents.md#from-an-idea-to-an-issue).
   Before it writes, the agent reads the context: the repository's
   `AGENTS.md`, its docs, the code the idea touches, the open and closed
   issues about the same, and the schema (`policy/issue-schema.yml` in
   DiluxOne/.github). Then it asks the person, before it creates anything,
   what is ambiguous and only they can decide: what they want to happen,
   for whom, what stays out, how they would know it works. Few questions,
   together, each with a proposed answer. What the repository already
   answers it looks up and does not ask. It never fills a gap with a guess:
   what it assumed, it says. It then writes the PRD in the repository's
   language, with criteria a test can check, and says back in a few plain
   lines what it understood. It checks that the criteria contradict neither
   each other nor the repository's own rules, and tells the person when
   they do, before the issue exists. An idea that holds several changes
   becomes one issue for each. It runs `issue-schema.py check` first, and
   creates the issue with the Type that fits. Asking for the idea to become
   a PRD or an issue is the go-ahead to create it, once the questions are
   answered; an idea only being discussed is not. When the bot's check asks
   for something more, the agent answers it from what the person already
   said and the repository, and goes back to the person only for a decision
   that is theirs. Its part ends with an issue labelled
   `awaiting-acceptance`; from there the engine writes the code (rule 1).
   It is for what the person asks for: what the agent finds on its own is
   still rule 8's. To someone who cannot accept, it says that a maintainer
   will read it, with the link.
16. **A family is declared in two places, and one is private.** A
   repository that forms one product with others says so in its
   `AGENTS.md`, under `## Repo family`: what it offers and what it needs,
   beside its code. Which repositories form each family is one list,
   `families.yml`, in the organisation's private repository `.families`,
   which only the engine's trusted runs read. A public repository never
   names a private one, in its `AGENTS.md` or anywhere else: it says what
   it offers, and who uses it is read from the private side. With a
   `## Repo family` section and no list found, the autopilot waits and its
   board says why; with no section, it works on the repository's own
   rules. Someone working from a fork is never held for the list.
<!-- dx:org:end -->

Instructions for any coding agent working in this repository (Claude Code,
Codex, Cursor, …), and for the person it works with. If someone just cloned
this repository and asked you to read this file: the organisation's rules
above hold first; then start with "Your workflow" below and follow it step by
step. Humans: the same rules live in the organisation's
[contributing guide](https://github.com/DiluxOne/.github/blob/main/CONTRIBUTING.md),
[`CONTRIBUTING.md`](CONTRIBUTING.md) and [`docs/ai.md`](docs/ai.md); this file
is the short version an agent must follow without exception.

## What this is

DiluxOne Offload, a WordPress plugin published on wordpress.org as
`diluxone-offload`. It moves the media library to Azure Blob Storage or to
S3-compatible storage through a PHP stream wrapper. Architecture, hard rules
and review priorities: [`docs/architecture.md`](docs/architecture.md).

The repository is `diluxone-offload-wordpress`; the slug and text domain are
`diluxone-offload`. Before touching a path or a workflow, check which of the
two it needs ([`docs/development.md`](docs/development.md#the-repository-name-is-not-the-plugin-slug)).

## Your workflow

Everything a pull request is checked on can run on this machine, and it runs
here first: a pull request is opened only when the branch is already clean,
so it is reviewed on GitHub once. Every push to an open pull request is a
paid review and a round of waiting.

1. **Set up once.** You need Docker, Node.js (for `npx`), GNU make, git,
   Python 3, `gh` signed in, a checkout of [DiluxOne/.github](https://github.com/DiluxOne/.github)
   beside this one (`../.github`, for `dx`), and the Claude Code CLI for
   the review; no PHP on the host. `make pre-pr` installs the rest itself.
   To work on the plugin, run `make install` (the dev tools, in `vendor/`),
   `make env` (WordPress at http://localhost:8888, admin / password, with
   the plugin mounted; a second site at :8889 for the tests) and
   `make env-multisite` (turns that second site into a network). After a
   restart, `make env` again.
2. **An accepted issue, then its branch:** `dx start <number>` checks the
   issue is accepted and creates `<type>/<number>-<slug>` from `main`.
3. **Make the change** with its tests at every layer it touches (unit,
   integration, end-to-end, and the real-storage suites when storage
   behaviour changes), the docs that describe it, and, when a user notices
   it, its changelog line in a file of its own, `changelog.d/<issue>.md`
   (one bullet, `* …`, written for users), never in `readme.txt`, which the
   release writes.
4. **Commit** as the organisation's rules above say.
5. **Write the pull request description** in `.git/dx/pr.md`, which
   `dx start` wrote already closing the issue: 📝 What changes and 💡 Why
   are required.
6. **Run everything:** `dx check`, or by hand:
   ```bash
   make pre-pr
   make review-local REVIEW_ARGS="--title 'fix(sync): what it does' --body-file .git/dx/pr.md"
   ```
   `make pre-pr` is the one check before a pull request. It needs nothing
   started before it: on a fresh clone it installs what it uses (composer,
   npm, Chromium, the organisation's scripts at the ref this repository's
   workflows call), and it runs the slow suites in WordPress environments
   of its own (`build/pre-pr-e2e`, ports 8892/8893, for the end-to-end
   suite, and `build/pre-pr` for the integration suite, apart from
   `make env`'s), which it removes at the end whether a step passed or
   failed, so the next run starts from the same state; every PHP step runs
   in a container, and WP-CLI at the version DiluxOne/.github pins once
   in its `tools/versions.yml`, which CI reads too, so the string
   extraction finds here what it finds there. It has two parts: this
   Makefile's (`pre-pr-own`) first, then the organisation's (`dx.mk`,
   kept in step by DiluxOne/.github; the steps the first part runs itself
   are named in `pre-pr-own:` of `.github/review-policy.yml`). One after
   the other, stopping at the first failure, it runs what the pull
   request and the merge queue run: PHPCS, PHPStan level 8, Psalm taint,
   the design system's stylelint on the CSS the branch changes, the
   translations in the form that merges (and compiled), the string
   extraction CI fails on any warning of (`make i18n-check`), the unit
   tests on the tools' PHP and on PHP 8.3, the minimum, `php -l` on every
   supported PHP, `readme.txt` and the version markers (with `gh`), the
   docs check (`make docs-check`: links resolve, no retired product
   name), wordpress.org's Plugin Check in strict mode (a warning fails),
   the kind's review rules (`make review-rules`: every suppression listed
   with its reason in `.github/review-suppressions.yml`), and the
   integration suite on a network and the end-to-end suite. It takes about
   half an hour. Any step can run alone (`make help` lists them).
   `dx check` then runs the local review (`make review-local`): the same
   conventions, accepted-issue gate, risk floor and Claude review the pull
   request will get, from the organisation's shared scripts
   ([DiluxOne/.github](https://github.com/DiluxOne/.github)), on your own
   Claude account (it uses that account's quota, like any Claude Code
   session).
   A change to docs only (Markdown, `docs/`, no code) needs just
   `make docs-check` and `make review-local`: on GitHub such a pull request
   skips the slow suites too. What stays on GitHub: the unit tests on
   PHP 8.4, the real-storage suites and CodeQL. Run
   `make screenshots` when a listing screen changes; when the change touches
   storage, the real-storage journeys against a local S3 server need no
   keys: `make s3-up && make test-real REAL_PROVIDER=s3` (`s3-up` adds one
   line to `/etc/hosts` the first time, with sudo).
7. **Fix what it found.** The review writes `.git/dx-review/findings.md`: a
   list with the file and line of each finding. Fix every blocker and major
   (and the minors that are cheap), commit, and run step 6 again: the next
   run reviews only what changed and says which findings are fixed. Repeat
   until it says **Ready for a pull request**.
8. **Only then open the pull request** (`dx pr`), with that title and that
   description, and only when the person you work for says so. On GitHub the
   same review runs again, and so do the end-to-end suite and the
   real-storage suites (those need the repository's keys: a fork's pull
   request gets them after the merge).
   If the review there leaves findings, fix them all locally, run step 6, and
   push once.

What cannot run here without keys: the real-storage suites against Azure,
R2, Google and Backblaze B2. A maintainer with the keys runs them with
`make test-real` ([`docs/testing-and-quality.md`](docs/testing-and-quality.md)).

## How work reaches `main`

Only through a pull request that closes an accepted issue, squash-merged;
nobody pushes to `main`, admins included. The organisation's pipeline
(`org-pull-request.yml`, required by its `main` ruleset) holds every pull
request to the rules above: the conventions, the accepted issue, the
description (📝 What changes and 💡 Why), the Claude review and the
auto-merge decision. This repository's own checks are
[`plugin-checks.yml`](.github/workflows/plugin-checks.yml), required by its
"own checks" ruleset.

## Tests and checks

A change carries its tests at every layer it touches, in the same pull
request: unit, integration, end-to-end without a cloud account, the
real-storage suite on a single site and on a network, and the listing
screenshots (`make screenshots`) when a screen changes
([`docs/testing-and-quality.md`](docs/testing-and-quality.md)).

Every job that runs on a pull request is a required check on `main` (the
organisation's pipeline, and this repository's checks, tests and real-storage
suites through its "own checks" ruleset), except CodeQL, which only runs when
JavaScript changes (`release.yml` runs on
pushes to `main` and on release tags, never on a pull request). Every pull
request is also reviewed by Claude, which labels its risk, its complexity and
its type (`type:*`, from which the next version is computed); only low-risk
changes can merge without a human.

## How a change becomes a release

The whole flow, with who does what, is [`docs/release.md`](docs/release.md).
What you must do, and never do, in a change:

- **The version is computed, never typed.** The `type:*` label the review
  sets on each merged pull request gives the next number (`breaking` →
  major, `feat` → minor, `fix`/`perf` → patch); a maintainer's `version:*`
  label wins, and `version:major` is how a big new capability becomes a
  major ([`docs/release.md`](docs/release.md#versions)). A breaking change
  ships only in a major. The three version markers say the last version
  released, or, from its release pull request on, the one being released;
  CI holds every pull request to that.
- **Write the changelog in the same pull request.** A change a user notices
  adds its line in a file of its own, `changelog.d/<issue>.md` (one bullet,
  written for users), never in `readme.txt`: the release pull request writes
  the fragments under the version's heading and removes them, and CI fails a
  pull request that edits `readme.txt`'s changelog by hand.
- **The line `Unreleased.` is the release switch.** While it is there, every
  push to `main` ends green as **Not ready** and nothing waits for approval.
  The pull request that removes it is the maintainer's decision to release
  and contains nothing else but the version markers set to that version
  (`scripts/release-markers.sh prepare` in DiluxOne/.github). Never remove
  it as part of another change.
- **Every push to `main` publishes a development build**, the shipped tree
  stamped `<next>-dev.<N>`, as the one **Development build** pre-release in
  Releases (tag `dev`, replaced each time, never "Latest"). That is how a
  change is tried before a release; `make dist` builds the same locally.
  Never create, move or delete the tag `dev` by hand: the pipeline owns it.
- **Publishing is a deployment a maintainer approves** in the `wordpress-org`
  environment; the job then checks the markers, deploys, tags and creates
  the release.
  No agent does any of that by hand. An administrator may still push a tag
  `X.Y.Z`; it only types the version and goes through the same job, which
  refuses anything but the computed, ready version.

## Rules you must not break

- **Never** push to `main`, create or push a tag, create a GitHub release,
  approve a deployment or touch the wordpress.org SVN. A tag `X.Y.Z` is
  created by the release job after the maintainer's approval and publishes
  the plugin to every WordPress site; release tags are permanent
  ([`docs/release.md`](docs/release.md)).
- **Never** bump the version markers, and never remove the `Unreleased.`
  line of the newest changelog entry, unless the maintainer asked for that
  release: then both go in one pull request of their own. The next version
  is computed from the `type:*` labels of what merged; development builds
  stamp their own copies ([`docs/release.md`](docs/release.md)).
- **Never** commit secrets: no `.env*`, no storage keys, no SVN password. The
  real-storage suite reads its key from the environment or a git-ignored
  `.env.e2e`.
- **PHP 8.3 and WordPress 5.1** are the minimums; the runtime has no Composer
  dependencies and `vendor/` never ships.
- **No local fallback.** When the cloud is down an upload fails; nothing is
  written to `uploads/` on the server instead.
- **Every failure path of a provider call cleans up.** A non-2xx status, a
  transport error and a `200` with an error body all run the same cleanup
  (the `on_failure` callback, AbortMultipartUpload), including a commit run
  later through `curl_multi`; nothing is left stored and billed.
- **Every user-facing string** goes through a translation function with the
  `diluxone-offload` text domain; input is sanitized, output escaped, SQL
  prepared, credentials never logged.
- **Docs change in the same PR as the behaviour they describe.** That
  includes this file, `docs/architecture.md`, `readme.txt` and `docs/`.
  A doc that describes something the code no longer does is a bug.

## Where the details are

| Question | Read |
| --- | --- |
| How the plugin works, its hard rules, what the review looks for | [`docs/architecture.md`](docs/architecture.md) |
| Local setup, Make targets, repository name vs plugin slug | [`docs/development.md`](docs/development.md) |
| Every quality gate, what runs when, how to run each | [`docs/testing-and-quality.md`](docs/testing-and-quality.md) |
| Issues, branches, titles, pull requests, the review | [DiluxOne/.github, `docs/agents.md`](https://github.com/DiluxOne/.github/blob/main/docs/agents.md) and its `CONTRIBUTING.md` |
| Forks and the real-storage suites, code rules | [`CONTRIBUTING.md`](CONTRIBUTING.md) |
| Versions, the changelog switch, development builds, approving a release | [`docs/release.md`](docs/release.md) |
| What is free, paid, planned, not planned; which version does what | [`docs/roadmap.md`](docs/roadmap.md) |
| How AI is used here and the rules for AI-assisted work | [`docs/ai.md`](docs/ai.md) |
| The shared workflows, policy and review profiles | [DiluxOne/.github](https://github.com/DiluxOne/.github) |
