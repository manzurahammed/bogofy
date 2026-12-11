import { get, post } from "./api";

/**
 * Get plugin settings.
 *
 * @returns {Promise<Object>}
 */
export async function getSettings() {
  return get("/settings");
}

/**
 * Update plugin settings.
 *
 * @param {Object} data - Settings data.
 * @returns {Promise<Object>}
 */
export async function updateSettings(data) {
  return post("/settings", data);
}

/**
 * Get dashboard stats.
 *
 * @returns {Promise<Object>}
 */
export async function getStats() {
  return get("/stats");
}

/**
 * Orders and revenue per day, and the top rules, for the last N days.
 *
 * @param {number} days - 7, 30 or 90.
 * @returns {Promise<Object>}
 */
export async function getStatsTrends(days) {
  return get("/stats/trends", { days });
}

export default {
  getSettings,
  updateSettings,
  getStats,
  getStatsTrends,
};
