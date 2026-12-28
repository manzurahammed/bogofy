/**
 * Parse a MySQL / datetime-local string into a Date (or null when invalid).
 *
 * @param {string} value Raw date string.
 * @returns {Date|null}
 */
export const parseDate = (value) => {
  if (!value) return null;
  const date = new Date(String(value).replace(" ", "T"));
  return Number.isNaN(date.getTime()) ? null : date;
};

/**
 * Whether a rule has used up its total usage limit, so it no longer applies.
 *
 * @param {Object} rule Rule object.
 * @returns {boolean}
 */
export const isLimitReached = (rule) =>
  rule.usage_limit != null && rule.orders_count >= rule.usage_limit;

/**
 * Whether the cart applies a rule right now: active, within its dates and
 * under its usage limit. Uses the server's `is_live` when the rule has it;
 * otherwise compares in the browser's timezone. Mirrors Rule::is_live().
 *
 * @param {Object} rule Rule object.
 * @param {Date}   now  Current time.
 * @returns {boolean}
 */
export const isRuleLive = (rule, now = new Date()) => {
  // The rules list sends the state worked out on the store's clock.
  if (typeof rule.is_live === "boolean") return rule.is_live;
  if (rule.status !== "active" || isLimitReached(rule)) return false;

  const start = parseDate(rule.start_date);
  const end = parseDate(rule.end_date);

  return !(start && start > now) && !(end && end < now);
};
