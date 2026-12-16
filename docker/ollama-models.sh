#!/bin/sh
set -eu

set -- "$OLLAMA_EMBED_MODEL"
if [ "${AI_CHAT_PROVIDER:-ollama}" = "ollama" ]; then
    set -- "$OLLAMA_CHAT_MODEL" "$@"
fi
for model in "$@"; do
    if ! ollama show "$model" >/dev/null 2>&1; then
        ollama pull "$model"
    fi
    ollama show "$model" >/dev/null
    printf 'Model siap: %s\n' "$model"
done
