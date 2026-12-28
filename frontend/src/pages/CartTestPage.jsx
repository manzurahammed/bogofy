import React, { useState } from "react";
import PropTypes from "prop-types";
import { __, sprintf } from "@wordpress/i18n";
import AppShell from "../components/Layout/AppShell";
import { ProductSearch } from "../components/Shared/ProductSearch";
import { post } from "../services/api";

const MAX_QUANTITY = 999;

function clampQuantity(value) {
  const n = Number.parseInt(value, 10);

  if (Number.isNaN(n) || n < 1) {
    return 1;
  }

  return Math.min(n, MAX_QUANTITY);
}

function CartLines({ lines }) {
  if (!lines.length) {
    return (
      <p className="bogo-cart-test__empty">
        {__("The test cart is empty.", "bogofy")}
      </p>
    );
  }

  return (
    <table className="bogo-table bogo-cart-test__table">
      <thead>
        <tr>
          <th>{__("Product", "bogofy")}</th>
          <th>{__("Qty", "bogofy")}</th>
          <th>{__("Unit price", "bogofy")}</th>
          <th>{__("Rule", "bogofy")}</th>
        </tr>
      </thead>
      <tbody>
        {lines.map((line, index) => (
          <tr
            key={`${line.product_id}-${line.is_gift ? "gift" : "paid"}-${index}`}
            className={line.is_gift ? "bogo-cart-test__row--gift" : ""}
          >
            <td>
              {line.name}
              {line.is_gift && (
                <span className="bogo-badge bogo-badge-success bogo-cart-test__tag">
                  {__("Gift", "bogofy")}
                </span>
              )}
            </td>
            <td>{line.quantity}</td>
            <td>
              {line.unit_was === line.unit_price ? (
                line.unit_price
              ) : (
                <>
                  <del className="bogo-cart-test__was">{line.unit_was}</del>{" "}
                  {line.unit_price}
                </>
              )}
            </td>
            <td>
              {line.rule_id ? (
                <>
                  {line.rule_title}
                  <div className="bogo-cart-test__saving">
                    {sprintf(
                      /* translators: %s: amount saved on this line */
                      __("Saves %s", "bogofy"),
                      line.saving,
                    )}
                  </div>
                </>
              ) : (
                <span className="bogo-cart-test__none">—</span>
              )}
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

CartLines.propTypes = {
  lines: PropTypes.arrayOf(
    PropTypes.shape({
      product_id: PropTypes.number,
      name: PropTypes.string,
      quantity: PropTypes.number,
      is_gift: PropTypes.bool,
      rule_id: PropTypes.number,
      rule_title: PropTypes.string,
      unit_was: PropTypes.string,
      unit_price: PropTypes.string,
      saving: PropTypes.string,
    }),
  ).isRequired,
};

function RuleList({ rules }) {
  if (!rules.length) {
    return (
      <p className="bogo-cart-test__empty">
        {__("No rules are active right now.", "bogofy")}
      </p>
    );
  }

  return (
    <ul className="bogo-cart-test__rules">
      {rules.map((rule) => (
        <li key={rule.id} className="bogo-cart-test__rule">
          <span
            className={`bogo-badge ${
              rule.applied ? "bogo-badge-success" : "bogo-badge-warning"
            }`}
          >
            {rule.applied
              ? __("Applied", "bogofy")
              : __("Not applied", "bogofy")}
          </span>
          <span className="bogo-cart-test__rule-title">{rule.title}</span>
          <span className="bogo-cart-test__rule-meta">
            {sprintf(
              /* translators: 1: rule type, 2: rule priority */
              __("%1$s · priority %2$d", "bogofy"),
              rule.type,
              rule.priority,
            )}
          </span>
        </li>
      ))}
    </ul>
  );
}

RuleList.propTypes = {
  rules: PropTypes.arrayOf(
    PropTypes.shape({
      id: PropTypes.number,
      title: PropTypes.string,
      type: PropTypes.string,
      priority: PropTypes.number,
      applied: PropTypes.bool,
    }),
  ).isRequired,
};

function CartTestPage() {
  const [products, setProducts] = useState([]);
  const [quantities, setQuantities] = useState({});
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");
  const [running, setRunning] = useState(false);

  const handleProductsChange = (next) => {
    setProducts(next);
    setResult(null);
  };

  const setQuantity = (id, value) => {
    setQuantities({ ...quantities, [id]: clampQuantity(value) });
    setResult(null);
  };

  const run = async () => {
    setRunning(true);
    setError("");

    try {
      const data = await post("/simulate", {
        items: products.map((product) => ({
          product_id: product.id,
          quantity: quantities[product.id] || 1,
        })),
      });
      setResult(data);
    } catch (e) {
      setResult(null);
      setError(e.message || __("The test cart could not be run.", "bogofy"));
    } finally {
      setRunning(false);
    }
  };

  const skippedNames = result
    ? products
        .filter((product) => result.skipped.includes(product.id))
        .map((product) => product.name)
    : [];

  return (
    <AppShell crumb={["Bogofy", __("Test a cart", "bogofy")]}>
      <div className="bogo-page-header">
        <div>
          <div className="bogo-page-header__title">
            {__("Test a cart", "bogofy")}
          </div>
          <div className="bogo-page-header__desc">
            {__(
              "Pick products and quantities to see which active rules apply and what the cart would contain. Runs the same code as the real cart, without touching any shopper's cart. Coupons and shipping aren't included.",
              "bogofy",
            )}
          </div>
        </div>
      </div>

      <div className="bogo-cart-test">
        <section className="bogo-panel bogo-cart-test__build">
          <h2 className="bogo-cart-test__heading">
            {__("Test cart", "bogofy")}
          </h2>
          <ProductSearch
            selectedProducts={products}
            onChange={handleProductsChange}
            placeholder={__("Add a product…", "bogofy")}
          />

          {products.length > 0 && (
            <div className="bogo-cart-test__items">
              {products.map((product) => (
                <label
                  key={product.id}
                  className="bogo-cart-test__item"
                  htmlFor={`bogo-cart-test-qty-${product.id}`}
                >
                  <span className="bogo-cart-test__item-name">
                    {product.name}
                  </span>
                  <input
                    id={`bogo-cart-test-qty-${product.id}`}
                    className="bogo-input bogo-cart-test__qty"
                    type="number"
                    min={1}
                    max={MAX_QUANTITY}
                    value={quantities[product.id] || 1}
                    onChange={(e) => setQuantity(product.id, e.target.value)}
                    aria-label={sprintf(
                      /* translators: %s: product name */
                      __("Quantity of %s", "bogofy"),
                      product.name,
                    )}
                  />
                </label>
              ))}
            </div>
          )}

          <button
            type="button"
            className="bogo-button bogo-button--primary bogo-cart-test__run"
            onClick={run}
            disabled={!products.length || running}
          >
            {running ? __("Running…", "bogofy") : __("Run the rules", "bogofy")}
          </button>

          {error && (
            <p className="bogo-cart-test__error" role="alert">
              {error}
            </p>
          )}
        </section>

        <section
          className="bogo-panel bogo-cart-test__result"
          aria-live="polite"
        >
          <h2 className="bogo-cart-test__heading">{__("Result", "bogofy")}</h2>

          {!result && (
            <p className="bogo-cart-test__empty">
              {__(
                "Add products and run the rules to see the result.",
                "bogofy",
              )}
            </p>
          )}

          {result && (
            <>
              {!result.enabled && (
                <p className="bogo-cart-test__notice">
                  {__(
                    "Bogofy is turned off in Settings, so no rule applies.",
                    "bogofy",
                  )}
                </p>
              )}
              {skippedNames.length > 0 && (
                <p className="bogo-cart-test__notice">
                  {sprintf(
                    /* translators: %s: comma-separated product names */
                    __("Left out because they can't be bought: %s", "bogofy"),
                    skippedNames.join(", "),
                  )}
                </p>
              )}

              <CartLines lines={result.lines} />

              <dl className="bogo-cart-test__totals">
                <dt>{__("Before rules", "bogofy")}</dt>
                <dd>{result.totals.before}</dd>
                <dt>{__("Savings", "bogofy")}</dt>
                <dd>{result.totals.savings}</dd>
                <dt className="bogo-cart-test__total">
                  {__("Cart total", "bogofy")}
                </dt>
                <dd className="bogo-cart-test__total">{result.totals.after}</dd>
              </dl>

              <h3 className="bogo-cart-test__subheading">
                {__("Active rules", "bogofy")}
              </h3>
              <RuleList rules={result.rules} />
            </>
          )}
        </section>
      </div>
    </AppShell>
  );
}

export default CartTestPage;
