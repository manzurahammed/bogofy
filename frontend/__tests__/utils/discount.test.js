import {
  discountError,
  formatPrice,
  rewardLabel,
  triggerLabel,
} from "@/utils/discount";

const rule = (props) => ({
  rule_type: "buy_x_get_x",
  apply_to: "specific_products",
  buy_quantity: 1,
  free_quantity: 1,
  discount_type: "free",
  discount_value: 100,
  tiers: [],
  conditions: {},
  ...props,
});

describe("formatPrice", () => {
  afterEach(() => {
    delete window.bogoAdmin.currency;
  });

  it("formats with the default currency", () => {
    expect(formatPrice(1234.5)).toBe("$1,234.50");
  });

  it("follows the store's currency settings", () => {
    window.bogoAdmin.currency = {
      symbol: "৳",
      position: "right",
      decimals: 2,
      decimalSeparator: ".",
      thousandSeparator: ",",
    };

    expect(formatPrice(50)).toBe("50.00৳");
  });
});

describe("triggerLabel", () => {
  it.each([
    ["Buy X Get X", rule({ buy_quantity: 2 }), "Buy 2"],
    [
      "category",
      rule({ rule_type: "buy_cat_get_free", apply_to: "specific_categories", buy_quantity: 3 }),
      "Buy 3 from category",
    ],
    ["mix & match", rule({ rule_type: "buy_mix_match", buy_quantity: 3 }), "Buy any 3"],
    [
      "tiers",
      rule({ tiers: [{ buy: 2, free: 1 }, { buy: 4, free: 3 }] }),
      "Buy 2+",
    ],
    [
      "spend",
      rule({ rule_type: "spend_get_gift", conditions: { min_subtotal: 50 } }),
      "Spend $50.00",
    ],
  ])("%s", (_, data, expected) => {
    expect(triggerLabel(data)).toBe(expected);
  });
});

describe("rewardLabel", () => {
  it.each([
    ["free copy", rule(), "Get 1 free"],
    [
      "percentage off",
      rule({ rule_type: "buy_x_get_x_discounted", discount_type: "percentage", discount_value: 50 }),
      "Get 1 at 50% off",
    ],
    [
      "fixed off",
      rule({ rule_type: "buy_x_get_x_discounted", discount_type: "fixed", discount_value: 5 }),
      "Get 1 at $5.00 off",
    ],
    [
      "discounted tiers",
      rule({
        rule_type: "buy_x_get_x_discounted",
        discount_type: "fixed",
        discount_value: 5,
        tiers: [{ buy: 2, free: 1 }, { buy: 4, free: 3 }],
      }),
      "Up to 3 at $5.00 off",
    ],
    ["free tiers", rule({ tiers: [{ buy: 2, free: 1 }, { buy: 4, free: 3 }] }), "Up to 3 free"],
    ["mix & match free", rule({ rule_type: "buy_mix_match" }), "Cheapest 1 free"],
    [
      "mix & match discounted",
      rule({ rule_type: "buy_mix_match", discount_type: "percentage", discount_value: 20 }),
      "Cheapest 1 at 20% off",
    ],
    ["spend", rule({ rule_type: "spend_get_gift" }), "Free gift"],
  ])("%s", (_, data, expected) => {
    expect(rewardLabel(data)).toBe(expected);
  });
});

describe("discountError", () => {
  it("accepts 1–100 percent and any positive fixed amount", () => {
    expect(discountError("percentage", 50)).toBeNull();
    expect(discountError("percentage", 0)).not.toBeNull();
    expect(discountError("percentage", 101)).not.toBeNull();
    expect(discountError("fixed", 250)).toBeNull();
    expect(discountError("fixed", 0)).not.toBeNull();
  });
});
