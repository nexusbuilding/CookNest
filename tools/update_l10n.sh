#!/bin/sh
# Collects all translatable strings (Vue/TS tr(), PHP exceptions and $l10n->t()) and regenerates l10n/de*.
set -e
cd "$(dirname "$0")/.."
tmp=$(mktemp)
{
	grep -rhoE "\btr\('([^'\\\\]|\\\\.)*'" src | sed -E "s/^tr\('//; s/'$//"
	grep -rhoE "(Exception|->t)\('([^'\\\\]|\\\\.)*'" lib | sed -E "s/^[^']*'//; s/'$//" | sed "s/\\\\'/'/g"
	printf "The AI service\nThe web search\n"
} | sort -u > "$tmp"
python3 -I tools/l10n_de.py "$tmp" l10n
rm -f "$tmp"
