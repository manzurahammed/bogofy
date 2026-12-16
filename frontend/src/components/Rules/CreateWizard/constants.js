import { __ } from "@wordpress/i18n";
import { emptyConditions } from "../CartConditions";

export const ruleTypes = [
  {
    value: "buy_x_get_x",
    label: __("Buy X, Get same free", "bogofy"),
    desc: __("Cheapest of N identical items becomes free.", "bogofy"),
    vis: "same",
  },
  {
    value: "buy_x_get_y",
    label: __("Buy X, Get Y free", "bogofy"),
    desc: __("Customer adds trigger item; gift drops to $0.", "bogofy"),
    vis: "gift",
  },
  {
    value: "buy_cat_get_free",
    label: __("Buy from Category, Get free", "bogofy"),
    desc: __("Customer buys from a category; gift drops to $0.", "bogofy"),
    vis: "gift",
  },
  {
    value: "buy_x_get_x_discounted",
    label: __("Buy X, Get X discounted", "bogofy"),
    desc: __("Extra identical items get a percentage discount.", "bogofy"),
    vis: "same",
  },
  {
    value: "buy_mix_match",
    label: __("Mix & match", "bogofy"),
    desc: __("Any N items from a group; the cheapest are free.", "bogofy"),
    vis: "same",
  },
  {
    value: "spend_get_gift",
    label: __("Spend X, Get a gift", "bogofy"),
    desc: __("Gift is added once the cart reaches a spend amount.", "bogofy"),
    vis: "gift",
  },
];

export const defaultData = {
  title: "",
  rule_type: "buy_x_get_y",
  status: "active",
  buy_quantity: 1,
  free_quantity: 1,
  discount_type: "free",
  discount_value: 100,
  apply_to: "specific_products",
  buy_product_ids: [],
  free_product_ids: [],
  category_ids: [],
  max_free_qty: "",
  tiers: [],
  usage_limit: "",
  usage_limit_per_customer: "",
  message_template: "",
  priority: 10,
  exclusive: false,
  start_date: "",
  end_date: "",
  conditions: emptyConditions,
};
