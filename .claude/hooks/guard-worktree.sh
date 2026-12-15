#!/usr/bin/env bash
# PreToolUse(Edit|Write) hook — require feature edits to happen in a git worktree
# (../<repo>-*, cut from dev), never in the main checkout. Worktrees live OUTSIDE the
# main checkout root, so any non-allowlisted file under the main root is blocked.
# Exit 2 blocks. Override once with: export ALLOW_MAIN_EDIT=1.
INPUT=$(cat)
FILE=$(echo "$INPUT" | python3 -c \
  "import sys,json; print(json.load(sys.stdin).get('input',{}).get('file_path',''))" 2>/dev/null)
[ -z "$FILE" ] && exit 0
[ "${ALLOW_MAIN_EDIT:-}" = "1" ] && exit 0
MAIN_ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
case "$FILE" in
  "$MAIN_ROOT"/.claude/*) exit 0 ;;                        # config, hooks, skills, plans
  "$MAIN_ROOT"/CLAUDE.md|"$MAIN_ROOT"/AGENTS.md) exit 0 ;; # workflow docs
  *.md) exit 0 ;;                                          # markdown docs (non-code)
  "$MAIN_ROOT"/*) ;;                                       # else under main root → block
  *) exit 0 ;;                                             # outside main root (worktrees, etc.)
esac
echo "BLOCKED: edit inside a worktree, not the main checkout ($MAIN_ROOT)." >&2
echo "Start work via the worktree-enforce skill, or:" >&2
echo "  git fetch origin dev && git worktree add ../\$(basename \"\$MAIN_ROOT\")-<slug> -b feat/<slug> origin/dev" >&2
echo "then edit inside that worktree. Trivial one-off? export ALLOW_MAIN_EDIT=1." >&2
exit 2
