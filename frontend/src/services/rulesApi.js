import { get, post, put, patch, del } from "./api";

/**
 * Get all rules.
 *
 * @param {Object} params - Query parameters.
 * @returns {Promise<Array>}
 */
export async function getRules(params = {}) {
  return get("/rules", params);
}

/**
 * Get single rule by ID.
 *
 * @param {number} id - Rule ID.
 * @returns {Promise<Object>}
 */
export async function getRule(id) {
  return get(`/rules/${id}`);
}

/**
 * Create new rule.
 *
 * @param {Object} data - Rule data.
 * @returns {Promise<Object>}
 */
export async function createRule(data) {
  return post("/rules", data);
}

/**
 * Update existing rule.
 *
 * @param {number} id - Rule ID.
 * @param {Object} data - Rule data.
 * @returns {Promise<Object>}
 */
export async function updateRule(id, data) {
  return put(`/rules/${id}`, data);
}

/**
 * Delete rule.
 *
 * @param {number} id - Rule ID.
 * @returns {Promise<null>}
 */
export async function deleteRule(id) {
  return del(`/rules/${id}`);
}

/**
 * Duplicate rule as a new, inactive rule.
 *
 * @param {number} id - Rule ID.
 * @returns {Promise<Object>}
 */
export async function duplicateRule(id) {
  return post(`/rules/${id}/duplicate`);
}

/**
 * Toggle rule status.
 *
 * @param {number} id - Rule ID.
 * @param {string} status - New status.
 * @returns {Promise<Object>}
 */
export async function updateRuleStatus(id, status) {
  return patch(`/rules/${id}/status`, { status });
}

/**
 * Search products.
 *
 * @param {string} query - Search query.
 * @returns {Promise<Array>}
 */
export async function searchProducts(query) {
  return get("/products/search", { q: query });
}

/**
 * Search product categories.
 *
 * @param {string} query - Search query.
 * @returns {Promise<Array>}
 */
export async function searchCategories(query) {
  return get("/categories/search", { q: query });
}

/**
 * Export rules as a JSON document.
 *
 * @param {number[]} ids - Rule IDs; all rules when empty.
 * @returns {Promise<Object>}
 */
export async function exportRules(ids = []) {
  return get("/rules/export", ids.length ? { ids: ids.join(",") } : {});
}

/**
 * Import rules from an export document. Imported rules start inactive.
 *
 * @param {Object} document - Parsed export file.
 * @returns {Promise<{imported: Object[], failed: Object[]}>}
 */
export async function importRules(document) {
  return post("/rules/import", document);
}

export default {
  getRules,
  getRule,
  createRule,
  updateRule,
  deleteRule,
  duplicateRule,
  updateRuleStatus,
  searchProducts,
  searchCategories,
  exportRules,
  importRules,
};
