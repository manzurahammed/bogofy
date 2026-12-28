import React from "react";
import { __ } from "@wordpress/i18n";
import SettingsRow from "./SettingsRow";

function ToggleButton({ on, onClick }) {
  return (
    <button
      type="button"
      className={`bogo-toggle${on ? " bogo-toggle--on" : ""}`}
      onClick={onClick}
    />
  );
}

function StorefrontBadgesSection({ formData, onToggle, onChange }) {
  return (
    <div>
      <div className="bogo-section-header" style={{ margin: "0 0 12px" }}>
        <div className="bogo-section-header__title">
          {__("Storefront badges", "bogofy")}
        </div>
        <div className="bogo-section-header__meta">
          {__("Visible to shoppers", "bogofy")}
        </div>
      </div>
      <div className="bogo-settings-list">
        <SettingsRow
          name={__("Enable plugin", "bogofy")}
          desc={__(
            "Turn all Bogofy functionality on or off globally.",
            "bogofy",
          )}
        >
          <ToggleButton
            on={formData.enabled}
            onClick={() => onToggle("enabled")}
          />
        </SettingsRow>
        <SettingsRow
          name={__("Show “Bogofy” badge on product cards", "bogofy")}
          desc={__(
            "Highlights eligible products in shop & category pages.",
            "bogofy",
          )}
        >
          <ToggleButton
            on={formData.show_shop_badges}
            onClick={() => onToggle("show_shop_badges")}
          />
        </SettingsRow>
        <SettingsRow
          name={__("Show product page messages", "bogofy")}
          desc={__(
            "Display Bogofy offer messages on individual product pages.",
            "bogofy",
          )}
        >
          <ToggleButton
            on={formData.show_product_page_messages}
            onClick={() => onToggle("show_product_page_messages")}
          />
        </SettingsRow>
        <SettingsRow
          name={__("Show a countdown for offers ending soon", "bogofy")}
          desc={__(
            "Adds “Ends in 2 days 04:13:22” to product page messages for offers with an end date. Uses the store's timezone.",
            "bogofy",
          )}
        >
          <ToggleButton
            on={formData.show_countdown}
            onClick={() => onToggle("show_countdown")}
          />
        </SettingsRow>
        {formData.show_countdown && (
          <SettingsRow
            name={__("Countdown window", "bogofy")}
            desc={__(
              "Show the countdown when an offer ends within this many days.",
              "bogofy",
            )}
          >
            <span className="bogo-row" style={{ gap: 8 }}>
              <input
                className="bogo-form-input"
                type="number"
                name="countdown_window_days"
                min={1}
                max={365}
                value={formData.countdown_window_days}
                onChange={onChange}
                style={{ width: 90 }}
                aria-label={__("Countdown window in days", "bogofy")}
              />
              {__("days", "bogofy")}
            </span>
          </SettingsRow>
        )}
        <SettingsRow
          name={__("Show gift details in cart", "bogofy")}
          desc={__(
            "Style free gift rows with a badge, gift note and savings row. When off, the default cart design is used.",
            "bogofy",
          )}
        >
          <ToggleButton
            on={formData.show_cart_gift}
            onClick={() => onToggle("show_cart_gift")}
          />
        </SettingsRow>
        <SettingsRow
          name={__("Free item label", "bogofy")}
          desc={__("Label shown next to free items in cart.", "bogofy")}
        >
          <input
            className="bogo-form-input"
            name="free_item_label"
            value={formData.free_item_label}
            onChange={onChange}
            style={{ width: 260 }}
          />
        </SettingsRow>
      </div>
    </div>
  );
}

export default StorefrontBadgesSection;
