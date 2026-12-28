import { isLimitReached, isRuleLive, parseDate } from "@/utils/ruleStatus";

const now = new Date("2026-06-15T12:00:00");
const rule = (props) => ({
  status: "active",
  start_date: null,
  end_date: null,
  usage_limit: null,
  orders_count: 0,
  ...props,
});

describe("isRuleLive", () => {
  it("is live when active, within its dates and under its limit", () => {
    expect(isRuleLive(rule(), now)).toBe(true);
    expect(
      isRuleLive(rule({ start_date: "2026-06-01 00:00:00", end_date: "2026-07-01 00:00:00" }), now),
    ).toBe(true);
  });

  it.each([
    ["inactive", { status: "inactive" }],
    ["not started", { start_date: "2026-06-20 00:00:00" }],
    ["ended", { end_date: "2026-06-01 00:00:00" }],
    ["at its usage limit", { usage_limit: 5, orders_count: 5 }],
  ])("is not live when %s", (_, props) => {
    expect(isRuleLive(rule(props), now)).toBe(false);
  });

  it("trusts the server's is_live when present", () => {
    expect(isRuleLive(rule({ status: "inactive", is_live: true }), now)).toBe(true);
    expect(isRuleLive(rule({ is_live: false }), now)).toBe(false);
  });
});

describe("helpers", () => {
  it("parses MySQL dates and rejects junk", () => {
    expect(parseDate("2026-06-15 12:00:00")).toEqual(now);
    expect(parseDate("nope")).toBeNull();
    expect(parseDate("")).toBeNull();
  });

  it("treats no limit as never reached", () => {
    expect(isLimitReached(rule({ orders_count: 999 }))).toBe(false);
  });
});
