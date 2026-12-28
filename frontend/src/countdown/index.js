/**
 * Ticks Bogofy offer countdowns on product pages.
 *
 * PHP renders each countdown with the offer's end as a Unix timestamp
 * (`data-bogo-ends`) and the time left at page load. This keeps the time
 * left current and hides the countdown once the offer has ended. It formats
 * the time exactly as Countdown::format() does.
 */
import { _n, sprintf } from "@wordpress/i18n";

const DAY = 86400;

const pad = (n) => String(n).padStart(2, "0");

export function formatTimeLeft(seconds) {
  const left = Math.max(0, Math.floor(seconds));
  const days = Math.floor(left / DAY);
  const clock = `${pad(Math.floor((left % DAY) / 3600))}:${pad(
    Math.floor((left % 3600) / 60),
  )}:${pad(left % 60)}`;

  if (!days) {
    return clock;
  }

  return sprintf(
    /* translators: 1: number of days, 2: hours:minutes:seconds */
    _n("%1$d day %2$s", "%1$d days %2$s", days, "bogofy"),
    days,
    clock,
  );
}

function tick(countdowns) {
  const now = Date.now() / 1000;
  let running = false;

  countdowns.forEach((el) => {
    const left = Number(el.dataset.bogoEnds) - now;
    const time = el.querySelector(".bogo-countdown__time");

    if (left <= 0) {
      el.hidden = true;
      return;
    }

    running = true;
    if (time) {
      time.textContent = formatTimeLeft(left);
    }
  });

  return running;
}

function start() {
  const countdowns = Array.from(
    document.querySelectorAll(".bogo-countdown[data-bogo-ends]"),
  );

  if (!countdowns.length || !tick(countdowns)) {
    return;
  }

  const timer = window.setInterval(() => {
    if (!tick(countdowns)) {
      window.clearInterval(timer);
    }
  }, 1000);
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", start);
} else {
  start();
}
