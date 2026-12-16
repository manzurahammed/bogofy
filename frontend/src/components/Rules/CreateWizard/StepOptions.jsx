import React from "react";
import { __, sprintf } from "@wordpress/i18n";
import { CartConditions } from "../CartConditions";
import { TierEditor, TIERED_TYPES } from "../TierEditor";
import { ExclusiveToggle } from "../ExclusiveToggle";

const currencySymbol =
  window.bogoAdmin?.currency?.symbol || window.bogoAdmin?.currencySymbol || "$";

// Step 3: Options (discount, limits, cart conditions, scheduling, message)
function StepOptions({
  formData,
  setFormData,
  selectedExcludedProducts,
  setSelectedExcludedProducts,
  selectedExcludedCategories,
  setSelectedExcludedCategories,
  errors,
}) {
  const set = (key, value) => setFormData((p) => ({ ...p, [key]: value }));
  const isMixMatch = formData.rule_type === "buy_mix_match";
  const showPercentage =
    formData.rule_type === "buy_x_get_x_discounted" ||
    (isMixMatch && formData.discount_type === "percentage");
  const isDiscounted = formData.rule_type === "buy_x_get_x_discounted";
  const isFixed = formData.discount_type === "fixed";

  return (
    <>
      <div className="bogo-wizard__card">
        <div className="bogo-wizard__title">{__("Options", "bogofy")}</div>
        <div className="bogo-wizard__subtitle">
          {__(
            "Fine-tune limits and discounting. Sensible defaults are already set.",
            "bogofy",
          )}
        </div>

        {isMixMatch && (
          <div style={{ marginTop: 16 }}>
            <label className="bogo-form-label" htmlFor="bogo-wizard-mix-reward">
              {__("Cheapest items get", "bogofy")}
            </label>
            <select
              id="bogo-wizard-mix-reward"
              className="bogo-form-input"
              style={{ width: 200 }}
              value={formData.discount_type}
              onChange={(e) => set("discount_type", e.target.value)}
            >
              <option value="free">{__("Free", "bogofy")}</option>
              <option value="percentage">
                {__("A percentage off", "bogofy")}
              </option>
            </select>
          </div>
        )}

        {showPercentage && (
          <div style={{ marginTop: 16 }}>
            <label className="bogo-form-label" htmlFor="bogo-discount-value">
              {__("Discount", "bogofy")}
            </label>
            <div className="bogo-row" style={{ gap: 10 }}>
              <input
                id="bogo-discount-value"
                type="number"
                className="bogo-form-input"
                style={{ width: 90, textAlign: "center" }}
                min={isFixed ? "0.01" : "1"}
                max={isFixed ? undefined : "100"}
                step={isFixed ? "0.01" : "1"}
                value={formData.discount_value}
                onChange={(e) => set("discount_value", e.target.value)}
              />
              {isDiscounted ? (
                <select
                  className="bogo-form-select"
                  aria-label={__("Discount type", "bogofy")}
                  value={isFixed ? "fixed" : "percentage"}
                  onChange={(e) =>
                    setFormData((p) => ({
                      ...p,
                      discount_type: e.target.value,
                      // A percentage is not an amount: ask for a new value.
                      discount_value: "",
                    }))
                  }
                >
                  <option value="percentage">
                    {__("% off each discounted item", "bogofy")}
                  </option>
                  <option value="fixed">
                    {
                      /* translators: %s: currency symbol */
                      sprintf(
                        __("%s off each discounted item", "bogofy"),
                        currencySymbol,
                      )
                    }
                  </option>
                </select>
              ) : (
                <span style={{ color: "var(--muted)", fontSize: 12 }}>
                  {__("% off each discounted item", "bogofy")}
                </span>
              )}
            </div>
            {errors.discount_value && (
              <div className="bogo-form-error">{errors.discount_value}</div>
            )}
          </div>
        )}

        {TIERED_TYPES.includes(formData.rule_type) && (
          <TierEditor
            tiers={formData.tiers}
            onChange={(tiers) => set("tiers", tiers)}
            buyQuantity={formData.buy_quantity}
            freeQuantity={formData.free_quantity}
            discounted={isDiscounted}
            error={errors.tiers}
          />
        )}

        <div className="bogo-row" style={{ gap: 10, marginTop: 16 }}>
          <label className="bogo-form-label" style={{ margin: 0 }}>
            {__("Max free items per order", "bogofy")}
          </label>
          <input
            type="number"
            className="bogo-form-input"
            style={{ width: 90, textAlign: "center" }}
            min="1"
            placeholder={__("∞", "bogofy")}
            value={formData.max_free_qty}
            onChange={(e) => set("max_free_qty", e.target.value)}
          />
          <span style={{ color: "var(--muted)", fontSize: 12 }}>
            {__("blank = unlimited", "bogofy")}
          </span>
        </div>

        <div className="bogo-row" style={{ gap: 10, marginTop: 14 }}>
          <label
            className="bogo-form-label"
            style={{ margin: 0 }}
            htmlFor="bogo-wizard-usage-limit"
          >
            {__("Total uses", "bogofy")}
          </label>
          <input
            id="bogo-wizard-usage-limit"
            type="number"
            className="bogo-form-input"
            style={{ width: 90, textAlign: "center" }}
            min="1"
            placeholder={__("∞", "bogofy")}
            value={formData.usage_limit}
            onChange={(e) => set("usage_limit", e.target.value)}
          />
          <label
            className="bogo-form-label"
            style={{ margin: 0 }}
            htmlFor="bogo-wizard-usage-limit-per-customer"
          >
            {__("Per customer", "bogofy")}
          </label>
          <input
            id="bogo-wizard-usage-limit-per-customer"
            type="number"
            className="bogo-form-input"
            style={{ width: 90, textAlign: "center" }}
            min="1"
            placeholder={__("∞", "bogofy")}
            value={formData.usage_limit_per_customer}
            onChange={(e) => set("usage_limit_per_customer", e.target.value)}
          />
        </div>
        <p style={{ color: "var(--muted)", fontSize: 12, margin: "6px 0 0" }}>
          {__(
            "Counts completed orders that used this offer. Blank = unlimited.",
            "bogofy",
          )}
        </p>

        <div className="bogo-row" style={{ gap: 10, marginTop: 14 }}>
          <label className="bogo-form-label" style={{ margin: 0 }}>
            {__("Priority", "bogofy")}
          </label>
          <input
            type="number"
            className="bogo-form-input"
            style={{ width: 90, textAlign: "center" }}
            min="1"
            value={formData.priority}
            onChange={(e) => set("priority", Number(e.target.value))}
          />
          <span style={{ color: "var(--muted)", fontSize: 12 }}>
            {__("lower wins when rules overlap", "bogofy")}
          </span>
        </div>

        <ExclusiveToggle
          checked={!!formData.exclusive}
          onChange={(value) => set("exclusive", value)}
        />
      </div>

      <div className="bogo-wizard__card">
        <div className="bogo-wizard__title">
          {__("Cart conditions", "bogofy")}{" "}
          <span
            style={{ color: "var(--muted)", fontWeight: 400, fontSize: 13 }}
          >
            {__("· optional", "bogofy")}
          </span>
        </div>
        <div className="bogo-wizard__subtitle">
          {__(
            "Only apply the offer to carts that meet these conditions. Excluded products never count toward the offer or receive it.",
            "bogofy",
          )}
        </div>

        <CartConditions
          conditions={formData.conditions}
          onChange={(conditions) => set("conditions", conditions)}
          selectedExcludedProducts={selectedExcludedProducts}
          setSelectedExcludedProducts={setSelectedExcludedProducts}
          selectedExcludedCategories={selectedExcludedCategories}
          setSelectedExcludedCategories={setSelectedExcludedCategories}
          errors={errors}
          showMinSubtotal={formData.rule_type !== "spend_get_gift"}
        />
      </div>

      <div className="bogo-wizard__card">
        <div className="bogo-wizard__title">
          {__("Schedule", "bogofy")}{" "}
          <span
            style={{ color: "var(--muted)", fontWeight: 400, fontSize: 13 }}
          >
            {__("· optional", "bogofy")}
          </span>
        </div>
        <div className="bogo-wizard__subtitle">
          {__("Leave blank to keep the rule always on.", "bogofy")}
        </div>
        <div
          style={{
            display: "grid",
            gridTemplateColumns: "1fr 1fr",
            gap: 14,
            marginTop: 14,
          }}
        >
          <div>
            <label className="bogo-form-label">
              {__("Start date", "bogofy")}
            </label>
            <input
              type="datetime-local"
              className="bogo-form-input"
              value={formData.start_date}
              onChange={(e) => set("start_date", e.target.value)}
            />
          </div>
          <div>
            <label className="bogo-form-label">
              {__("End date", "bogofy")}
            </label>
            <input
              type="datetime-local"
              className="bogo-form-input"
              value={formData.end_date}
              onChange={(e) => set("end_date", e.target.value)}
            />
          </div>
        </div>
      </div>

      <div className="bogo-wizard__card">
        <div className="bogo-wizard__title">
          {__("Display message", "bogofy")}{" "}
          <span
            style={{ color: "var(--muted)", fontWeight: 400, fontSize: 13 }}
          >
            {__("· optional", "bogofy")}
          </span>
        </div>
        <div className="bogo-wizard__subtitle">
          {__("Shown on product pages when the offer is available.", "bogofy")}
        </div>
        <textarea
          className="bogo-form-input"
          style={{ marginTop: 12, minHeight: 72, resize: "vertical" }}
          rows="3"
          placeholder={__(
            "e.g., Buy {buy_qty}, Get {free_qty} FREE!",
            "bogofy",
          )}
          value={formData.message_template}
          onChange={(e) => set("message_template", e.target.value)}
        />
        <div style={{ color: "var(--muted)", fontSize: 11.5, marginTop: 8 }}>
          {__(
            "Placeholders: {buy_qty}, {free_qty}, {free_product}, {discount}%, {start_date}, {end_date}",
            "bogofy",
          )}
        </div>
      </div>
    </>
  );
}

export default StepOptions;
