import React from "react";
import PropTypes from "prop-types";
import { __ } from "@wordpress/i18n";

/**
 * Switch for a rule's exclusive flag: once the rule gives something, rules
 * with a lower priority don't apply to the same cart.
 */
export function ExclusiveToggle({ checked, onChange }) {
  return (
    <div className="bogo-row" style={{ gap: 10, marginTop: 16 }}>
      <button
        type="button"
        role="switch"
        aria-checked={!!checked}
        aria-label={__("Exclusive offer", "bogofy")}
        className={`bogo-toggle${checked ? " bogo-toggle--on" : ""}`}
        onClick={() => onChange(!checked)}
      />
      <span className="bogo-form-label" style={{ margin: 0 }}>
        {__("Exclusive offer", "bogofy")}
      </span>
      <span style={{ color: "var(--muted)", fontSize: 12 }}>
        {__(
          "when this rule gives something, lower-priority rules don't apply to the cart",
          "bogofy",
        )}
      </span>
    </div>
  );
}

ExclusiveToggle.propTypes = {
  checked: PropTypes.bool,
  onChange: PropTypes.func.isRequired,
};
