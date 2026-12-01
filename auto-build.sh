#!/usr/bin/env bash
set -e

if [ -z "$GEMINI_API_KEY" ]; then
  echo "Enter your Google AI Studio GEMINI_API_KEY:"
  read -rs GEMINI_API_KEY
  export GEMINI_API_KEY
fi

# Start the rate-limit guard proxy in background
node scripts/gemini-guard-proxy.mjs &
PROXY_PID=$!
trap "kill $PROXY_PID 2>/dev/null || true" EXIT
sleep 1

PROMPT="Read AGENTS.md and PROGRESS_LEDGER.md. Execute the single next unchecked task, verify syntax/build, update PROGRESS_LEDGER.md, commit your work, and end with DONE."

while grep -q "\- \[ \]" PROGRESS_LEDGER.md; do
  NEXT_TASK=$(grep -m1 "\- \[ \]" PROGRESS_LEDGER.md)
  echo "=================================================="
  echo "🚀 Starting fresh session for: $NEXT_TASK"
  echo "=================================================="

  opencode run "$PROMPT"

  echo "⏸️  Cooling down 15s before next task..."
  sleep 15
done

echo "🎉 All tasks in PROGRESS_LEDGER.md are complete!"
