/**
 * Editor side of the Bogofy Offers block.
 *
 * The block is dynamic: PHP renders it (OffersList::render_block), so the
 * editor previews the server output and saves nothing but the attributes.
 */
import { registerBlockType } from "@wordpress/blocks";
import { createElement as el, Fragment } from "@wordpress/element";
import { __ } from "@wordpress/i18n";
import { InspectorControls, useBlockProps } from "@wordpress/block-editor";
import { PanelBody, RangeControl, ToggleControl } from "@wordpress/components";
import ServerSideRender from "@wordpress/server-side-render";

function Edit({ attributes, setAttributes }) {
  const blockProps = useBlockProps();

  return el(
    Fragment,
    null,
    el(
      InspectorControls,
      null,
      el(
        PanelBody,
        { title: __("Offers", "bogofy") },
        el(RangeControl, {
          label: __("Most offers to show (0 shows all)", "bogofy"),
          value: attributes.limit,
          min: 0,
          max: 24,
          onChange: (limit) => setAttributes({ limit: limit || 0 }),
        }),
        el(ToggleControl, {
          label: __("Show products", "bogofy"),
          checked: attributes.showProducts,
          onChange: (showProducts) => setAttributes({ showProducts }),
        }),
      ),
    ),
    el(
      "div",
      blockProps,
      el(ServerSideRender, { block: "bogofy/offers", attributes }),
    ),
  );
}

registerBlockType("bogofy/offers", {
  edit: Edit,
  save: () => null,
});
