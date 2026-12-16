import { useState, useCallback } from "react";
import { __ } from "@wordpress/i18n";
import { useCreateRule } from "../../../hooks/useRules";
import { useNotification } from "../../../hooks/useNotification";
import { goToAdmin } from "../../../utils/navigation";
import { defaultData } from "./constants";
import { validateConditions, conditionsToPayload } from "../CartConditions";
import { validateTiers, TIERED_TYPES } from "../TierEditor";
import { discountError } from "@/utils/discount";

/**
 * Encapsulates all state and behaviour for the create-rule wizard.
 *
 * @returns {Object} Wizard state and handlers consumed by the wizard UI.
 */
export function useCreateRuleWizard() {
  const [step, setStep] = useState(1);
  const [formData, setFormData] = useState(defaultData);
  const [selectedBuyProducts, setSelectedBuyProducts] = useState([]);
  const [selectedFreeProducts, setSelectedFreeProducts] = useState([]);
  const [selectedCategories, setSelectedCategories] = useState([]);
  const [selectedExcludedProducts, setSelectedExcludedProducts] = useState([]);
  const [selectedExcludedCategories, setSelectedExcludedCategories] = useState(
    [],
  );
  const [errors, setErrors] = useState({});

  const createRule = useCreateRule();
  const { success, error } = useNotification();

  const needsGiftProduct = (ruleType) =>
    ruleType === "buy_x_get_y" ||
    ruleType === "buy_cat_get_free" ||
    ruleType === "spend_get_gift";
  const isSpend = formData.rule_type === "spend_get_gift";

  const validate = useCallback(() => {
    const errs = {};
    if (!formData.title.trim())
      errs.title = __("Rule name is required", "bogofy");
    if (
      step >= 2 &&
      isSpend &&
      !(Number(formData.conditions.min_subtotal) > 0)
    ) {
      errs.min_subtotal = __(
        "Enter the amount customers must spend to get the gift",
        "bogofy",
      );
    }
    if (
      step >= 2 &&
      !isSpend &&
      formData.apply_to === "specific_products" &&
      selectedBuyProducts.length === 0
    ) {
      errs.buy_products = __("Select at least one trigger product", "bogofy");
    }
    if (
      step >= 2 &&
      !isSpend &&
      formData.apply_to === "specific_categories" &&
      selectedCategories.length === 0
    ) {
      errs.categories = __("Select at least one category", "bogofy");
    }
    if (
      step >= 2 &&
      needsGiftProduct(formData.rule_type) &&
      selectedFreeProducts.length === 0
    ) {
      errs.free_products = __("Select at least one gift product", "bogofy");
    }
    if (step >= 2 && formData.rule_type === "buy_mix_match") {
      if (formData.buy_quantity < 2) {
        errs.buy_quantity = __("A set needs at least 2 items", "bogofy");
      } else if (formData.free_quantity >= formData.buy_quantity) {
        errs.free_quantity = __(
          "Fewer items than the set must get the discount",
          "bogofy",
        );
      }
    }
    const discountProblem =
      (formData.rule_type === "buy_x_get_x_discounted" ||
        (formData.rule_type === "buy_mix_match" &&
          formData.discount_type === "percentage")) &&
      discountError(formData.discount_type, formData.discount_value);
    // The discount is entered in Options (step 3), so check it from there.
    if (step >= 3 && discountProblem) {
      errs.discount_value = discountProblem;
    }
    if (step >= 3) {
      Object.assign(errs, validateConditions(formData.conditions));

      const tierError = TIERED_TYPES.includes(formData.rule_type)
        ? validateTiers(formData.tiers)
        : null;
      if (tierError) errs.tiers = tierError;
    }
    setErrors(errs);
    return Object.keys(errs).length === 0;
  }, [
    formData,
    step,
    isSpend,
    selectedBuyProducts,
    selectedFreeProducts,
    selectedCategories,
  ]);

  const goNext = useCallback(() => {
    if (!validate()) return;
    setStep((s) => Math.min(4, s + 1));
  }, [validate]);

  const goPrev = useCallback(() => setStep((s) => Math.max(1, s - 1)), []);

  // Allow jumping straight back to any earlier step (e.g. from the stepper).
  // Going backward never needs validation; forward jumps are ignored.
  const goToStep = useCallback(
    (target) => setStep((s) => (target < s ? Math.max(1, target) : s)),
    [],
  );

  const submitRule = useCallback(
    async (status) => {
      if (!validate()) return;
      const data = {
        ...formData,
        status,
        buy_product_ids: selectedBuyProducts.map((p) => p.id),
        free_product_ids: selectedFreeProducts.map((p) => p.id),
        category_ids: selectedCategories.map((c) => c.id),
        max_free_qty: formData.max_free_qty
          ? Number(formData.max_free_qty)
          : null,
        // Tiers only apply to the types that support them.
        tiers: TIERED_TYPES.includes(formData.rule_type) ? formData.tiers : [],
        start_date: formData.start_date || null,
        end_date: formData.end_date || null,
        conditions: conditionsToPayload(
          formData.conditions,
          selectedExcludedProducts,
          selectedExcludedCategories,
        ),
      };
      try {
        await createRule.mutateAsync(data);
        success(__("Rule created successfully", "bogofy"));
        goToAdmin("tab=rules");
      } catch (err) {
        error(err.message || __("Failed to create rule", "bogofy"));
      }
    },
    [
      validate,
      formData,
      selectedBuyProducts,
      selectedFreeProducts,
      selectedCategories,
      selectedExcludedProducts,
      selectedExcludedCategories,
      createRule,
      success,
      error,
    ],
  );

  return {
    step,
    formData,
    setFormData,
    selectedBuyProducts,
    setSelectedBuyProducts,
    selectedFreeProducts,
    setSelectedFreeProducts,
    selectedCategories,
    setSelectedCategories,
    selectedExcludedProducts,
    setSelectedExcludedProducts,
    selectedExcludedCategories,
    setSelectedExcludedCategories,
    errors,
    goNext,
    goPrev,
    goToStep,
    submitRule,
    isPending: createRule.isPending,
  };
}
