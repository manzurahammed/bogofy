import React, { useEffect, useRef, useState } from "react";
import PropTypes from "prop-types";
import { __ } from "@wordpress/i18n";

// Single series in the brand green (validated: lightness, chroma, 3:1 on white).
const SERIES = "#0c6b46";
const GRID = "#ececea";
const HEIGHT = 200;
const PAD = { top: 12, right: 16, bottom: 26, left: 48 };

const parseDay = (date) => new Date(`${date}T00:00:00`);

export const formatDay = (date, options = { month: "short", day: "numeric" }) =>
  parseDay(date).toLocaleDateString(undefined, options);

/** Round up to 1, 2 or 5 × 10^n. */
function niceStep(value) {
  const power = 10 ** Math.floor(Math.log10(value));

  return [1, 2, 5, 10].find((m) => m * power >= value) * power;
}

/**
 * The y-axis top and its ticks: up to five, on whole-number steps of 1, 2 or
 * 5 × 10^n, so labels shown without decimals never repeat.
 *
 * @param {number} dataMax Largest value plotted.
 * @returns {{max: number, ticks: number[]}}
 */
export function yScale(dataMax) {
  const step = Math.max(1, niceStep(Math.max(dataMax, 1) / 4));
  const max = Math.max(step, Math.ceil(dataMax / step) * step);
  const ticks = [];

  for (let t = 0; t <= max; t += step) {
    ticks.push(t);
  }

  return { max, ticks };
}

function TrendChart({ series, metric, formatValue, label }) {
  const wrap = useRef(null);
  const [width, setWidth] = useState(640);
  const [hovered, setActive] = useState(null);

  useEffect(() => {
    if (!wrap.current || typeof ResizeObserver === "undefined") {
      return undefined;
    }

    const observer = new ResizeObserver(([entry]) => {
      setWidth(Math.max(280, Math.floor(entry.contentRect.width)));
    });
    observer.observe(wrap.current);

    return () => observer.disconnect();
  }, []);

  // A shorter range can arrive while a later day is hovered: drop that index.
  const active = hovered !== null && hovered < series.length ? hovered : null;
  const values = series.map((point) => Number(point[metric]) || 0);
  const { max, ticks } = yScale(Math.max(...values, 0));
  const plotW = width - PAD.left - PAD.right;
  const plotH = HEIGHT - PAD.top - PAD.bottom;
  const step = series.length > 1 ? plotW / (series.length - 1) : 0;
  const x = (i) => PAD.left + (series.length > 1 ? i * step : plotW / 2);
  const y = (v) => PAD.top + plotH - (v / max) * plotH;

  const line = values
    .map((v, i) => `${i ? "L" : "M"}${x(i).toFixed(1)},${y(v).toFixed(1)}`)
    .join(" ");
  const area = `${line} L${x(values.length - 1).toFixed(1)},${y(0)} L${x(0).toFixed(1)},${y(0)} Z`;
  const xLabels = [
    0,
    Math.floor((series.length - 1) / 2),
    series.length - 1,
  ].filter((i, n, all) => all.indexOf(i) === n);

  const pick = (clientX) => {
    const box = wrap.current.getBoundingClientRect();
    const i = Math.round((clientX - box.left - PAD.left) / (step || 1));

    setActive(Math.min(series.length - 1, Math.max(0, i)));
  };

  const onKeyDown = (event) => {
    if (event.key === "ArrowLeft" || event.key === "ArrowRight") {
      event.preventDefault();
      const delta = event.key === "ArrowLeft" ? -1 : 1;
      const from = active === null ? series.length - 1 : active;

      setActive(Math.min(series.length - 1, Math.max(0, from + delta)));
    } else if (event.key === "Escape") {
      setActive(null);
    }
  };

  const last = values.length - 1;
  const tipLeft = active !== null && x(active) > width - 150;

  return (
    <div className="bogo-trend-chart" ref={wrap}>
      <svg
        className="bogo-trend-chart__svg"
        width={width}
        height={HEIGHT}
        role="img"
        aria-label={label}
        tabIndex={0}
        onMouseMove={(e) => pick(e.clientX)}
        onMouseLeave={() => setActive(null)}
        onKeyDown={onKeyDown}
        onBlur={() => setActive(null)}
      >
        {ticks.map((t) => (
          <g key={t}>
            <line
              x1={PAD.left}
              x2={width - PAD.right}
              y1={y(t)}
              y2={y(t)}
              stroke={GRID}
              strokeWidth={1}
            />
            <text
              x={PAD.left - 8}
              y={y(t)}
              dy="0.32em"
              textAnchor="end"
              className="bogo-trend-chart__tick"
            >
              {formatValue(t, true)}
            </text>
          </g>
        ))}
        {xLabels.map((i) => (
          <text
            key={series[i].date}
            x={x(i)}
            y={HEIGHT - 6}
            textAnchor={
              (i === 0 && "start") || (i === last && "end") || "middle"
            }
            className="bogo-trend-chart__tick"
          >
            {formatDay(series[i].date)}
          </text>
        ))}

        <path d={area} fill={SERIES} fillOpacity={0.1} />
        <path
          d={line}
          fill="none"
          stroke={SERIES}
          strokeWidth={2}
          strokeLinejoin="round"
          strokeLinecap="round"
        />

        {active !== null && (
          <line
            x1={x(active)}
            x2={x(active)}
            y1={PAD.top}
            y2={PAD.top + plotH}
            stroke="#9a9a93"
            strokeWidth={1}
          />
        )}
        <circle
          cx={x(active ?? last)}
          cy={y(values[active ?? last])}
          r={4}
          fill={SERIES}
          stroke="#fff"
          strokeWidth={2}
        />
      </svg>

      {active !== null && (
        <div
          className={`bogo-trend-chart__tip${tipLeft ? " bogo-trend-chart__tip--left" : ""}`}
          style={{
            left: tipLeft ? x(active) - 12 : x(active) + 12,
            top: PAD.top,
          }}
          role="status"
        >
          <div className="bogo-trend-chart__tip-date">
            {formatDay(series[active].date, {
              weekday: "short",
              month: "short",
              day: "numeric",
            })}
          </div>
          <div className="bogo-trend-chart__tip-value">
            <span className="bogo-trend-chart__swatch" />
            {formatValue(values[active])}
          </div>
        </div>
      )}

      <table className="bogo-sr-only">
        <caption>{label}</caption>
        <thead>
          <tr>
            <th scope="col">{__("Date", "bogofy")}</th>
            <th scope="col">{__("Value", "bogofy")}</th>
          </tr>
        </thead>
        <tbody>
          {series.map((point, i) => (
            <tr key={point.date}>
              <td>{formatDay(point.date)}</td>
              <td>{formatValue(values[i])}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

TrendChart.propTypes = {
  series: PropTypes.arrayOf(
    PropTypes.shape({
      date: PropTypes.string.isRequired,
      orders: PropTypes.number,
      revenue: PropTypes.number,
    }),
  ).isRequired,
  metric: PropTypes.oneOf(["orders", "revenue"]).isRequired,
  formatValue: PropTypes.func.isRequired,
  label: PropTypes.string.isRequired,
};

export default TrendChart;
