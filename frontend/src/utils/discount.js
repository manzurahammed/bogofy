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
 * Whether a rule has quantity tiers in effect (Buy X Get X types only).
 *
 * @param {Object} rule Rule or form data.
 * @returns {boolean}
 */
function hasTiers(rule) {
  return (
    ["buy_x_get_x", "buy_x_get_x_discounted"].includes(rule.rule_type) &&
    Array.isArray(rule.tiers) &&
    rule.tiers.length > 0
  );
}

/**
 * What the shopper does to qualify, e.g. "Buy 2", "Buy any 3", "Spend $50.00".
 *
 * @param {Object} rule Rule or form data.
 * @returns {string}
 */
export function triggerLabel(rule) {
  if (rule.rule_type === "spend_get_gift") {
    /* translators: %s: amount to spend, with currency */
    return sprintf(
      __("Spend %s", "bogofy"),
      formatPrice(rule.conditions?.min_subtotal || 0),
    );
  }

  if (rule.rule_type === "buy_mix_match") {
    /* translators: %d: items in a set */
    return sprintf(__("Buy any %d", "bogofy"), rule.buy_quantity);
  }

  if (hasTiers(rule)) {
    /* translators: %d: items for the first tier */
    return sprintf(__("Buy %d+", "bogofy"), rule.tiers[0].buy);
  }

  if (rule.apply_to === "specific_categories") {
    /* translators: %d: quantity */
    return sprintf(__("Buy %d from category", "bogofy"), rule.buy_quantity);
  }

  /* translators: %d: quantity */
  return sprintf(__("Buy %d", "bogofy"), rule.buy_quantity);
}

/**
 * What the shopper gets, e.g. "Get 1 free", "Cheapest 1 free", "Up to 3 at $5.00 off".
 *
 * @param {Object} rule Rule or form data.
 * @returns {string}
 */
export function rewardLabel(rule) {
  if (rule.rule_type === "spend_get_gift") {
    return __("Free gift", "bogofy");
  }

  // Discounted rules always price from their value, even if stored as "free".
  const discounted =
    rule.rule_type === "buy_x_get_x_discounted" ||
    (rule.rule_type === "buy_mix_match" && rule.discount_type !== "free");
  const off = discountAmountLabel(rule);

  if (rule.rule_type === "buy_mix_match") {
    return discounted
      ? /* translators: 1: discounted items per set, 2: amount off each, e.g. "20%" or "$5.00" */
        sprintf(
          __("Cheapest %1$d at %2$s off", "bogofy"),
          rule.free_quantity,
          off,
        )
      : /* translators: %d: free items per set */
        sprintf(__("Cheapest %d free", "bogofy"), rule.free_quantity);
  }

  if (hasTiers(rule)) {
    const top = rule.tiers[rule.tiers.length - 1].free;

    return discounted
      ? /* translators: 1: most items discounted, 2: amount off each, e.g. "20%" or "$5.00" */
        sprintf(__("Up to %1$d at %2$s off", "bogofy"), top, off)
      : /* translators: %d: most items free */
        sprintf(__("Up to %d free", "bogofy"), top);
  }

  return discounted
    ? /* translators: 1: quantity, 2: amount off each, e.g. "20%" or "$5.00" */
      sprintf(__("Get %1$d at %2$s off", "bogofy"), rule.free_quantity, off)
    : /* translators: %d: quantity */
      sprintf(__("Get %d free", "bogofy"), rule.free_quantity);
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
