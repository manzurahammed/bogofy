import React from "react";
import PropTypes from "prop-types";
import { __ } from "@wordpress/i18n";
import SettingsRow from "./SettingsRow";

function NotificationsSection({ formData, onToggle }) {
  const on = !!formData.notify_schedule_emails;

  return (
    <div>
      <div className="bogo-section-header" style={{ margin: "0 0 12px" }}>
        <div className="bogo-section-header__title">
          {__("Notifications", "bogofy")}
        </div>
        <div className="bogo-section-header__meta">
          {__("Sent to the site admin", "bogofy")}
        </div>
      </div>
      <div className="bogo-settings-list">
        <SettingsRow
          name={__("Email me when scheduled rules start or end", "bogofy")}
          desc={__(
            "Checks hourly and sends one email listing the active rules whose start or end date has passed since the last check.",
            "bogofy",
          )}
        >
          <button
            type="button"
            className={`bogo-toggle${on ? " bogo-toggle--on" : ""}`}
            onClick={() => onToggle("notify_schedule_emails")}
            aria-pressed={on}
            aria-label={__(
              "Email me when scheduled rules start or end",
              "bogofy",
            )}
          />
        </SettingsRow>
      </div>
    </div>
  );
}

NotificationsSection.propTypes = {
  formData: PropTypes.shape({
    notify_schedule_emails: PropTypes.bool,
  }).isRequired,
  onToggle: PropTypes.func.isRequired,
};

export default NotificationsSection;
