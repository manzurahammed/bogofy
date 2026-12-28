import React from "react";
import PropTypes from "prop-types";
import { __, sprintf } from "@wordpress/i18n";

/**
 * Rule types that support quantity tiers.
 */
export const TIERED_TYPES = ["buy_x_get_x", "buy_x_get_x_discounted"];

/**
 * Check tiers the way the server does: a free quantity each, increasing buy quantities.
 *
 * @param {Array<{buy:number,free:number}>} tiers Tiers.
 * @returns {string|null} Error message, or null when valid.
 */
export function validateTiers(tiers = []) {
  let previousBuy = 0;

  for (const tier of tiers) {
    const buy = Number(tier.buy);
    const free = Number(tier.free);

    if (!(buy >= 1) || !(free >= 1)) {
      return __(
        "Each tier needs a buy and a free quantity of at least 1",
        "bogofy",
      );
    }

    if (buy <= previousBuy) {
      return __(
        "Each tier must need more items than the one before it",
        "bogofy",
      );
    }

    previousBuy = buy;
  }

  return null;
}

/**
 * Edit a rule's quantity tiers ("buy 2 get 1, buy 4 get 3").
 *
 * With no tiers the rule keeps its single repeating set; adding tiers starts
 * from that set.
 *
 * @param {Object}   props
 * @param {Array}    props.tiers        Current tiers.
 * @param {Function} props.onChange     Called with the new tiers.
 * @param {number}   props.buyQuantity  The rule's buy quantity, the first tier's default.
 * @param {number}   props.freeQuantity The rule's free quantity, the first tier's default.
 * @param {boolean}  props.discounted   Whether tiers discount rather than give items free.
 * @param {string}   [props.error]      Validation error.
 */
export function TierEditor({
  tiers = [],
  onChange,
  buyQuantity,
  freeQuantity,
  discounted,
  error,
}) {
  const update = (index, key, value) =>
    onChange(
      tiers.map((tier, i) =>
        i === index ? { ...tier, [key]: Number(value) } : tier,
      ),
    );

  const addTier = () => {
    if (tiers.length === 0) {
      const buy = Math.max(1, Number(buyQuantity) || 1);
      const free = Math.max(1, Number(freeQuantity) || 1);
      onChange([
        { buy, free },
        { buy: buy * 2, free: free * 2 },
      ]);
      return;
    }

    const last = tiers[tiers.length - 1];
    onChange([...tiers, { buy: last.buy + 1, free: last.free + 1 }]);
  };

  const removeTier = (index) => onChange(tiers.filter((_, i) => i !== index));

  return (
    <div className="bogo-tiers">
      <div className="bogo-form-label">{__("Quantity tiers", "bogofy")}</div>
      <p className="bogo-tiers__help">
        {tiers.length === 0
          ? __(
              "Optional. Reward bigger baskets more, e.g. buy 2 get 1, buy 4 get 3. Without tiers the offer repeats for every set.",
              "bogofy",
            )
          : __("The highest tier the cart reaches applies, once.", "bogofy")}
      </p>

      {tiers.map((tier, index) => (
        <div key={index} className="bogo-row bogo-tiers__row">
          <label
            className="bogo-tiers__label"
            htmlFor={`bogo-tier-buy-${index}`}
          >
            {__("Buy", "bogofy")}
          </label>
          <input
            id={`bogo-tier-buy-${index}`}
            type="number"
            min="1"
            className="bogo-form-input bogo-tiers__input"
            value={tier.buy}
            onChange={(e) => update(index, "buy", e.target.value)}
          />
          <label
            className="bogo-tiers__label"
            htmlFor={`bogo-tier-free-${index}`}
          >
            {discounted ? __("get", "bogofy") : __("get free", "bogofy")}
          </label>
          <input
            id={`bogo-tier-free-${index}`}
            type="number"
            min="1"
            className="bogo-form-input bogo-tiers__input"
            value={tier.free}
            onChange={(e) => update(index, "free", e.target.value)}
          />
          {discounted && (
            <span className="bogo-tiers__label">
              {__("discounted", "bogofy")}
            </span>
          )}
          <button
            type="button"
            className="bogo-tiers__remove"
            onClick={() => removeTier(index)}
            aria-label={sprintf(
              /* translators: %d: tier number */
              __("Remove tier %d", "bogofy"),
              index + 1,
            )}
          >
            ×
          </button>
        </div>
      ))}

      <button type="button" className="bogo-tiers__add" onClick={addTier}>
        {tiers.length === 0
          ? __("+ Add quantity tiers", "bogofy")
          : __("+ Add tier", "bogofy")}
      </button>

      {error && <div className="bogo-form-error">{error}</div>}
    </div>
  );
}

TierEditor.propTypes = {
  tiers: PropTypes.arrayOf(
    PropTypes.shape({
      buy: PropTypes.number,
      free: PropTypes.number,
    }),
  ),
  onChange: PropTypes.func.isRequired,
  buyQuantity: PropTypes.oneOfType([PropTypes.number, PropTypes.string]),
  freeQuantity: PropTypes.oneOfType([PropTypes.number, PropTypes.string]),
  discounted: PropTypes.bool,
  error: PropTypes.string,
};

export default TierEditor;
