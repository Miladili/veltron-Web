#!/usr/bin/env bash
#
# Build the installable plugin ZIP.
#
#   ./build-zip.sh            -> veltron-commerce-<version>.zip in the repo root
#
# The archive contains a single top-level `veltron-commerce/` directory, which is
# what WordPress' "Upload Plugin" expects. The version is read from the plugin
# header so the file name can never drift from WSP_VERSION.
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SRC="$ROOT/veltron-commerce"

VERSION="$(sed -n "s/^ \* Version: *\([0-9.]*\).*/\1/p" "$SRC/veltron-commerce.php" | head -1)"
if [ -z "$VERSION" ]; then
	echo "Could not read the version from veltron-commerce.php" >&2
	exit 1
fi

OUT="$ROOT/veltron-commerce-$VERSION.zip"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

mkdir -p "$STAGE/veltron-commerce"
# Copy the plugin, minus VCS metadata, editor droppings and caches.
tar -C "$SRC" \
	--exclude='.git' \
	--exclude='.git*' \
	--exclude='.DS_Store' \
	--exclude='__pycache__' \
	--exclude='*.pyc' \
	--exclude='*.orig' \
	--exclude='*.rej' \
	--exclude='*~' \
	--exclude='Thumbs.db' \
	-cf - . | tar -C "$STAGE/veltron-commerce" -xf -

rm -f "$OUT"
( cd "$STAGE" && zip -qr -X "$OUT" veltron-commerce )

echo "Built: $(basename "$OUT")  ($(du -h "$OUT" | cut -f1))"
echo "Files: $(unzip -l "$OUT" | tail -1 | awk '{print $2}')"
echo "Version: $VERSION"
