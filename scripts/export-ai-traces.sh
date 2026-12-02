#!/bin/sh
# Export des traces d'usage de l'IA (Linux / macOS / Git Bash).
# Usage (depuis le dossier du projet) : sh scripts/export-ai-traces.sh
set -e
DIR=$(cd "$(dirname "$0")" && pwd)
PYTHON=$(command -v python3 || command -v python || true)
if [ -z "$PYTHON" ]; then
    echo "Python 3 est nécessaire." >&2
    exit 1
fi
PYTHONIOENCODING=utf-8 exec "$PYTHON" -I "$DIR/export_ai_traces.py" "$@"
