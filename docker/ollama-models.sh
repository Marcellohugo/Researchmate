#!/bin/sh
set -eu

for model in "$OLLAMA_CHAT_MODEL" "$OLLAMA_EMBED_MODEL"; do
    if ! ollama show "$model" >/dev/null 2>&1; then
        ollama pull "$model"
    fi
    ollama show "$model" >/dev/null
    printf 'Model siap: %s\n' "$model"
done
