#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
tag="${1:?Expected a tag such as v1.0.0}"
[[ "$tag" =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]] || exit 2
archive="AezaManager-$tag-hosting.zip"

# Only read runtime files from the checked-out commit. Never walk the working tree.
git archive --format=zip --output="$archive" HEAD -- \
  LICENSE INSTALL.md setup.php reset-password.php public/index.php \
  public/assets/{app.js,fa.woff2,font-license.txt,rack.svg,style.css,ui.css} \
  src/{Aeza,billing,en,locale,store,view,wallet}.php \
  src/icons/LICENSE 'src/icons/*.svg' docs/{daisyui,tailwindcss}-LICENSE.txt
unzip -tq "$archive"
sha256sum "$archive" > "$archive.sha256"
