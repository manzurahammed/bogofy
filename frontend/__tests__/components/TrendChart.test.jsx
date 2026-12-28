import { fireEvent, render, screen } from "@testing-library/react";
import TrendChart, { yScale } from "@/components/Dashboard/TrendChart";

const days = (count) =>
  Array.from({ length: count }, (_, i) => {
    const date = new Date(Date.UTC(2026, 0, 1 + i));
    return { date: date.toISOString().slice(0, 10), orders: i % 4, revenue: i };
  });

const chart = (series) => (
  <TrendChart
    series={series}
    metric="orders"
    formatValue={(v) => String(v)}
    label="Bogofy orders"
  />
);

describe("TrendChart", () => {
  it("shows a tooltip for the hovered day", () => {
    render(chart(days(7)));

    fireEvent.mouseMove(screen.getByRole("img"), { clientX: 600 });

    expect(screen.getByRole("status")).toBeInTheDocument();
  });

  it("survives a shorter range arriving while a later day is hovered", () => {
    const { rerender } = render(chart(days(90)));

    // The right edge of the 90-day chart: a day past the end of a 7-day range.
    fireEvent.mouseMove(screen.getByRole("img"), { clientX: 620 });
    expect(screen.getByRole("status")).toBeInTheDocument();

    expect(() => rerender(chart(days(7)))).not.toThrow();
    expect(screen.queryByRole("status")).not.toBeInTheDocument();
  });

  it("lists every day in the screen-reader table", () => {
    render(chart(days(7)));

    expect(screen.getAllByRole("row")).toHaveLength(8);
  });
});

describe("yScale", () => {
  it.each([0, 1, 2, 3, 5, 7, 13, 99, 250, 1234])(
    "gives whole, distinct ticks covering %d",
    (dataMax) => {
      const { max, ticks } = yScale(dataMax);

      expect(max).toBeGreaterThanOrEqual(dataMax);
      expect(new Set(ticks).size).toBe(ticks.length);
      ticks.forEach((t) => expect(Number.isInteger(t)).toBe(true));
      expect(ticks.length).toBeLessThanOrEqual(6);
    },
  );
});
