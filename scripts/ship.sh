#!/usr/bin/env bash
# One command from finished work on your Mac to the live site:   npm run ship -- "What changed"
# It checks, commits, pushes, opens the pull request page, waits until you merge it and CI on main is green,
# then deploys. You only click "Create pull request" and "Merge".
# Stopped halfway (Ctrl + C, no internet)? Run `npm run ship` again: it continues from where it was.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

REPO=${SHIP_REPO:-itswilgen/AYOS}
SERVER=${SHIP_SERVER:-ayos-vps}       # the shortcut in ~/.ssh/config
POLL=${SHIP_POLL_SECONDS:-60}         # GitHub allows 60 anonymous questions an hour, so not faster than this
message=${1:-}
step() { printf '\n==> %s\n' "$1"; }
stop() { printf '\n%s\n' "$1" >&2; exit 1; }

git fetch -q origin

# Merged when every change on this branch is also on main (works for merge, squash of one commit, and rebase).
merged() { ! git cherry origin/main HEAD | grep -q '^+'; }

if [ -n "$(git status --porcelain)" ]; then
  [ -n "$message" ] || stop 'Say what changed: npm run ship -- "Fix the cookie popup"'

  step "1/6 Files that will be committed"
  git status --short --untracked-files=all
  read -r -p "Did you try it, and is this list right? (y/n) " answer || answer=n
  [ "$answer" = y ] || stop "Stopped. Nothing was changed."

  # The repository is public: a pushed secret is a leaked secret.
  git add -A
  files=$(git diff --cached --name-only --diff-filter=d | grep -E '(^|/)(\.env(\..*)?|id_(rsa|ed25519)|.*\.(pem|key|p12))$' | grep -vE '\.example$' || true)
  lines=$(git diff --cached --unified=0 | grep -cE '^\+.*(BEGIN [A-Z ]*PRIVATE KEY|sk_(live|test)_[A-Za-z0-9]{16}|(^|[^A-Za-z0-9])re_[A-Za-z0-9_]{20}|GOCSPX-[A-Za-z0-9_-]{16})' || true)
  if [ -n "$files" ] || [ "$lines" != 0 ]; then
    git reset -q
    stop "This looks like a secret (${files:-a key inside a file}). Nothing was committed. Remove it, then try again."
  fi

  step "2/6 Checks: types, lint, tests, build"
  if ! { npm run typecheck && npm run lint && npm test && npm run build; }; then
    git reset -q
    stop "A check failed, so nothing was committed. Fix it, then run the same command again."
  fi

  step "3/6 Commit and push"
  # On main, or on a branch that is already merged: start a new branch, named after the message.
  if merged; then
    name=$(printf '%s' "$message" | tr '[:upper:]' '[:lower:]' | tr -cs 'a-z0-9' '-' | cut -c1-40 | sed 's/^-*//; s/-*$//')
    branch="ship/${name:-update}"
    if git show-ref -q "refs/heads/$branch" "refs/remotes/origin/$branch"; then branch="$branch-$(date +%m%d%H%M%S)"; fi
    git switch -q --no-track -c "$branch" origin/main || stop "Your changes touch files that are newer on main. Run: git stash, git switch main, git pull, git stash pop. Then try again."
  fi
  git commit -q -m "$message"
fi

if merged; then
  step "Nothing new to push: going straight to the deploy"
else
  branch=$(git branch --show-current)
  [ -n "$branch" ] && [ "$branch" != main ] || stop "You have commits directly on main. Ask for help before pushing them."
  git push -q -u origin "$branch"
  step "4/6 Opening the pull request page. Create it, wait for green checks, then merge"
  url="https://github.com/$REPO/compare/main...$branch?expand=1"
  echo "$url"
  open "$url" || true
  echo "Waiting for the merge (Ctrl + C is safe; run \"npm run ship\" later to continue)..."
  until merged; do
    sleep "$([ "$POLL" = 0 ] && echo 0 || echo 15)"
    git fetch -q origin || true
  done
fi

step "5/6 Waiting for green CI on main"
commit=$(git rev-parse origin/main)
for attempt in $(seq 1 30); do
  # Both jobs (frontend and backend) must have finished.
  result=$(curl -fsS "https://api.github.com/repos/$REPO/commits/$commit/check-runs" 2>/dev/null | node -e '
    let text = ""
    process.stdin.on("data", (part) => { text += part }).on("end", () => {
      let runs = []
      try { runs = JSON.parse(text).check_runs } catch { /* no answer yet */ }
      if (runs.some((run) => run.status === "completed" && !["success", "skipped", "neutral"].includes(run.conclusion))) console.log("failed")
      else if (runs.length >= 2 && runs.every((run) => run.status === "completed")) console.log("green")
      else console.log("waiting")
    })' || echo waiting)
  [ "$result" != waiting ] && break
  sleep "$POLL"
done
[ "$result" != failed ] || stop "CI failed on main, so nothing was deployed. See https://github.com/$REPO/actions"
[ "$result" = green ] || stop "CI is still not finished. Run \"npm run ship\" again in a few minutes."

step "6/6 Deploying $(git log -1 --format='%h %s' origin/main)"
ssh -t "$SERVER" 'cd ~/AYOS && ./deploy/deploy.sh'
