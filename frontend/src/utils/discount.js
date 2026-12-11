import { __, sprintf } from "@wordpress/i18n";

const DEFAULT_CURRENCY = {
  symbol: window.bogoAdmin?.currencySymbol || "$",
  position: "left",
  decimals: 2,
  decimalSeparator: ".",
  thousandSeparator: ",",
};

/**
 * Format an amount the way the store does (symbol position, separators, decimals).
 *
 * @param {number} amount Amount.
 * @returns {string}
 */
export function formatPrice(amount) {
  const currency = {
    ...DEFAULT_CURRENCY,
    ...(window.bogoAdmin?.currency || {}),
  };
  const decimals = Math.max(0, Number(currency.decimals) || 0);
  const [whole, fraction] = Math.abs(Number(amount) || 0)
    .toFixed(decimals)
    .split(".");

  const groups = [];
  for (let end = whole.length; end > 0; end -= 3) {
    groups.unshift(whole.slice(Math.max(0, end - 3), end));
  }

  const number =
    groups.join(currency.thousandSeparator) +
    (fraction ? currency.decimalSeparator + fraction : "");
  const nbsp = " ";

  switch (currency.position) {
    case "right":
      return number + currency.symbol;
    case "right_space":
      return number + nbsp + currency.symbol;
    case "left_space":
      return currency.symbol + nbsp + number;
    default:
      return currency.symbol + number;
  }
}

/**
 * The amount off for a discounted rule: "20%" or a formatted fixed amount.
 *
 * @param {{discount_type: string, discount_value: number}} rule Rule data.
 * @returns {string}
 */
export function discountAmountLabel(rule) {
  return rule.discount_type === "fixed"
    ? formatPrice(rule.discount_value)
    : `${Number(rule.discount_value)}%`;
}

/**
 * "Get 1 at 20% off" / "Get 1 at $5.00 off" / "Get 1 free" for a rule.
 *
 * @param {{discount_type: string, discount_value: number, free_quantity: number}} rule Rule data.
 * @returns {string}
 */
export function rewardLabel(rule) {
  if (rule.discount_type === "free") {
    return sprintf(__("Get %d free", "bogofy"), rule.free_quantity);
  }

  return sprintf(
    /* translators: 1: quantity, 2: amount off each, e.g. "20%" or "$5.00" */
    __("Get %1$d at %2$s off", "bogofy"),
    rule.free_quantity,
    discountAmountLabel(rule),
  );
}

/**
 * Validate a discounted rule's discount; mirrors Rule::validate().
 *
 * @param {string} type  "percentage" or "fixed".
 * @param {number} value Discount value.
 * @returns {string|null} Error message, or null when valid.
 */
export function discountError(type, value) {
  const number = Number(value);

  if (type === "fixed") {
    return number > 0
      ? null
      : __("Enter an amount greater than zero", "bogofy");
  }

  return number > 0 && number <= 100
    ? null
    : __("Enter a discount between 1 and 100", "bogofy");
}
