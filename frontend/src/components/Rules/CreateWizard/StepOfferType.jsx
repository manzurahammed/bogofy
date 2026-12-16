import React from "react";
import { __ } from "@wordpress/i18n";
import { BoxIcon, GiftIcon } from "../../Icons";
import { ruleTypes } from "./constants";

// Step 1: Offer type
function StepOfferType({ formData, setFormData }) {
  const selectType = (ruleType) =>
    setFormData((p) => ({
      ...p,
      rule_type: ruleType,
      // Discounted offers start as a percentage (kept if the type is unchanged);
      // the rest give a free item.
      discount_type:
        ruleType !== "buy_x_get_x_discounted"
          ? "free"
          : p.rule_type === ruleType
            ? p.discount_type
            : "percentage",
      discount_value:
        p.discount_value === "" || p.discount_value === undefined
          ? 100
          : p.discount_value,
      // A spend offer has no trigger product: every paid item counts.
      ...(ruleType === "spend_get_gift"
        ? { apply_to: "all_products", buy_quantity: 1 }
        : {}),
    }));

  return (
    <div className="bogo-wizard__card">
      <div className="bogo-wizard__title">
        {__("Choose offer type", "bogofy")}
      </div>
      <div className="bogo-wizard__subtitle">
        {__(
          "The structure of your rule — determines what other steps look like.",
          "bogofy",
        )}
      </div>
      <div
        className="bogo-type-grid"
        role="radiogroup"
        aria-label={__("Offer type", "bogofy")}
      >
        {/* Native radios: the browser gives one Tab stop and arrow-key selection. */}
        {ruleTypes.map((t) => (
          <label
            key={t.value}
            className={`bogo-type-card${formData.rule_type === t.value ? " bogo-type-card--selected" : ""}`}
          >
            <input
              type="radio"
              className="bogo-type-card__input"
              name="bogo-offer-type"
              value={t.value}
              checked={formData.rule_type === t.value}
              onChange={() => selectType(t.value)}
            />
            <span className="bogo-type-card__visual" aria-hidden="true">
              <span className="bogo-pkg">
                <BoxIcon size={14} />
              </span>
              <span style={{ color: "var(--muted-2)", fontSize: 12 }}>→</span>
              <span
                className={`bogo-pkg${formData.rule_type === t.value ? " bogo-pkg--get" : ""}`}
              >
                {t.vis === "gift" && <GiftIcon size={14} />}
                {t.vis === "same" && <BoxIcon size={14} />}
              </span>
            </span>
            <span className="bogo-type-card__title">{t.label}</span>
            <span className="bogo-type-card__desc">{t.desc}</span>
          </label>
        ))}
      </div>

      <div style={{ marginTop: 22 }}>
        <label className="bogo-form-label">{__("Rule name", "bogofy")}</label>
        <input
          className="bogo-form-input"
          placeholder={__("e.g., Summer Swim — Buy 2 Get 1", "bogofy")}
          value={formData.title}
          onChange={(e) =>
            setFormData((p) => ({ ...p, title: e.target.value }))
          }
        />
      </div>
    </div>
  );
}

export default StepOfferType;
