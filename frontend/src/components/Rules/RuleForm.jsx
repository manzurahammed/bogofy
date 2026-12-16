import React, { useState, useEffect } from "react";
import PropTypes from "prop-types";
import clsx from "clsx";
import { __, sprintf } from "@wordpress/i18n";
import { discountError } from "@/utils/discount";
import { ExclusiveToggle } from "./ExclusiveToggle";
import { ProductSearch } from "../Shared/ProductSearch";
import { CategorySearch } from "../Shared/CategorySearch";
import {
  CartConditions,
  emptyConditions,
  conditionsToForm,
  conditionsToPayload,
  validateConditions,
} from "./CartConditions";
import { get } from "../../services/api";
import { TierEditor, TIERED_TYPES, validateTiers } from "./TierEditor";

const currencySymbol =
  window.bogoAdmin?.currency?.symbol || window.bogoAdmin?.currencySymbol || "$";

/**
 * Fetch real names for saved product/category IDs so the edit
 * form shows titles instead of "Product #12" placeholders.
 */
async function hydrateItems(endpoint, ids, fallbackLabel) {
  if (!ids?.length) return [];
  try {
    const items = await get(endpoint, { include: ids.join(",") });
    return ids.map(
      (id) =>
        items.find((item) => item.id === id) || {
          id,
          name: `${fallbackLabel} #${id}`,
        },
    );
  } catch {
    return placeholderItems(ids, fallbackLabel);
  }
}

// Saved IDs with "Product #12"-style names until the real names load.
function placeholderItems(ids, fallbackLabel) {
  return ids.map((id) => ({ id, name: `${fallbackLabel} #${id}` }));
}

// Swap in loaded names, keeping whatever the user has selected meanwhile.
function withNames(selected, loaded) {
  return selected.map(
    (item) => loaded.find((named) => named.id === item.id) || item,
  );
}

const ruleTypes = [
  {
    value: "buy_x_get_x",
    label: __("Buy X Get X Free", "bogofy"),
    description: __(
      "Buy N of same product, get M of same product free",
      "bogofy",
    ),
  },
  {
    value: "buy_x_get_y",
    label: __("Buy X Get Y Free", "bogofy"),
    description: __("Buy product A, get product B free", "bogofy"),
  },
  {
    value: "buy_cat_get_free",
    label: __("Buy from Category, Get Free", "bogofy"),
    description: __("Buy from category A, get a specific product free", "bogofy"),
  },
  {
    value: "buy_x_get_x_discounted",
    label: __("Buy X Get X Discounted", "bogofy"),
    description: __("Buy N, get M at a percentage discount", "bogofy"),
  },
  {
    value: "buy_mix_match",
    label: __("Mix & Match", "bogofy"),
    description: __(
      "Any N items from a group; the cheapest are free or discounted",
      "bogofy",
    ),
  },
  {
    value: "spend_get_gift",
    label: __("Spend X, Get a Gift", "bogofy"),
    description: __(
      "Gift is added once the cart subtotal reaches an amount",
      "bogofy",
    ),
  },
];

const applyToOptions = [
  { value: "specific_products", label: __("Specific Products", "bogofy") },
  { value: "specific_categories", label: __("Specific Categories", "bogofy") },
  { value: "all_products", label: __("All Products", "bogofy") },
];

const defaultFormData = {
  title: "",
  rule_type: "buy_x_get_x",
  status: "active",
  buy_quantity: 1,
  free_quantity: 1,
  tiers: [],
  discount_type: "free",
  discount_value: 100,
  apply_to: "specific_products",
  buy_product_ids: [],
  free_product_ids: [],
  category_ids: [],
  max_free_qty: "",
  usage_limit: "",
  usage_limit_per_customer: "",
  message_template: "",
  priority: 10,
  exclusive: false,
  start_date: "",
  end_date: "",
  conditions: emptyConditions,
};

export function RuleForm({
  initialData = null,
  onSubmit,
  isLoading = false,
  formId,
}) {
  const [formData, setFormData] = useState(defaultFormData);
  const [selectedBuyProducts, setSelectedBuyProducts] = useState([]);
  const [selectedFreeProducts, setSelectedFreeProducts] = useState([]);
  const [selectedCategories, setSelectedCategories] = useState([]);
  const [selectedExcludedProducts, setSelectedExcludedProducts] = useState([]);
  const [selectedExcludedCategories, setSelectedExcludedCategories] = useState(
    [],
  );
  const [errors, setErrors] = useState({});

  useEffect(() => {
    if (initialData) {
      setFormData({
        ...defaultFormData,
        ...initialData,
        max_free_qty: initialData.max_free_qty || "",
        usage_limit: initialData.usage_limit ?? "",
        usage_limit_per_customer: initialData.usage_limit_per_customer ?? "",
        start_date: initialData.start_date
          ? initialData.start_date.slice(0, 16)
          : "",
        end_date: initialData.end_date ? initialData.end_date.slice(0, 16) : "",
        conditions: conditionsToForm(initialData.conditions),
        tiers: initialData.tiers || [],
      });

      // Resolve saved IDs to real product/category names.
      void hydrateItems(
        "/products/search",
        initialData.buy_product_ids,
        "Product",
      ).then(setSelectedBuyProducts);
      void hydrateItems(
        "/products/search",
        initialData.free_product_ids,
        "Product",
      ).then(setSelectedFreeProducts);
      void hydrateItems(
        "/categories/search",
        initialData.category_ids,
        "Category",
      ).then(setSelectedCategories);

      // Exclusions have no "select at least one" check to block a save, so seed
      // the saved IDs now; saving before the names load must not clear them.
      const excludedProductIds =
        initialData.conditions?.excluded_product_ids || [];
      const excludedCategoryIds =
        initialData.conditions?.excluded_category_ids || [];
      setSelectedExcludedProducts(
        placeholderItems(excludedProductIds, "Product"),
      );
      setSelectedExcludedCategories(
        placeholderItems(excludedCategoryIds, "Category"),
      );
      void hydrateItems("/products/search", excludedProductIds, "Product").then(
        (items) => setSelectedExcludedProducts((prev) => withNames(prev, items)),
      );
      void hydrateItems("/categories/search", excludedCategoryIds, "Category").then(
        (items) =>
          setSelectedExcludedCategories((prev) => withNames(prev, items)),
      );
    }
  }, [initialData]);

  const handleChange = (e) => {
    const { name, value, type } = e.target;
    setFormData((prev) => ({
      ...prev,
      // An emptied number field stays empty, so optional limits can be cleared.
      [name]: type === "number" && value !== "" ? Number(value) : value,
    }));
    if (errors[name]) {
      setErrors((prev) => ({ ...prev, [name]: null }));
    }
  };

  const isSpend = formData.rule_type === "spend_get_gift";
  // With tiers, the first tier sets both quantities (Rule::from_request).
  const hasTiers =
    TIERED_TYPES.includes(formData.rule_type) && formData.tiers?.length > 0;

  // A discounted rule needs a percentage or fixed discount; the rest give a
  // free item. Saving a discounted rule as "free" is what this prevents.
  const handleRuleTypeChange = (e) => {
    const ruleType = e.target.value;
    setFormData((prev) => ({
      ...prev,
      rule_type: ruleType,
      discount_type:
        ruleType !== "buy_x_get_x_discounted"
          ? "free"
          : prev.discount_type === "fixed"
            ? "fixed"
            : "percentage",
    }));
  };

  const validate = () => {
    const newErrors = {};
    if (!formData.title.trim()) {
      newErrors.title = __("Title is required", "bogofy");
    }
    // With tiers the first tier sets both quantities, and their fields are disabled.
    if (!hasTiers && formData.buy_quantity < 1) {
      newErrors.buy_quantity = __("Must be at least 1", "bogofy");
    }
    if (!hasTiers && formData.free_quantity < 1) {
      newErrors.free_quantity = __("Must be at least 1", "bogofy");
    }
    const tierError = TIERED_TYPES.includes(formData.rule_type)
      ? validateTiers(formData.tiers)
      : null;
    if (tierError) {
      newErrors.tiers = tierError;
    }
    if (formData.rule_type === "buy_mix_match") {
      if (formData.buy_quantity < 2) {
        newErrors.buy_quantity = __("A set needs at least 2 items", "bogofy");
      } else if (formData.free_quantity >= formData.buy_quantity) {
        newErrors.free_quantity = __("Must be fewer than the set", "bogofy");
      }
    }
    const discountProblem =
      (formData.rule_type === "buy_x_get_x_discounted" ||
        (formData.rule_type === "buy_mix_match" &&
          formData.discount_type === "percentage")) &&
      discountError(formData.discount_type, formData.discount_value);
    if (discountProblem) {
      newErrors.discount_value = discountProblem;
    }
    if (
      !isSpend &&
      formData.apply_to === "specific_products" &&
      selectedBuyProducts.length === 0
    ) {
      newErrors.buy_products = __("Select at least one product", "bogofy");
    }
    if (
      !isSpend &&
      formData.apply_to === "specific_categories" &&
      selectedCategories.length === 0
    ) {
      newErrors.categories = __("Select at least one category", "bogofy");
    }
    if (
      (formData.rule_type === "buy_x_get_y" ||
        formData.rule_type === "buy_cat_get_free" ||
        isSpend) &&
      selectedFreeProducts.length === 0
    ) {
      newErrors.free_products = __("Select the free product", "bogofy");
    }
    Object.assign(newErrors, validateConditions(formData.conditions));
    if (isSpend && !(Number(formData.conditions.min_subtotal) > 0)) {
      newErrors.min_subtotal = __(
        "Enter the amount customers must spend to get the gift",
        "bogofy",
      );
    }

    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    if (!validate()) return;

    const data = {
      ...formData,
      buy_product_ids: selectedBuyProducts.map((p) => p.id),
      free_product_ids: selectedFreeProducts.map((p) => p.id),
      category_ids: selectedCategories.map((c) => c.id),
      max_free_qty: formData.max_free_qty
        ? Number(formData.max_free_qty)
        : null,
      start_date: formData.start_date || null,
      end_date: formData.end_date || null,
      // Tiers only apply to the types that support them.
      tiers: TIERED_TYPES.includes(formData.rule_type) ? formData.tiers : [],
      conditions: conditionsToPayload(
        formData.conditions,
        selectedExcludedProducts,
        selectedExcludedCategories,
      ),
    };

    onSubmit(data);
  };

  const showFreeProductSelector =
    isSpend ||
    formData.rule_type === "buy_x_get_y" ||
    formData.rule_type === "buy_cat_get_free";
  const isMixMatch = formData.rule_type === "buy_mix_match";
  const showDiscountValue =
    formData.rule_type === "buy_x_get_x_discounted" ||
    (isMixMatch && formData.discount_type === "percentage");
  const isFixedDiscount = formData.discount_type === "fixed";

  return (
    <form id={formId} onSubmit={handleSubmit} className="bogo-space-y-6">
      {/* Basic Info */}
      <div className="bogo-card bogo-p-6">
        <h3 className="bogo-text-lg bogo-font-semibold bogo-text-gray-900 bogo-mb-4">
          {__("Basic Information", "bogofy")}
        </h3>
        <div className="bogo-grid bogo-grid-cols-1 md:bogo-grid-cols-2 bogo-gap-4">
          <div className="md:bogo-col-span-2">
            <label className="bogo-label">{__("Rule Title *", "bogofy")}</label>
            <input
              type="text"
              name="title"
              value={formData.title}
              onChange={handleChange}
              className={clsx(
                "bogo-input",
                errors.title && "bogo-border-danger-500",
              )}
              placeholder={__("e.g., Buy 2 Get 1 Free on T-Shirts", "bogofy")}
            />
            {errors.title && (
              <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                {errors.title}
              </p>
            )}
          </div>

          <div className="md:bogo-col-span-2">
            <label className="bogo-label">{__("Rule Type *", "bogofy")}</label>
            <div className="bogo-grid bogo-grid-cols-1 md:bogo-grid-cols-2 bogo-gap-3">
              {ruleTypes.map((type) => (
                <label
                  key={type.value}
                  className={clsx(
                    "bogo-flex bogo-flex-col bogo-p-4 bogo-border bogo-rounded-lg bogo-cursor-pointer bogo-transition-colors",
                    formData.rule_type === type.value
                      ? "bogo-border-primary-500 bogo-bg-primary-50"
                      : "bogo-border-gray-200 hover:bogo-border-gray-300",
                  )}
                >
                  <div className="bogo-flex bogo-items-center">
                    <input
                      type="radio"
                      name="rule_type"
                      value={type.value}
                      checked={formData.rule_type === type.value}
                      onChange={handleRuleTypeChange}
                      className="bogo-mr-3"
                    />
                    <span className="bogo-font-medium bogo-text-gray-900">
                      {type.label}
                    </span>
                  </div>
                  <p className="bogo-text-sm bogo-text-gray-500 bogo-mt-1 bogo-ml-6">
                    {type.description}
                  </p>
                </label>
              ))}
            </div>
          </div>
        </div>
      </div>

      {/* Quantities */}
      <div className="bogo-card bogo-p-6">
        <h3 className="bogo-text-lg bogo-font-semibold bogo-text-gray-900 bogo-mb-4">
          {__("Quantities & Discount", "bogofy")}
        </h3>
        <div className="bogo-grid bogo-grid-cols-1 md:bogo-grid-cols-3 bogo-gap-4">
          {!isSpend && (
            <div>
              <label className="bogo-label">
                {__("Buy Quantity *", "bogofy")}
              </label>
              <input
                type="number"
                name="buy_quantity"
                value={formData.buy_quantity}
                onChange={handleChange}
                min="1"
                disabled={hasTiers}
                className={clsx(
                  "bogo-input",
                  errors.buy_quantity && "bogo-border-danger-500",
                )}
              />
              {hasTiers && (
                <p className="bogo-text-sm bogo-mt-1">
                  {__("Set by the quantity tiers below", "bogofy")}
                </p>
              )}
              {errors.buy_quantity && (
                <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                  {errors.buy_quantity}
                </p>
              )}
            </div>
          )}

          <div>
            <label className="bogo-label">
              {__("Free/Discounted Quantity *", "bogofy")}
            </label>
            <input
              type="number"
              name="free_quantity"
              value={formData.free_quantity}
              onChange={handleChange}
              min="1"
              disabled={hasTiers}
              className={clsx(
                "bogo-input",
                errors.free_quantity && "bogo-border-danger-500",
              )}
            />
            {errors.free_quantity && (
              <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                {errors.free_quantity}
              </p>
            )}
          </div>

          {isMixMatch && (
            <div>
              <label className="bogo-label" htmlFor="bogo-rule-mix-reward">
                {__("Cheapest Items Get", "bogofy")}
              </label>
              <select
                id="bogo-rule-mix-reward"
                name="discount_type"
                value={formData.discount_type}
                onChange={handleChange}
                className="bogo-select bogo-w-full"
              >
                <option value="free">{__("Free", "bogofy")}</option>
                <option value="percentage">
                  {__("A Percentage Off", "bogofy")}
                </option>
              </select>
            </div>
          )}

          {showDiscountValue && (
            <div>
              <label className="bogo-label" htmlFor="bogo-edit-discount-value">
                {__("Discount *", "bogofy")}
              </label>
              <div className="bogo-flex bogo-gap-2">
                <input
                  id="bogo-edit-discount-value"
                  type="number"
                  name="discount_value"
                  value={formData.discount_value}
                  onChange={handleChange}
                  min={isFixedDiscount ? "0.01" : "1"}
                  max={isFixedDiscount ? undefined : "100"}
                  step={isFixedDiscount ? "0.01" : "1"}
                  className={clsx(
                    "bogo-input",
                    errors.discount_value && "bogo-border-danger-500",
                  )}
                />
                {isMixMatch ? (
                  <span className="bogo-text-sm bogo-text-gray-500">
                    {__("% off", "bogofy")}
                  </span>
                ) : (
                  <select
                    name="discount_type"
                    aria-label={__("Discount type", "bogofy")}
                    value={isFixedDiscount ? "fixed" : "percentage"}
                    onChange={(e) =>
                      setFormData((prev) => ({
                        ...prev,
                        discount_type: e.target.value,
                        // A percentage is not an amount: ask for a new value.
                        discount_value: "",
                      }))
                    }
                    className="bogo-input"
                  >
                    <option value="percentage">{__("% off", "bogofy")}</option>
                    <option value="fixed">
                      {
                        /* translators: %s: currency symbol */
                        sprintf(__("%s off", "bogofy"), currencySymbol)
                      }
                    </option>
                  </select>
                )}
              </div>
              {errors.discount_value && (
                <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                  {errors.discount_value}
                </p>
              )}
            </div>
          )}

          <div>
            <label className="bogo-label">
              {__("Max Free Items Per Order", "bogofy")}
            </label>
            <input
              type="number"
              name="max_free_qty"
              value={formData.max_free_qty}
              onChange={handleChange}
              min="1"
              placeholder={__("Unlimited", "bogofy")}
              className="bogo-input"
            />
          </div>

          <div>
            <label className="bogo-label" htmlFor="bogo-rule-usage-limit">
              {__("Total Uses", "bogofy")}
            </label>
            <input
              id="bogo-rule-usage-limit"
              type="number"
              name="usage_limit"
              value={formData.usage_limit}
              onChange={handleChange}
              min="1"
              placeholder={__("Unlimited", "bogofy")}
              className="bogo-input"
            />
            <p className="bogo-text-xs bogo-text-gray-500 bogo-mt-1">
              {__("Completed orders that used this offer.", "bogofy")}
            </p>
          </div>

          <div>
            <label
              className="bogo-label"
              htmlFor="bogo-rule-usage-limit-per-customer"
            >
              {__("Uses Per Customer", "bogofy")}
            </label>
            <input
              id="bogo-rule-usage-limit-per-customer"
              type="number"
              name="usage_limit_per_customer"
              value={formData.usage_limit_per_customer}
              onChange={handleChange}
              min="1"
              placeholder={__("Unlimited", "bogofy")}
              className="bogo-input"
            />
          </div>

          <div>
            <label className="bogo-label">{__("Priority", "bogofy")}</label>
            <input
              type="number"
              name="priority"
              value={formData.priority}
              onChange={handleChange}
              min="1"
              className="bogo-input"
            />
            <p className="bogo-text-xs bogo-text-gray-500 bogo-mt-1">
              {__("Lower = higher priority", "bogofy")}
            </p>
          </div>
        </div>

        {TIERED_TYPES.includes(formData.rule_type) && (
          <TierEditor
            tiers={formData.tiers}
            onChange={(tiers) => setFormData((prev) => ({ ...prev, tiers }))}
            buyQuantity={formData.buy_quantity}
            freeQuantity={formData.free_quantity}
            discounted={formData.rule_type === "buy_x_get_x_discounted"}
            error={errors.tiers}
          />
        )}
        <ExclusiveToggle
          checked={!!formData.exclusive}
          onChange={(value) =>
            setFormData((prev) => ({ ...prev, exclusive: value }))
          }
        />
      </div>

      {/* Products & Categories */}
      <div className="bogo-card bogo-p-6">
        <h3 className="bogo-text-lg bogo-font-semibold bogo-text-gray-900 bogo-mb-4">
          {__("Product Selection", "bogofy")}
        </h3>

        {isSpend && (
          <div className="bogo-mb-4">
            <label className="bogo-label" htmlFor="bogo-rule-spend-threshold">
              {__("Spend At Least *", "bogofy")}
            </label>
            <input
              id="bogo-rule-spend-threshold"
              type="number"
              min="0.01"
              step="0.01"
              value={formData.conditions.min_subtotal}
              onChange={(e) =>
                setFormData((prev) => ({
                  ...prev,
                  conditions: {
                    ...prev.conditions,
                    min_subtotal: e.target.value,
                  },
                }))
              }
              className={clsx(
                "bogo-input bogo-w-full md:bogo-w-64",
                errors.min_subtotal && "bogo-border-danger-500",
              )}
            />
            <p className="bogo-text-xs bogo-text-gray-500 bogo-mt-1">
              {__(
                "Cart subtotal before Bogofy discounts. Gifts and excluded products don't count.",
                "bogofy",
              )}
            </p>
            {errors.min_subtotal && (
              <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                {errors.min_subtotal}
              </p>
            )}
          </div>
        )}

        {!isSpend && (
          <div className="bogo-mb-4">
            <label className="bogo-label">{__("Apply To *", "bogofy")}</label>
            <select
              name="apply_to"
              value={formData.apply_to}
              onChange={handleChange}
              className="bogo-select bogo-w-full md:bogo-w-64"
            >
              {applyToOptions.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>
        )}

        {!isSpend && formData.apply_to === "specific_products" && (
          <div className="bogo-mb-4">
            <label className="bogo-label">
              {__("Select Products *", "bogofy")}
            </label>
            <ProductSearch
              selectedProducts={selectedBuyProducts}
              onChange={setSelectedBuyProducts}
              placeholder={__("Search for products...", "bogofy")}
            />
            {errors.buy_products && (
              <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                {errors.buy_products}
              </p>
            )}
          </div>
        )}

        {!isSpend && formData.apply_to === "specific_categories" && (
          <div className="bogo-mb-4">
            <label className="bogo-label">
              {__("Select Categories *", "bogofy")}
            </label>
            <CategorySearch
              selectedCategories={selectedCategories}
              onChange={setSelectedCategories}
              placeholder={__("Search for categories...", "bogofy")}
            />
            {errors.categories && (
              <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                {errors.categories}
              </p>
            )}
          </div>
        )}

        {showFreeProductSelector && (
          <div>
            <label className="bogo-label">
              {__("Free Product *", "bogofy")}
            </label>
            <ProductSearch
              selectedProducts={selectedFreeProducts}
              onChange={setSelectedFreeProducts}
              placeholder={__("Search for free product...", "bogofy")}
            />
            {errors.free_products && (
              <p className="bogo-text-sm bogo-text-danger-500 bogo-mt-1">
                {errors.free_products}
              </p>
            )}
          </div>
        )}
      </div>

      {/* Cart Conditions */}
      <div className="bogo-card bogo-p-6">
        <h3 className="bogo-text-lg bogo-font-semibold bogo-text-gray-900 bogo-mb-4">
          {__("Cart Conditions (Optional)", "bogofy")}
        </h3>
        <p className="bogo-text-sm bogo-text-gray-500">
          {__(
            "Only apply the offer to carts that meet these conditions. Excluded products never count toward the offer or receive it.",
            "bogofy",
          )}
        </p>
        <CartConditions
          conditions={formData.conditions}
          onChange={(conditions) =>
            setFormData((prev) => ({ ...prev, conditions }))
          }
          selectedExcludedProducts={selectedExcludedProducts}
          setSelectedExcludedProducts={setSelectedExcludedProducts}
          selectedExcludedCategories={selectedExcludedCategories}
          setSelectedExcludedCategories={setSelectedExcludedCategories}
          errors={errors}
          showMinSubtotal={!isSpend}
        />
      </div>

      {/* Scheduling */}
      <div className="bogo-card bogo-p-6">
        <h3 className="bogo-text-lg bogo-font-semibold bogo-text-gray-900 bogo-mb-4">
          {__("Schedule (Optional)", "bogofy")}
        </h3>
        <div className="bogo-grid bogo-grid-cols-1 md:bogo-grid-cols-2 bogo-gap-4">
          <div>
            <label className="bogo-label">{__("Start Date", "bogofy")}</label>
            <input
              type="datetime-local"
              name="start_date"
              value={formData.start_date}
              onChange={handleChange}
              className="bogo-input"
            />
          </div>
          <div>
            <label className="bogo-label">{__("End Date", "bogofy")}</label>
            <input
              type="datetime-local"
              name="end_date"
              value={formData.end_date}
              onChange={handleChange}
              className="bogo-input"
            />
          </div>
        </div>
      </div>

      {/* Message Template */}
      <div className="bogo-card bogo-p-6">
        <h3 className="bogo-text-lg bogo-font-semibold bogo-text-gray-900 bogo-mb-4">
          {__("Display Message (Optional)", "bogofy")}
        </h3>
        <div>
          <label className="bogo-label">
            {__("Product Page Message", "bogofy")}
          </label>
          <textarea
            name="message_template"
            value={formData.message_template}
            onChange={handleChange}
            rows="3"
            className="bogo-input"
            placeholder={__("e.g., Buy {buy_qty}, Get {free_qty} FREE!", "bogofy")}
          />
          <p className="bogo-text-xs bogo-text-gray-500 bogo-mt-1">
            {__(
              "Available placeholders: {buy_qty}, {free_qty}, {free_product}, {discount}%, {start_date}, {end_date}",
              "bogofy",
            )}
          </p>
        </div>
      </div>

      {/* Submit */}
      <div className="bogo-flex bogo-justify-end bogo-gap-4">
        <button
          type="button"
          onClick={() => window.history.back()}
          className="bogo-btn bogo-btn-secondary"
        >
          {__("Cancel", "bogofy")}
        </button>
        <button
          type="submit"
          disabled={isLoading}
          className="bogo-btn bogo-btn-primary"
        >
          {isLoading
            ? __("Saving...", "bogofy")
            : initialData
              ? __("Update Rule", "bogofy")
              : __("Create Rule", "bogofy")}
        </button>
      </div>
    </form>
  );
}

RuleForm.propTypes = {
  initialData: PropTypes.object,
  onSubmit: PropTypes.func.isRequired,
  isLoading: PropTypes.bool,
  formId: PropTypes.string,
};

export default RuleForm;
