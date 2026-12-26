#!/bin/bash
# For maintainers of the Windrose plugins: copies Windrose Common (the shared library, whose source is this
# repository's common/ folder) into the checkout of another Windrose plugin. That plugin's common/ folder is replaced;
# the text domain in the copy becomes that plugin's, which is the name of its folder (windrose-<name>); bootstrap.php
# is copied unchanged. Run it after every change to common/, once for each other Windrose plugin.
# Usage: bash bin/sync-common.sh <folder of the other plugin>
# For example, with https://github.com/webpresencecare/windrose-anchors checked out next to this repository:
#   bash bin/sync-common.sh ../windrose-anchors
set -euo pipefail
source_dir="$(cd "$(dirname "$0")/.." && pwd)/common"
target="$(cd "$1" && pwd)"
slug=$(basename "$target")
case "$slug" in windrose-helm) echo "windrose-helm holds the source." >&2; exit 1 ;; windrose-*) ;; *) echo "Not a Windrose plugin: $slug" >&2; exit 1 ;; esac
rm -rf "$target/common"
cp -r "$source_dir" "$target/common"
grep -rl "'windrose-helm'" "$target/common" | xargs -r sed -i "s/'windrose-helm'/'$slug'/g"
echo "Windrose Common $(grep -oE "\] = '[0-9.]+'" "$source_dir/bootstrap.php" | grep -oE '[0-9.]+') copied to $slug/common (text domain $slug)."
