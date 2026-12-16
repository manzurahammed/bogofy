import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';

// Shared alias so components can use `@/…` imports in either build.
const srcAlias = { '@': path.resolve(__dirname, 'frontend/src') };

/**
 * The block cart/checkout script is built separately (`vite build --mode cart`)
 * because it needs a different output shape than the admin app: a self-contained
 * IIFE with the WordPress/WooCommerce packages externalized to their runtime
 * globals — versus the app's ESM + code-splitting + bundled deps.
 */
const cartExternals = {
  '@wordpress/element': 'wp.element',
  '@wordpress/plugins': 'wp.plugins',
  '@wordpress/i18n': 'wp.i18n',
  '@woocommerce/blocks-checkout': 'wc.blocksCheckout',
};

const cartConfig = {
  build: {
    outDir: 'assets/build',
    // Keep the admin app build (main.js/main.css) that already ran.
    emptyOutDir: false,
    lib: {
      entry: path.resolve(__dirname, 'frontend/src/cart-blocks/index.js'),
      formats: ['iife'],
      name: 'bogofyCart',
      fileName: () => 'cart-blocks.js',
    },
    rollupOptions: {
      external: Object.keys(cartExternals),
      output: { globals: cartExternals },
    },
  },
  resolve: { alias: { ...srcAlias } },
};

/**
 * The Bogofy Offers block's editor script, built like the cart script: an IIFE
 * that uses the editor's own WordPress packages (`vite build --mode offers`).
 */
const offersExternals = {
  '@wordpress/blocks': 'wp.blocks',
  '@wordpress/element': 'wp.element',
  '@wordpress/i18n': 'wp.i18n',
  '@wordpress/block-editor': 'wp.blockEditor',
  '@wordpress/components': 'wp.components',
  '@wordpress/server-side-render': 'wp.serverSideRender',
};

const offersConfig = {
  build: {
    outDir: 'assets/build',
    emptyOutDir: false,
    lib: {
      entry: path.resolve(__dirname, 'frontend/src/offers-block/index.js'),
      formats: ['iife'],
      name: 'bogofyOffersBlock',
      fileName: () => 'offers-block.js',
    },
    rollupOptions: {
      external: Object.keys(offersExternals),
      output: { globals: offersExternals },
    },
  },
  resolve: { alias: { ...srcAlias } },
};

/**
 * The product-page countdown script (`vite build --mode countdown`): a small
 * IIFE using WordPress's runtime i18n for its plurals.
 */
const countdownExternals = { '@wordpress/i18n': 'wp.i18n' };

const countdownConfig = {
  build: {
    outDir: 'assets/build',
    emptyOutDir: false,
    lib: {
      entry: path.resolve(__dirname, 'frontend/src/countdown/index.js'),
      formats: ['iife'],
      name: 'bogofyCountdown',
      fileName: () => 'countdown.js',
    },
    rollupOptions: {
      external: Object.keys(countdownExternals),
      output: { globals: countdownExternals },
    },
  },
  resolve: { alias: { ...srcAlias } },
};

const appConfig = {
  plugins: [react()],
  root: 'frontend',
  base: '/wp-content/plugins/bogofy/assets/build/',
  build: {
    outDir: '../assets/build',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: path.resolve(__dirname, 'frontend/src/main.jsx'),
      output: {
        entryFileNames: '[name].js',
        chunkFileNames: '[name]-[hash].js',
        assetFileNames: '[name][extname]',
      },
    },
  },
  resolve: {
    alias: {
      ...srcAlias,
      // Use WordPress's runtime i18n instead of bundling @wordpress/i18n.
      '@wordpress/i18n': path.resolve(__dirname, 'frontend/src/utils/i18n-shim.js'),
    },
  },
};

const configs = {
  cart: cartConfig,
  offers: offersConfig,
  countdown: countdownConfig,
};

export default defineConfig(({ mode }) => configs[mode] || appConfig);
