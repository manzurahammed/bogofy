import React, { useState } from "react";
import PropTypes from "prop-types";
import { __, sprintf } from "@wordpress/i18n";
import { useStatsTrends } from "@/hooks/useSettings";
import TrendChart from "./TrendChart";

const currencySymbol = window.bogoAdmin?.currencySymbol || "$";

const RANGES = [7, 30, 90];

const formatOrders = (value) =>
  Number(value).toLocaleString(undefined, { maximumFractionDigits: 0 });

const formatRevenue = (value, compact = false) =>
  `${currencySymbol}${Number(value).toLocaleString(undefined, {
    maximumFractionDigits: compact ? 0 : 2,
    notation: compact && value >= 10000 ? "compact" : "standard",
  })}`;

function Tabs({ label, options, value, onChange }) {
  return (
    <div className="bogo-tabs" role="group" aria-label={label}>
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          className={`bogo-tabs__tab${
            option.value === value ? " bogo-tabs__tab--active" : ""
          }`}
          aria-pressed={option.value === value}
          onClick={() => onChange(option.value)}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}

Tabs.propTypes = {
  label: PropTypes.string.isRequired,
  options: PropTypes.arrayOf(
    PropTypes.shape({
      value: PropTypes.oneOfType([PropTypes.string, PropTypes.number])
        .isRequired,
      label: PropTypes.string.isRequired,
    }),
  ).isRequired,
  value: PropTypes.oneOfType([PropTypes.string, PropTypes.number]).isRequired,
  onChange: PropTypes.func.isRequired,
};

function TrendsPanel() {
  const [days, setDays] = useState(30);
  const [metric, setMetric] = useState("orders");
  const { data, isLoading, isError } = useStatsTrends(days);

  const format = metric === "orders" ? formatOrders : formatRevenue;
  const metricLabel =
    metric === "orders"
      ? __("Bogofy orders", "bogofy")
      : __("Bogofy revenue", "bogofy");
  const hasData =
    data && (data.totals.orders > 0 || Number(data.totals.revenue) > 0);

  return (
    <section className="bogo-panel bogo-trends">
      <div className="bogo-trends__header">
        <div>
          <h2 className="bogo-trends__title">{__("Performance", "bogofy")}</h2>
          <p className="bogo-trends__desc">
            {__(
              "Completed orders a rule applied to, and their revenue at regular prices, per day.",
              "bogofy",
            )}
          </p>
        </div>
        <div className="bogo-trends__controls">
          <Tabs
            label={__("Measure", "bogofy")}
            value={metric}
            onChange={setMetric}
            options={[
              { value: "orders", label: __("Orders", "bogofy") },
              { value: "revenue", label: __("Revenue", "bogofy") },
            ]}
          />
          <Tabs
            label={__("Date range", "bogofy")}
            value={days}
            onChange={setDays}
            options={RANGES.map((n) => ({
              value: n,
              /* translators: %d: number of days */
              label: sprintf(__("%d days", "bogofy"), n),
            }))}
          />
        </div>
      </div>

      {isLoading && (
        <p className="bogo-trends__empty">{__("Loading…", "bogofy")}</p>
      )}
      {isError && (
        <p className="bogo-trends__empty">
          {__("Performance data could not be loaded.", "bogofy")}
        </p>
      )}

      {data && (
        <>
          <div className="bogo-trends__summary">
            <div>
              <div className="bogo-trends__figure">
                {formatOrders(data.totals.orders)}
              </div>
              <div className="bogo-trends__figure-label">
                {__("Orders", "bogofy")}
              </div>
            </div>
            <div>
              <div className="bogo-trends__figure">
                {formatRevenue(data.totals.revenue)}
              </div>
              <div className="bogo-trends__figure-label">
                {__("Revenue", "bogofy")}
              </div>
            </div>
          </div>

          <div className="bogo-trends__body">
            <div className="bogo-trends__chart">
              <TrendChart
                series={data.series}
                metric={metric}
                formatValue={format}
                label={sprintf(
                  /* translators: 1: measure name, 2: first day, 3: last day */
                  __("%1$s per day, %2$s to %3$s", "bogofy"),
                  metricLabel,
                  data.from,
                  data.to,
                )}
              />
              {!hasData && (
                <p className="bogo-trends__note">
                  {__(
                    "No Bogofy orders completed in this range yet. Daily history starts with this version; earlier orders count in the all-time totals above.",
                    "bogofy",
                  )}
                </p>
              )}
            </div>

            <div className="bogo-trends__top">
              <h3 className="bogo-trends__subtitle">
                {__("Top rules", "bogofy")}
              </h3>
              {data.top_rules.length ? (
                <ol className="bogo-trends__rules">
                  {data.top_rules.map((rule) => (
                    <li key={rule.id} className="bogo-trends__rule">
                      <span className="bogo-trends__rule-title">
                        {rule.title ||
                          sprintf(
                            /* translators: %d: rule ID */
                            __("Deleted rule #%d", "bogofy"),
                            rule.id,
                          )}
                      </span>
                      <span className="bogo-trends__rule-stats">
                        {sprintf(
                          /* translators: 1: number of orders, 2: revenue */
                          __("%1$s orders · %2$s", "bogofy"),
                          formatOrders(rule.orders),
                          formatRevenue(rule.revenue),
                        )}
                      </span>
                    </li>
                  ))}
                </ol>
              ) : (
                <p className="bogo-trends__empty">
                  {__("No rule has completed orders in this range.", "bogofy")}
                </p>
              )}
            </div>
          </div>
        </>
      )}
    </section>
  );
}

export default TrendsPanel;
