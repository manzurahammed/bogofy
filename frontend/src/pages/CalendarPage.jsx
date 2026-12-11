import React, { useMemo, useState } from "react";
import PropTypes from "prop-types";
import { __, _n, sprintf } from "@wordpress/i18n";
import AppShell from "../components/Layout/AppShell";
import { PageLoader } from "../components/Shared/Loader";
import { useRules } from "../hooks/useRules";
import { goToAdmin } from "../utils/navigation";

const MAX_PER_DAY = 3;
const startOfWeek = Number(window.bogoAdmin?.startOfWeek ?? 1) % 7;

/** "YYYY-MM-DD" for a local date. */
const dayKey = (date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(
    date.getDate(),
  ).padStart(2, "0")}`;

/** The day part of a stored "YYYY-MM-DD HH:MM:SS" (store time), or null. */
const datePart = (value) => (value ? String(value).slice(0, 10) : null);

const formatDate = (value) =>
  new Date(`${value.replace(" ", "T")}`).toLocaleString(undefined, {
    month: "short",
    day: "numeric",
    year: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });

/** Whether a rule runs on a day (store dates compared as YYYY-MM-DD). */
export function runsOn(rule, key) {
  const start = datePart(rule.start_date);
  const end = datePart(rule.end_date);

  return (!start || start <= key) && (!end || end >= key);
}

/** The weeks (arrays of 7 Dates) covering a month. */
export function monthWeeks(year, month, weekStart = 1) {
  const first = new Date(year, month, 1);
  const offset = (first.getDay() - weekStart + 7) % 7;
  const cursor = new Date(year, month, 1 - offset);
  const weeks = [];

  do {
    const week = [];
    for (let i = 0; i < 7; i++) {
      week.push(new Date(cursor));
      cursor.setDate(cursor.getDate() + 1);
    }
    weeks.push(week);
  } while (cursor.getMonth() === month);

  return weeks;
}

function RuleChip({ rule, dayKeyValue }) {
  const start = datePart(rule.start_date);
  const end = datePart(rule.end_date);
  const classes = [
    "bogo-calendar__chip",
    rule.status === "active"
      ? "bogo-calendar__chip--active"
      : "bogo-calendar__chip--inactive",
    start === dayKeyValue ? "bogo-calendar__chip--start" : "",
    end === dayKeyValue ? "bogo-calendar__chip--end" : "",
  ]
    .filter(Boolean)
    .join(" ");

  return (
    <button
      type="button"
      className={classes}
      onClick={() => goToAdmin(`tab=rules&action=edit&rule_id=${rule.id}`)}
      title={rule.title}
    >
      {start === dayKeyValue && (
        <span className="bogo-calendar__mark">{__("Starts", "bogofy")} · </span>
      )}
      {end === dayKeyValue && (
        <span className="bogo-calendar__mark">{__("Ends", "bogofy")} · </span>
      )}
      {rule.title}
    </button>
  );
}

RuleChip.propTypes = {
  rule: PropTypes.shape({
    id: PropTypes.number.isRequired,
    title: PropTypes.string.isRequired,
    status: PropTypes.string,
    start_date: PropTypes.string,
    end_date: PropTypes.string,
  }).isRequired,
  dayKeyValue: PropTypes.string.isRequired,
};

function CalendarPage() {
  const today = new Date();
  const [cursor, setCursor] = useState({
    year: today.getFullYear(),
    month: today.getMonth(),
  });
  const {
    data: rules,
    isLoading,
    error,
  } = useRules({
    page: 1,
    per_page: 100,
    orderby: "priority",
  });

  const scheduled = useMemo(
    () => (rules || []).filter((rule) => rule.start_date || rule.end_date),
    [rules],
  );
  const alwaysOn = (rules || []).filter(
    (rule) => !rule.start_date && !rule.end_date,
  );

  const weeks = monthWeeks(cursor.year, cursor.month, startOfWeek);
  const monthStart = dayKey(new Date(cursor.year, cursor.month, 1));
  const monthEnd = dayKey(new Date(cursor.year, cursor.month + 1, 0));
  const inMonth = scheduled.filter(
    (rule) =>
      (!datePart(rule.start_date) || datePart(rule.start_date) <= monthEnd) &&
      (!datePart(rule.end_date) || datePart(rule.end_date) >= monthStart),
  );
  const todayKey = dayKey(today);
  const monthLabel = new Date(cursor.year, cursor.month, 1).toLocaleDateString(
    undefined,
    { month: "long", year: "numeric" },
  );
  const weekdays = weeks[0].map((d) =>
    d.toLocaleDateString(undefined, { weekday: "short" }),
  );

  const move = (delta) =>
    setCursor(({ year, month }) => {
      const d = new Date(year, month + delta, 1);
      return { year: d.getFullYear(), month: d.getMonth() };
    });

  const crumb = ["Bogofy", __("Calendar", "bogofy")];

  if (isLoading) {
    return (
      <AppShell crumb={crumb}>
        <PageLoader />
      </AppShell>
    );
  }

  return (
    <AppShell crumb={crumb}>
      <div className="bogo-page-header">
        <div>
          <div className="bogo-page-header__title">
            {__("Calendar", "bogofy")}
          </div>
          <div className="bogo-page-header__desc">
            {__(
              "When your scheduled rules run. Dates are in the store's timezone.",
              "bogofy",
            )}
          </div>
        </div>
        <div className="bogo-calendar__nav">
          <button
            type="button"
            className="bogo-button bogo-button--sm"
            onClick={() => move(-1)}
            aria-label={__("Previous month", "bogofy")}
          >
            ‹
          </button>
          <button
            type="button"
            className="bogo-button bogo-button--sm"
            onClick={() =>
              setCursor({ year: today.getFullYear(), month: today.getMonth() })
            }
          >
            {__("Today", "bogofy")}
          </button>
          <button
            type="button"
            className="bogo-button bogo-button--sm"
            onClick={() => move(1)}
            aria-label={__("Next month", "bogofy")}
          >
            ›
          </button>
        </div>
      </div>

      {error && (
        <p className="bogo-calendar__empty">
          {__("Rules could not be loaded.", "bogofy")}
        </p>
      )}

      <section className="bogo-panel bogo-calendar">
        <h2 className="bogo-calendar__month" aria-live="polite">
          {monthLabel}
        </h2>
        <div className="bogo-calendar__grid" aria-hidden="true">
          {weekdays.map((name) => (
            <div key={name} className="bogo-calendar__weekday">
              {name}
            </div>
          ))}
          {weeks.flat().map((date) => {
            const key = dayKey(date);
            const running = scheduled.filter((rule) => runsOn(rule, key));
            const outside = date.getMonth() !== cursor.month;

            return (
              <div
                key={key}
                className={[
                  "bogo-calendar__day",
                  outside ? "bogo-calendar__day--outside" : "",
                  key === todayKey ? "bogo-calendar__day--today" : "",
                ]
                  .filter(Boolean)
                  .join(" ")}
              >
                <div className="bogo-calendar__date">{date.getDate()}</div>
                {running.slice(0, MAX_PER_DAY).map((rule) => (
                  <RuleChip key={rule.id} rule={rule} dayKeyValue={key} />
                ))}
                {running.length > MAX_PER_DAY && (
                  <div className="bogo-calendar__more">
                    {sprintf(
                      /* translators: %d: number of further rules that day */
                      __("+%d more", "bogofy"),
                      running.length - MAX_PER_DAY,
                    )}
                  </div>
                )}
              </div>
            );
          })}
        </div>

        <div className="bogo-calendar__legend">
          <span className="bogo-calendar__key bogo-calendar__key--active" />
          {__("Active", "bogofy")}
          <span className="bogo-calendar__key bogo-calendar__key--inactive" />
          {__("Inactive (won't run)", "bogofy")}
        </div>
      </section>

      <section className="bogo-panel bogo-calendar__list">
        <h3 className="bogo-calendar__subtitle">
          {sprintf(
            /* translators: %s: month and year */
            __("Scheduled in %s", "bogofy"),
            monthLabel,
          )}
        </h3>
        {inMonth.length ? (
          <ul className="bogo-calendar__rules">
            {inMonth.map((rule) => (
              <li key={rule.id} className="bogo-calendar__rule">
                <a
                  href={`admin.php?page=bogofy&tab=rules&action=edit&rule_id=${rule.id}`}
                  className="bogo-calendar__rule-title"
                >
                  {rule.title}
                </a>
                <span className="bogo-calendar__rule-dates">
                  {rule.start_date
                    ? formatDate(rule.start_date)
                    : __("Already running", "bogofy")}
                  {" → "}
                  {rule.end_date
                    ? formatDate(rule.end_date)
                    : __("No end date", "bogofy")}
                  {rule.status !== "active" && ` · ${__("inactive", "bogofy")}`}
                </span>
              </li>
            ))}
          </ul>
        ) : (
          <p className="bogo-calendar__empty">
            {__("No scheduled rules run this month.", "bogofy")}
          </p>
        )}

        {alwaysOn.length > 0 && (
          <p className="bogo-calendar__always">
            {sprintf(
              /* translators: %d: number of rules without start or end dates */
              _n(
                "%d rule has no dates and runs whenever it's active.",
                "%d rules have no dates and run whenever they're active.",
                alwaysOn.length,
                "bogofy",
              ),
              alwaysOn.length,
            )}
          </p>
        )}
        {rules && rules.length === 100 && (
          <p className="bogo-calendar__always">
            {__("Showing the first 100 rules by priority.", "bogofy")}
          </p>
        )}
      </section>
    </AppShell>
  );
}

export default CalendarPage;
