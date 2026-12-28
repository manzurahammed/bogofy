#!/usr/bin/env bash
#
# install-wc-tests.sh [wc-version]
#
# Puts WooCommerce into the test WordPress (WP_CORE_DIR, as set up by
# install-wp-tests.sh) for the integration tests. Default: latest stable.
#
set -euo pipefail

WC_VERSION=${1-latest-stable}
TMPDIR=${TMPDIR-/tmp}
TMPDIR=$(echo "$TMPDIR" | sed -e "s/\/$//")
WP_CORE_DIR=${WP_CORE_DIR-$TMPDIR/wordpress}
PLUGINS_DIR="$WP_CORE_DIR/wp-content/plugins"

if [[ -f "$PLUGINS_DIR/woocommerce/woocommerce.php" ]]; then
    echo "WooCommerce already installed in $PLUGINS_DIR."
    exit 0
fi

[[ $WC_VERSION =~ ^(latest-stable|[0-9]+\.[0-9]+(\.[0-9]+)?)$ ]] \
    || { echo "WooCommerce version '$WC_VERSION' is not latest-stable or X.Y[.Z]." >&2; exit 1; }

mkdir -p "$PLUGINS_DIR"
ZIP="$TMPDIR/woocommerce-$WC_VERSION.zip"
curl -sSfL --proto '=https' --proto-redir '=https' "https://downloads.wordpress.org/plugin/woocommerce.$WC_VERSION.zip" -o "$ZIP"
unzip -q "$ZIP" -d "$PLUGINS_DIR"
rm -f "$ZIP"
grep -m1 "Version:" "$PLUGINS_DIR/woocommerce/woocommerce.php"
