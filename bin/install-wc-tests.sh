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

[[ $WC_VERSION =~ ^(latest-stable|[0-9]+\.[0-9]+(\.[0-9]+)?)$ ]] \
    || { echo "WooCommerce version '$WC_VERSION' is not latest-stable or X.Y[.Z]." >&2; exit 1; }

if [[ -f "$PLUGINS_DIR/woocommerce/woocommerce.php" ]]; then
    INSTALLED=$(grep -m1 "Version:" "$PLUGINS_DIR/woocommerce/woocommerce.php" | sed -E 's/.*Version:[[:space:]]*//')

    # An explicit version must match what's there; latest-stable keeps any install.
    if [[ $WC_VERSION != "latest-stable" && $INSTALLED != "$WC_VERSION" ]]; then
        echo "WooCommerce $INSTALLED is installed in $PLUGINS_DIR, not $WC_VERSION." >&2
        echo "Remove $PLUGINS_DIR/woocommerce and run this again to install $WC_VERSION." >&2
        exit 1
    fi

    echo "WooCommerce $INSTALLED already installed in $PLUGINS_DIR."
    exit 0
fi

mkdir -p "$PLUGINS_DIR"
ZIP="$TMPDIR/woocommerce-$WC_VERSION.zip"
curl -sSfL --proto '=https' --proto-redir '=https' "https://downloads.wordpress.org/plugin/woocommerce.$WC_VERSION.zip" -o "$ZIP"
unzip -q "$ZIP" -d "$PLUGINS_DIR"
rm -f "$ZIP"
grep -m1 "Version:" "$PLUGINS_DIR/woocommerce/woocommerce.php"
